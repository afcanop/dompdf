<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\FrameReflower;

use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\FrameDecorator\Image as ImageFrameDecorator;
use Dompdf\FrameDecorator\Text as TextFrameDecorator;
use Dompdf\Frame;
use Dompdf\Helpers;

/**
 * Reflows flex containers
 *
 * Items are laid out once, and alignment and stretching are applied to the
 * finished boxes afterwards. A flex or grid item that gets a larger height that
 * way passes it on to its own items with `resize_height()`. Only an item with
 * percentage heights inside, or one stretched to the width of a wrapped column,
 * is laid out again with `relayout_item()`, which also restores the counters
 * that `reset()` alone would leave counted by the later items.
 *
 * Across pages, columns of automatic height break like block content, and rows
 * break between flex lines. Reversed columns and the lines of `wrap-reverse`
 * rows are laid out in their visual order, so they break the same way.
 *
 * shortcut: a single row taller than the page overflows it, as a table row
 * does, until items can be fragmented side by side.
 *
 * @link https://www.w3.org/TR/css-flexbox-1/#layout-algorithm
 *
 * @package dompdf
 */
class Flex extends Block
{
    /**
     * @var float
     */
    protected $content_height = 0.0;

    /**
     * The layout kept for `resize_height()`, or `null` if the container has a
     * given height or has been split across pages.
     *
     * @var array|null
     */
    protected $resizable = null;

    protected function _calculate_content_height(): float
    {
        return $this->content_height;
    }

    protected function _reflow_children(float $cb_x, float $cb_y, float $width, float $height): void
    {
        $frame = $this->_frame;
        $style = $frame->get_style();
        [$items, $out_of_flow] = $this->get_items();
        $this->resizable = null;

        $row = self::is_row($style->flex_direction);
        $reverse = substr($style->flex_direction, -8) === "-reverse";
        $wrap = $style->flex_wrap !== "nowrap";
        $column_gap = (float) $style->length_in_pt($style->column_gap, $width);
        $row_gap = (float) $style->length_in_pt($style->row_gap, $width);
        $main_gap = $row ? $column_gap : $row_gap;
        $cross_gap = $row ? $row_gap : $column_gap;
        $sides = $row
            ? ($reverse ? ["margin_right", "margin_left"] : ["margin_left", "margin_right"])
            : ($reverse ? ["margin_bottom", "margin_top"] : ["margin_top", "margin_bottom"]);

        $cbh = $frame->get_containing_block("h");
        $own_height = $style->length_in_pt($style->height, $cbh);
        $min_height = $this->resolve_min_height($cbh);
        $max_height = $this->resolve_max_height($cbh);
        if ($own_height !== "auto") {
            $own_height = Helpers::clamp($own_height, $min_height, $max_height);
        }

        // First, as a page break stops the reflow of the container
        foreach ($out_of_flow as $child) {
            $child->set_containing_block($cb_x, $cb_y, $width, $height);
            $child->reflow($frame);
        }

        // A given height is distributed among the items, which only works if
        // they are all on the same page
        $flow = !$row && $own_height === "auto" && $min_height == 0;
        // Without a given height, `wrap-reverse` lines go from the last one
        $reverse_lines = $row && $style->flex_wrap === "wrap-reverse" && $own_height === "auto";
        $splittable = $style->display === "flex" && $own_height === "auto" && ($row || $flow);
        $frame->item_split = $splittable ? ($row ? "row" : "column") : null;

        if ($flow) {
            if ($reverse) {
                $items = $this->reverse_items($items);
            }
            $this->set_layout_order($items);
            $this->flow_column($items, $cb_x, $cb_y, $width, $height, $main_gap, $wrap, $sides, $reverse);
            return;
        }

        $page = $frame->get_root();
        $boxes = [];
        foreach ($items as $item) {
            $item->set_containing_block($cb_x, $cb_y, $width, $height);
            // Has to be read before the reflow sets the used size
            $auto_height = $item->get_style()->height === "auto";
            $auto_width = $item->get_style()->width === "auto";
            $item->indefinite_height = $auto_height;
            $box = $row
                ? $this->measure_row_item($item, $width)
                : $this->layout_column_item($item, $width, $own_height, $wrap);
            $boxes[] = $box + ["auto_height" => $auto_height, "auto_width" => $auto_width];
        }

        // Main size of the container; `null` if it depends on the content
        $main_size = $row ? $width : ($own_height !== "auto" ? $own_height : null);
        $lines = $wrap && $main_size !== null
            ? $this->break_lines($boxes, $main_size, $main_gap)
            : ($boxes ? [$boxes] : []);
        if ($reverse_lines) {
            $lines = array_reverse($lines);
        }

        // Page breaks move all following siblings, so the tree has to be in
        // layout order
        $this->set_layout_order(array_column(array_merge([], ...$lines), "item"));

        $cross_pos = 0.0;
        $main_extent = 0.0;
        $placed = [];
        $complete = true;
        $line = [];

        foreach ($lines as $n => $line) {
            $gaps = $main_gap * (count($line) - 1);
            $used = $gaps + array_sum(array_column($line, "base_outer"));
            $available = $main_size ?? max($used, $min_height);
            $sizes = self::resolve_flexible_lengths($line, $available - $gaps);

            foreach ($line as $i => &$box) {
                $box["size"] = $sizes[$i];
                $box["baseline"] = null;
                $item = $box["item"];

                if ($row) {
                    $item->get_style()->set_used("width", $sizes[$i]);
                    $item->can_break_before = $i === 0;
                    $this->reflow_item($item, $box["margins"]);

                    // Forced page break before the line
                    if ($page->is_full() && $item->get_position("x") === null) {
                        $complete = false;
                        break 2;
                    }

                    $box["cross"] = $item->get_margin_height();
                    if ($this->get_alignment($item) === "baseline" && !$this->has_auto_margin($box, true)) {
                        $box["baseline"] = $this->get_baseline($item, $box["margins"]["margin_bottom"]);
                    }
                } else {
                    $item->get_style()->set_used("height", $sizes[$i]);
                    $this->resize_item($item);
                    $box["cross"] = $item->get_margin_width();
                }
            }
            unset($box);

            // Baseline-aligned items share the line `$above` their baseline
            $above = 0.0;
            $below = 0.0;
            foreach ($line as $box) {
                if ($box["baseline"] !== null) {
                    $above = max($above, $box["baseline"]);
                    $below = max($below, $box["cross"] - $box["baseline"]);
                }
            }
            $content_cross = max(max(array_column($line, "cross")), $above + $below);

            // Cross size of the line
            if (!$row) {
                $line_cross = $wrap ? $content_cross : $width;
            } elseif (!$wrap && $own_height !== "auto") {
                $line_cross = $own_height;
            } else {
                $line_cross = $content_cross;
                if (!$wrap) {
                    $line_cross = Helpers::clamp($line_cross, $min_height, $max_height);
                }
            }

            [$positions, $used] = $this->main_positions($line, $available, $main_gap, $sides, $reverse);

            $line_items = [];
            foreach ($line as $i => $box) {
                $item = $box["item"];
                $item_style = $item->get_style();
                $align = $this->get_alignment($item);
                $cross = $box["cross"];
                $box["stretched"] = false;

                if ($row && $align === "stretch" && $box["auto_height"]
                    && !($item instanceof ImageFrameDecorator) && !$this->has_auto_margin($box, true)
                ) {
                    // Content height after reflow, replaced by the stretched one
                    $extra = $item->get_margin_height() - (float) $item_style->length_in_pt($item_style->height, $cbh);
                    $item_style->set_used("height", Helpers::clamp(
                        max($line_cross - $extra, 0),
                        (float) $item_style->length_in_pt($item_style->min_height === "auto" ? 0 : $item_style->min_height, $line_cross),
                        $item_style->max_height === "none" ? INF : (float) $item_style->length_in_pt($item_style->max_height, $line_cross)
                    ));
                    $this->resize_item($item);
                    $cross = $item->get_margin_height();
                    $box["stretched"] = true;
                } elseif (!$row && $wrap && $align === "stretch" && $box["auto_width"]
                    && !($item instanceof ImageFrameDecorator) && !$this->has_auto_margin($box, false)
                ) {
                    // Items of a wrapped column take the width of their line
                    $this->stretch_width($item, $line_cross);
                    $cross = $item->get_margin_width();
                    $box["stretched"] = true;
                }

                $offset = $this->cross_offset($box, $align, $line_cross - $cross, $row, $above);
                if ($reverse_lines) {
                    // The cross start of a `wrap-reverse` line is its bottom
                    $offset = $line_cross - $cross - $offset;
                }

                $x = $cb_x + ($row ? $positions[$i] : $cross_pos + $offset);
                $y = $cb_y + ($row ? $cross_pos + $offset : $positions[$i]);
                [$item_x, $item_y] = $item->get_position();
                $item->move($x - $item_x, $y - $item_y);

                $line_items[] = [$box, $align];
            }

            // A container already moved to a new page keeps its first line
            if ($splittable && ($n > 0 || !$frame->_already_pushed)
                && $this->break_before_line($line[0]["item"], $cb_y + $cross_pos, $line_cross)
            ) {
                $complete = false;
                break;
            }

            $placed[] = [$line_items, $line_cross];
            $main_extent = max($main_extent, $used);
            $cross_pos += $line_cross + $cross_gap;
        }

        $this->content_height = $row
            ? max($cross_pos - $cross_gap, 0.0)
            : $main_extent;

        if ($wrap && $placed) {
            $cross_size = $row ? ($own_height !== "auto" ? $own_height : $this->content_height) : $width;
            $this->align_lines($placed, $cross_size - $cross_pos + $cross_gap, $row, $reverse_lines);

            if ($style->flex_wrap === "wrap-reverse" && !$reverse_lines) {
                foreach ($placed as [$line_items]) {
                    foreach ($line_items as [$box]) {
                        $item = $box["item"];
                        [$x, $y] = $item->get_position();
                        $item->move(
                            $row ? 0.0 : 2 * ($cb_x - $x) + $cross_size - $item->get_margin_width(),
                            $row ? 2 * ($cb_y - $y) + $cross_size - $item->get_margin_height() : 0.0
                        );
                    }
                }
            }
        }

        if ($complete && $own_height === "auto" && ($row || count($lines) === 1)) {
            $this->resizable = $row
                ? ["row" => true, "lines" => $placed, "wrap" => $wrap, "mirror" => $reverse_lines]
                : ["row" => false, "boxes" => $line, "gap" => $main_gap, "sides" => $sides, "reverse" => $reverse];
            $this->resizable["height"] = $this->content_height;
        }
    }

    /**
     * Give the container a larger content height after its layout, as when it
     * is stretched or flexed as an item. The free space goes to the items as
     * in a container of that height.
     */
    public function resize_height(float $height): void
    {
        $layout = $this->resizable;

        if ($layout === null || $height - $layout["height"] <= 0.001) {
            return;
        }

        $delta = $height - $layout["height"];
        $this->resizable["height"] = $height;

        if ($layout["row"]) {
            // The single line of a `nowrap` container takes all the height
            $this->align_lines($layout["lines"], $delta, true, $layout["mirror"], $layout["wrap"] ? null : "stretch");
            return;
        }

        $boxes = $layout["boxes"];
        $gap = $layout["gap"];
        $sizes = self::resolve_flexible_lengths($boxes, $height - $gap * (count($boxes) - 1));
        foreach ($boxes as $i => &$box) {
            $box["size"] = $sizes[$i];
            $box["item"]->get_style()->set_used("height", $sizes[$i]);
            $this->resize_item($box["item"]);
        }
        unset($box);

        [$positions] = $this->main_positions($boxes, $height, $gap, $layout["sides"], $layout["reverse"]);
        $top = $this->_frame->get_content_box()["y"];
        foreach ($boxes as $i => $box) {
            [, $y] = $box["item"]->get_position();
            $box["item"]->move(0.0, $top + $positions[$i] - $y);
        }
        $this->resizable["boxes"] = $boxes;
    }

    /**
     * Pass a new height of a laid-out item on to its own items, or lay it out
     * again if its children have percentage heights.
     */
    protected function resize_item(AbstractFrameDecorator $item): void
    {
        $reflower = $item->get_reflower();

        if ($reflower instanceof self) {
            $reflower->resize_height($item->get_content_box()["h"]);
        } elseif ($item->percent_children) {
            $style = $item->get_style();
            $this->relayout_item($item, (float) $style->length_in_pt($style->width), (float) $style->length_in_pt($style->height));
        }
    }

    /**
     * Give an item of a wrapped column the cross size of its line, minus its
     * margin, border and padding, within its `min-width` and `max-width`.
     */
    private function stretch_width(AbstractFrameDecorator $item, float $line_cross): void
    {
        $style = $item->get_style();
        $width = (float) $style->length_in_pt($style->width);
        $target = $line_cross - ($item->get_margin_width() - $width);
        $cbw = $item->get_containing_block("w");
        $target = Helpers::clamp(
            $target,
            $style->min_width === "auto" ? 0.0 : (float) $style->length_in_pt($style->min_width, $cbw),
            $style->max_width === "none" ? INF : (float) $style->length_in_pt($style->max_width, $cbw)
        );

        if ($target - $width > 0.001) {
            $this->relayout_item($item, $target, (float) $style->length_in_pt($style->height));
        }
    }

    /**
     * Lay out an item again with a definite size, where it is.
     */
    protected function relayout_item(AbstractFrameDecorator $item, float $width, float $height): void
    {
        $style = $item->get_style();
        $margins = [];
        foreach (["margin_top", "margin_right", "margin_bottom", "margin_left"] as $prop) {
            $margins[$prop] = (float) $style->length_in_pt($style->$prop);
        }
        [$x, $y] = $item->get_position();
        // Copied by value, as the array holds references which reset clears
        [$cb_x, $cb_y, $cb_w, $cb_h] = array_values($item->get_containing_block());
        // Later items have already counted, so the item counts again from
        // where it started, and the counters end as they are now
        $before = $item->counters_before;
        $now = self::get_counters($item);

        $item->reset();
        self::set_counters($before);
        $item->set_containing_block($cb_x, $cb_y, $cb_w, $cb_h);
        $item->indefinite_height = false;
        $style->set_used("width", $width);
        $style->set_used("height", $height);
        $this->reflow_item($item, $margins);
        $style->set_used("height", $height);
        self::set_counters($now);

        [$new_x, $new_y] = $item->get_position();
        $item->move($x - $new_x, $y - $new_y);
    }

    /**
     * Positions of the items of a line along the main axis, from the start of
     * the line. Auto margins take the free space before `justify-content`.
     *
     * @param string[] $sides The margins at the main start and end.
     *
     * @return array The position of each margin box, and the used main size.
     */
    private function main_positions(array $line, float $available, float $gap, array $sides, bool $reverse): array
    {
        [$start_side, $end_side] = $sides;
        $used = $gap * (count($line) - 1);
        $auto_count = 0;
        foreach ($line as $box) {
            $used += $box["size"] + $box["outer"];
            $auto_count += (int) $box["auto"][$start_side] + (int) $box["auto"][$end_side];
        }

        $free = $available - $used;
        $auto_margin = 0.0;
        if ($auto_count > 0 && $free > 0) {
            $auto_margin = $free / $auto_count;
            [$pos, $between] = [0.0, 0.0];
        } else {
            [$pos, $between] = self::justify($this->_frame->get_style()->justify_content, $free, count($line));
        }

        $positions = [];
        foreach ($line as $i => $box) {
            $pos += $box["auto"][$start_side] ? $auto_margin : 0.0;
            $outer = $box["size"] + $box["outer"];
            // Reversed items are laid out from the end of the line
            $positions[$i] = $reverse ? $available - $pos - $outer : $pos;
            $pos += $outer + ($box["auto"][$end_side] ? $auto_margin : 0.0) + $between + $gap;
        }

        return [$positions, $used];
    }

    /**
     * Distribute the free space in the cross axis of a multi-line container
     * among its lines, as given by `align-content`, or `$mode` if given.
     *
     * @param array[] $lines  `[[box, align] of each item, line cross size]`
     * @param bool    $mirror Whether the cross start of the lines is their end.
     */
    private function align_lines(array $lines, float $free, bool $row, bool $mirror = false, ?string $mode = null): void
    {
        $count = count($lines);
        $mode = $mode ?? $this->_frame->get_style()->align_content;
        $extra = 0.0;
        $start = 0.0;
        $between = 0.0;

        if ($mode === "normal" || $mode === "stretch") {
            $extra = max($free, 0.0) / $count;
        } else {
            [$start, $between] = self::justify($mode, $free, $count);
        }

        $shift = $start;
        foreach ($lines as [$line_items]) {
            foreach ($line_items as [$box, $align]) {
                $item = $box["item"];
                $offset = $shift;

                if ($extra > 0 && $box["stretched"] && $row) {
                    $style = $item->get_style();
                    $style->set_used("height", (float) $style->length_in_pt($style->height) + $extra);
                    $this->resize_item($item);
                } elseif ($extra > 0 && $box["stretched"]) {
                    $this->stretch_width($item, $item->get_margin_width() + $extra);
                } elseif ($extra > 0 && $align !== "baseline") {
                    $aligned = $this->cross_offset($box, $align, $extra, $row);
                    $offset += $mirror ? $extra - $aligned : $aligned;
                } elseif ($extra > 0 && $mirror) {
                    $offset += $extra;
                }

                $item->move($row ? 0.0 : $offset, $row ? $offset : 0.0);
            }
            $shift += $extra + $between;
        }
    }

    /**
     * Offset of an item in the cross axis of its line: auto margins take the
     * free space first, then the item is aligned.
     */
    private function cross_offset(array $box, string $align, float $free, bool $row, float $baseline = 0.0): float
    {
        [$start, $end] = $row ? ["margin_top", "margin_bottom"] : ["margin_left", "margin_right"];

        if ($this->has_auto_margin($box, $row)) {
            $free = max($free, 0.0);
            return $box["auto"][$start] ? ($box["auto"][$end] ? $free / 2 : $free) : 0.0;
        }
        if ($align === "baseline" && isset($box["baseline"])) {
            return $baseline - $box["baseline"];
        }

        return $align === "flex-end" ? $free : ($align === "center" ? $free / 2 : 0.0);
    }

    /**
     * Whether the item has an `auto` margin in the cross axis of the container.
     */
    private function has_auto_margin(array $box, bool $row): bool
    {
        return $row
            ? $box["auto"]["margin_top"] || $box["auto"]["margin_bottom"]
            : $box["auto"]["margin_left"] || $box["auto"]["margin_right"];
    }

    /**
     * Distance from the top of the margin box of a laid-out item to the
     * baseline of its first line of text, or to the bottom of its border box
     * if it has no text.
     */
    protected function get_baseline(AbstractFrameDecorator $item, float $margin_bottom): float
    {
        [, $top] = $item->get_position();
        $text = $this->find_first_text($item);

        if ($text === null) {
            return $item->get_margin_height() - $margin_bottom;
        }

        $style = $text->get_style();
        [, $y] = $text->get_position();

        return $y - $top + $this->get_dompdf()->getFontMetrics()->getFontBaseline($style->font_family, $style->font_size);
    }

    private function find_first_text(Frame $frame): ?TextFrameDecorator
    {
        foreach ($frame->get_children() as $child) {
            if (!$child->is_in_flow()) {
                continue;
            }
            if ($child instanceof TextFrameDecorator) {
                if (trim($child->get_text()) !== "") {
                    return $child;
                }
                continue;
            }
            if ($text = $this->find_first_text($child)) {
                return $text;
            }
        }

        return null;
    }

    protected static function is_row(string $direction): bool
    {
        return strncmp($direction, "row", 3) === 0;
    }

    /**
     * Lay out a column of automatic height one item after the other, at their
     * final position, so page breaks can occur as in block content.
     *
     * @param AbstractFrameDecorator[] $items In layout order.
     * @param string[]                 $sides The margins at the main start and end.
     */
    private function flow_column(
        array $items,
        float $cb_x,
        float $cb_y,
        float $width,
        float $height,
        float $gap,
        bool $wrap,
        array $sides,
        bool $reverse
    ): void {
        $page = $this->_frame->get_root();
        $y = 0.0;
        $this->content_height = 0.0;
        $boxes = [];

        foreach ($items as $item) {
            $item->set_containing_block($cb_x, $cb_y, $width, $height);
            // The block positioner places the item on the current line
            $this->_frame->get_current_line_box()->y = $cb_y + $y;
            $box = $this->layout_column_item($item, $width, "auto", $wrap);

            if ($page->is_full() && $item->get_position("x") === null) {
                return;
            }

            $style = $item->get_style();
            $size = Helpers::clamp($box["base"], $box["min"], $box["max"]);

            if (!$page->is_full() && $size > (float) $style->length_in_pt($style->height, $width)) {
                $style->set_used("height", $size);
                $this->resize_item($item);
            }

            $offset = $this->cross_offset($box, $this->get_alignment($item), $width - $item->get_margin_width(), false);
            [$item_x, $item_y] = $item->get_position();
            // Images are not placed by the block positioner
            $item->move($cb_x + $offset - $item_x, $cb_y + $y - $item_y);

            $page->check_page_break($item);

            if ($page->is_full() && $item->get_position("x") === null) {
                return;
            }

            $this->content_height = $y + $item->get_margin_height();
            $y = $this->content_height + $gap;

            // The rest of the item and the following ones are on the next page
            if ($page->is_full()) {
                return;
            }

            $box["size"] = (float) $style->length_in_pt($style->height, $width);
            $boxes[] = $box;
        }

        // Kept in the order of the items, as in a reversed column of a given height
        $this->resizable = [
            "row" => false,
            "boxes" => $reverse ? array_reverse($boxes) : $boxes,
            "gap" => $gap,
            "sides" => $sides,
            "reverse" => $reverse,
            "height" => $this->content_height
        ];
    }

    /**
     * Check for a page break before the flex line starting with `$first`.
     *
     * @return bool Whether the line has been moved to the next page.
     */
    protected function break_before_line(AbstractFrameDecorator $first, float $top, float $line_height): bool
    {
        $page = $this->_frame->get_root();
        $style = $first->get_style();
        [$x, $y] = $first->get_position();
        $height = $style->height;

        // The page checks a single frame, so let the first item span the line
        $first->set_position($x, $top);
        $style->set_used("height", max($line_height - ($first->get_margin_height() - (float) $height), 0));
        $page->check_page_break($first);

        if ($page->is_full() && $first->get_position("x") === null) {
            return true;
        }

        $style->set_used("height", $height);
        $first->set_position($x, $y);

        return false;
    }

    /**
     * Normalize the children and split them into flex items, in `order` order,
     * and out-of-flow boxes.
     *
     * Runs of text and tables are wrapped in anonymous blocks. Calling this
     * more than once is safe, as the items keep the index of their first
     * position, whatever layout order the tree has been put in since.
     *
     * @return AbstractFrameDecorator[][]
     */
    protected function get_items(): array
    {
        $frame = $this->_frame;
        $items = [];
        $out_of_flow = [];
        $wrapper = null;

        foreach (iterator_to_array($frame->get_children()) as $child) {
            $style = $child->get_style();
            $display = $style->display;
            $is_text = $child instanceof TextFrameDecorator;

            // White space as matched in `FrameReflower\Text`
            if ($display === "-dompdf-br"
                || ($is_text && !$child->is_pre() && preg_match('/^[^\S\xA0\x{202F}\x{2007}]*$/u', $child->get_text()))
            ) {
                $frame->remove_child($child);
                continue;
            }

            if ($style->is_absolute() || $display === "none") {
                $out_of_flow[] = $child;
                $wrapper = null;
                continue;
            }

            if ($is_text || $display === "table") {
                if (!$is_text || $wrapper === null) {
                    $wrapper = $frame->create_anonymous_child("div", "block");
                    $frame->insert_child_before($wrapper, $child);
                    $items[] = $wrapper;
                }
                $wrapper->append_child($child);
                $wrapper = $is_text ? $wrapper : null;
                continue;
            }

            $items[] = $child;
            $wrapper = null;
        }

        // Counters and generated content have to be handled in document order
        $order = [];
        $index = [];
        foreach ($items as $i => $item) {
            $item->get_reflower()->_set_content();
            // The rest of an item split across pages comes first
            $item->flex_index = $item->flex_index ?? $i;
            $order[] = $item->get_style()->order;
            $index[] = $item->flex_index;
        }

        return [self::sort_items($items, $order, $index), $out_of_flow];
    }

    /**
     * Sort items by the given keys. Not stable before PHP 8, hence a second
     * key, and items are not compared themselves.
     *
     * @param AbstractFrameDecorator[] $items
     */
    protected static function sort_items(array $items, array $primary, array $secondary): array
    {
        $keys = array_keys($items);
        array_multisort($primary, SORT_NUMERIC, $secondary, SORT_NUMERIC, $keys);

        return array_map(function ($key) use ($items) {
            return $items[$key];
        }, $keys);
    }

    /**
     * The items of a reversed column in layout order, last item first. The
     * tree of the continuation of a split column, or of one laid out again, is
     * already in that order, and its first item may be the rest of a split one.
     *
     * @param AbstractFrameDecorator[] $items In `order` order.
     */
    private function reverse_items(array $items): array
    {
        $frame = $this->_frame;

        if (!$frame->is_split_off && !$frame->items_reversed) {
            $frame->items_reversed = true;
            return array_reverse($items);
        }

        $position = [];
        $i = 0;
        foreach ($frame->get_children() as $child) {
            $position[spl_object_hash($child)] = $i++;
        }
        $order = [];
        $index = [];
        foreach ($items as $item) {
            $order[] = -$item->get_style()->order;
            $index[] = $position[spl_object_hash($item)];
        }

        return self::sort_items($items, $order, $index);
    }

    /**
     * Put the items in layout order in the tree, as page breaks move all
     * following siblings.
     *
     * @param AbstractFrameDecorator[] $items
     */
    protected function set_layout_order(array $items): void
    {
        $current = [];
        foreach ($this->_frame->get_children() as $child) {
            if (in_array($child, $items, true)) {
                $current[] = $child;
            }
        }

        if ($current !== $items) {
            foreach ($items as $item) {
                $this->_frame->append_child($item);
            }
        }
    }

    /**
     * Resolve the margins of an item, with `auto` as 0, the sum of its
     * horizontal and vertical margins, borders, and paddings, and which
     * margins are `auto`.
     */
    protected function get_box_extras(AbstractFrameDecorator $item, float $width): array
    {
        $style = $item->get_style();
        $margins = [];
        $auto = [];
        foreach (["margin_top", "margin_right", "margin_bottom", "margin_left"] as $prop) {
            $value = $style->length_in_pt($style->$prop, $width);
            $auto[$prop] = $value === "auto";
            $margins[$prop] = $value === "auto" ? 0.0 : $value;
        }

        $x = $margins["margin_left"] + $margins["margin_right"] + (float) $style->length_in_pt(
            [$style->border_left_width, $style->border_right_width, $style->padding_left, $style->padding_right],
            $width
        );
        $y = $margins["margin_top"] + $margins["margin_bottom"] + (float) $style->length_in_pt(
            [$style->border_top_width, $style->border_bottom_width, $style->padding_top, $style->padding_bottom],
            $width
        );

        return [$margins, $x, $y, $auto];
    }

    /**
     * Min-content and max-content width of the contents of an item.
     */
    protected function get_intrinsic_width(AbstractFrameDecorator $item): array
    {
        self::save_counters($item);
        $reflower = $item->get_reflower();

        return $item instanceof ImageFrameDecorator
            ? $reflower->get_min_max_content_width()
            : $reflower->get_min_max_child_width();
    }

    private function measure_row_item(AbstractFrameDecorator $item, float $width): array
    {
        $style = $item->get_style();
        [$margins, $outer, , $auto] = $this->get_box_extras($item, $width);
        [$min_content, $max_content] = $this->get_intrinsic_width($item);

        $specified = $style->length_in_pt($style->width, $width);
        $basis = $style->flex_basis !== "auto"
            ? $style->length_in_pt($style->flex_basis, $width)
            : $specified;

        $min = $style->min_width !== "auto"
            ? (float) $style->length_in_pt($style->min_width, $width)
            : ($specified === "auto" ? $min_content : min($min_content, $specified));
        $max = $style->max_width !== "none" ? (float) $style->length_in_pt($style->max_width, $width) : INF;

        return $this->make_box($item, $basis === "auto" ? $max_content : $basis, $min, $max, $outer, $margins, $auto);
    }

    /**
     * Column items are laid out right away, as their height is only known
     * afterwards.
     *
     * @param float|string $container_height
     */
    private function layout_column_item(AbstractFrameDecorator $item, float $width, $container_height, bool $wrap): array
    {
        $style = $item->get_style();
        [$margins, $outer_x, $outer_y, $auto] = $this->get_box_extras($item, $width);
        $auto_height = $style->height === "auto";

        // Images keep their own size
        if (!($item instanceof ImageFrameDecorator)) {
            $item_width = $style->length_in_pt($style->width, $width);

            if ($item_width === "auto") {
                $item_width = max($width - $outer_x, 0);

                if ($wrap || $this->get_alignment($item) !== "stretch" || $auto["margin_left"] || $auto["margin_right"]) {
                    [$min_content, $max_content] = $this->get_intrinsic_width($item);
                    $item_width = min(max($min_content, $item_width), $max_content);
                }
            }

            $style->set_used("width", $item_width);
        }

        $this->reflow_item($item, $margins);

        $measured = (float) $style->length_in_pt($style->height, $width);
        $ref = $container_height === "auto" ? null : $container_height;
        $basis = $style->flex_basis;
        $base = $basis === "auto" || ($ref === null && Helpers::is_percent($basis))
            ? $measured
            : (float) $style->length_in_pt($basis, $ref);

        $min = $style->min_height !== "auto"
            ? (float) $style->length_in_pt($style->min_height, $ref ?? 0)
            : ($auto_height ? $measured : 0.0);
        $max = $style->max_height !== "none" ? (float) $style->length_in_pt($style->max_height, $ref ?? INF) : INF;

        return $this->make_box($item, $base, $min, $max, $outer_y, $margins, $auto);
    }

    private function make_box(
        AbstractFrameDecorator $item,
        float $base,
        float $min,
        float $max,
        float $outer,
        array $margins,
        array $auto
    ): array {
        $style = $item->get_style();

        return [
            "item" => $item,
            "base" => $base,
            "min" => $min,
            "max" => $max,
            "outer" => $outer,
            "base_outer" => Helpers::clamp($base, $min, $max) + $outer,
            "grow" => $style->flex_grow,
            "shrink" => $style->flex_shrink,
            "margins" => $margins,
            "auto" => $auto
        ];
    }

    /**
     * The counters of the ancestors of a frame, as `[frame, counters]` pairs.
     */
    protected static function get_counters(AbstractFrameDecorator $item): array
    {
        $counters = [];
        for ($f = $item->get_parent(); $f instanceof AbstractFrameDecorator; $f = $f->get_parent()) {
            $counters[] = [$f, $f->_counters];
        }

        return $counters;
    }

    /**
     * Keep the counters before the item counts, which happens as soon as it
     * is measured or laid out.
     */
    protected static function save_counters(AbstractFrameDecorator $item): void
    {
        if (!$item->content_set || $item->counters_before === null) {
            $item->counters_before = self::get_counters($item);
        }
    }

    private static function set_counters(array $counters): void
    {
        foreach ($counters as [$frame, $values]) {
            $frame->_counters = $values;
        }
    }

    protected function reflow_item(AbstractFrameDecorator $item, array $margins): void
    {
        $style = $item->get_style();
        self::save_counters($item);

        // Set beforehand, so `auto` margins don't take up the free space
        foreach ($margins as $prop => $value) {
            $style->set_used($prop, $value);
        }

        $item->reflow(null);

        // An over-constrained block adjusts its right margin
        $style->set_used("margin_right", $margins["margin_right"]);
    }

    protected function get_alignment(AbstractFrameDecorator $item): string
    {
        $align = $item->get_style()->align_self;

        return $align === "auto" ? $this->_frame->get_style()->align_items : $align;
    }

    private function break_lines(array $boxes, float $main_size, float $gap): array
    {
        $lines = [];
        $line = [];
        $used = 0.0;

        foreach ($boxes as $box) {
            if ($line && Helpers::lengthGreater($used + $gap + $box["base_outer"], $main_size)) {
                $lines[] = $line;
                $line = [];
                $used = 0.0;
            }

            $used += ($line ? $gap : 0) + $box["base_outer"];
            $line[] = $box;
        }

        if ($line) {
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * Distribute the free space of a flex line among its items.
     *
     * @link https://www.w3.org/TR/css-flexbox-1/#resolve-flexible-lengths
     *
     * @param array[] $boxes     Items with `base`, `min`, `max`, `outer`, `grow` and `shrink`.
     * @param float   $available Main size of the line, without gaps.
     *
     * @return float[] Inner main size of each item.
     */
    public static function resolve_flexible_lengths(array $boxes, float $available): array
    {
        $sizes = [];
        $hypothetical_sum = 0.0;
        foreach ($boxes as $i => $box) {
            $sizes[$i] = max(Helpers::clamp($box["base"], $box["min"], $box["max"]), 0.0);
            $hypothetical_sum += $sizes[$i] + $box["outer"];
        }

        $growing = $hypothetical_sum < $available;
        $factor = $growing ? "grow" : "shrink";
        $unfrozen = [];
        foreach ($boxes as $i => $box) {
            $inflexible = $box[$factor] == 0
                || ($growing ? $box["base"] > $sizes[$i] : $box["base"] < $sizes[$i]);
            if (!$inflexible) {
                $unfrozen[$i] = true;
            }
        }

        $initial_free = null;

        while ($unfrozen) {
            $free = $available;
            $factor_sum = 0.0;
            $weight_sum = 0.0;
            foreach ($boxes as $i => $box) {
                $free -= $box["outer"] + (isset($unfrozen[$i]) ? $box["base"] : $sizes[$i]);

                if (isset($unfrozen[$i])) {
                    $factor_sum += $box[$factor];
                    $weight_sum += $box[$factor] * ($growing ? 1 : $box["base"]);
                }
            }

            $initial_free = $initial_free ?? $free;
            if ($factor_sum < 1 && abs($initial_free * $factor_sum) < abs($free)) {
                $free = $initial_free * $factor_sum;
            }

            $violations = [];
            foreach (array_keys($unfrozen) as $i) {
                $box = $boxes[$i];
                $weight = $box[$factor] * ($growing ? 1 : $box["base"]);
                $target = $box["base"] + ($weight_sum > 0 ? $free * $weight / $weight_sum : 0);
                $sizes[$i] = max(Helpers::clamp($target, $box["min"], $box["max"]), 0.0);
                $violations[$i] = $sizes[$i] - $target;
            }

            // Freeze the items that violate in the direction of the total
            $total = array_sum($violations);
            foreach ($violations as $i => $violation) {
                if (abs($total) < 0.0001 || ($total > 0 ? $violation > 0 : $violation < 0)) {
                    unset($unfrozen[$i]);
                }
            }
        }

        return $sizes;
    }

    /**
     * @return float[] Offset of the first item and extra space between items.
     */
    protected static function justify(string $justify, float $free, int $count): array
    {
        switch ($justify) {
            case "flex-end":
                return [$free, 0.0];
            case "center":
                return [$free / 2, 0.0];
            case "space-between":
                return [0.0, $count > 1 ? max($free, 0) / ($count - 1) : 0.0];
            case "space-around":
                return $free > 0 ? [$free / $count / 2, $free / $count] : [$free / 2, 0.0];
            case "space-evenly":
                return $free > 0 ? [$free / ($count + 1), $free / ($count + 1)] : [$free / 2, 0.0];
            default:
                return [0.0, 0.0];
        }
    }

    public function get_min_max_child_width(): array
    {
        if (!is_null($this->_min_max_child_cache)) {
            return $this->_min_max_child_cache;
        }

        $style = $this->_frame->get_style();
        [$items] = $this->get_items();
        $min = [];
        $max = [];

        foreach ($items as $item) {
            [$min[], $max[]] = $item->get_min_max_width();
        }

        if (!$items) {
            return $this->_min_max_child_cache = [0.0, 0.0];
        }

        if (!self::is_row($style->flex_direction)) {
            return $this->_min_max_child_cache = [max($min), max($max)];
        }

        $gaps = (float) $style->length_in_pt($style->column_gap, 0) * (count($items) - 1);

        return $this->_min_max_child_cache = [
            $style->flex_wrap !== "nowrap" ? max($min) : array_sum($min) + $gaps,
            array_sum($max) + $gaps
        ];
    }
}
