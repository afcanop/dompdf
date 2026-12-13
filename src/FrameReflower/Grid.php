<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\FrameReflower;

use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\FrameDecorator\Image as ImageFrameDecorator;
use Dompdf\Helpers;

/**
 * Reflows grid containers
 *
 * Grid items are normalized and laid out like flex items, once each.
 *
 * A grid of automatic height without flexible rows breaks across pages between
 * rows that no item spans.
 *
 * A subgrid takes the tracks and line names of its parent grid in either axis,
 * and its items size the parent tracks.
 *
 * @link https://www.w3.org/TR/css-grid-1/#layout-algorithm
 *
 * @package dompdf
 */
class Grid extends Flex
{
    /**
     * Line indices by name of the rows and of the columns, for subgrids.
     *
     * @var array[]|null
     */
    protected $line_names = null;

    protected function _reflow_children(float $cb_x, float $cb_y, float $width, float $height): void
    {
        $frame = $this->_frame;
        $page = $frame->get_root();
        $style = $frame->get_style();
        [$items, $out_of_flow] = $this->get_items();

        // First, as a page break stops the reflow of the container
        foreach ($out_of_flow as $child) {
            $child->set_containing_block($cb_x, $cb_y, $width, $height);
            $child->reflow($frame);
        }

        $column_gap = (float) $style->length_in_pt($style->column_gap, $width);
        $row_gap = (float) $style->length_in_pt($style->row_gap, $width);
        $cbh = $frame->get_containing_block("h");
        $own_height = $style->length_in_pt($style->height, $cbh);
        if ($own_height !== "auto") {
            $own_height = Helpers::clamp($own_height, $this->resolve_min_height($cbh), $this->resolve_max_height($cbh));
        }

        // The continuation of a split grid keeps its columns and placement
        $continued = $frame->is_split_off && $items && isset($items[0]->grid_area["columns"]);

        if ($continued) {
            $columns = $items[0]->grid_area["columns"];
        } elseif ($this->is_subgrid(1)) {
            [$tracks, , $names] = $this->get_column_tracks($width, $column_gap);
            $this->place($items, $tracks, [], $names);
            $columns = $this->get_subgrid_columns($cb_x, $width);
            foreach ($items as $item) {
                $item->grid_area["columns"] = $columns;
            }
        } else {
            [$tracks, $collapsible, $names] = $this->get_column_tracks($width, $column_gap);
            $tracks = $this->place($items, $tracks, $collapsible, $names);
            $sizes = self::size_tracks(
                $this->resolve_tracks($tracks, $width),
                $this->get_width_contributions($items),
                $width,
                $column_gap,
                $style->justify_content === "normal"
            );

            $free = $width - array_sum($sizes) - $column_gap * max(count($sizes) - 1, 0);
            [$x, $between] = self::justify($style->justify_content, $free, max(count($sizes), 1));
            $columns = [];
            foreach ($sizes as $size) {
                $columns[] = [$x, $size];
                $x += $size + $between + $column_gap;
            }
            foreach ($items as $item) {
                $item->grid_area["columns"] = $columns;
            }
        }

        [$row_tracks] = $this->get_row_template();
        $auto_rows = $style->parse_grid_tracks($style->grid_auto_rows)[0];

        $first_row = null;
        $row_count = count($row_tracks);
        if ($style->grid_template_areas !== "none") {
            $row_count = max($row_count, $style->parse_grid_areas($style->grid_template_areas)[1]);
        }
        foreach ($items as $item) {
            $area = $item->grid_area;
            $first_row = min($first_row ?? $area["row"], $area["row"]);
            $row_count = max($row_count, $area["row"] + $area["row_span"]);
        }
        $first_row = $continued ? $first_row : 0;

        $rows = [];
        for ($row = $first_row; $row < $row_count; $row++) {
            $explicit = count($row_tracks);
            $rows[$row] = $row < $explicit
                ? $row_tracks[$row]
                : $auto_rows[($row - $explicit) % count($auto_rows)];
        }

        // A given height or flexible rows tie all rows together, and the rows
        // of a subgrid are those of its parent
        $flexible = (bool) preg_grep('/fr$/', array_column($rows, 1));
        $splittable = $style->display === "grid" && $own_height === "auto" && !$flexible && !$this->is_subgrid(0);
        $frame->item_split = $splittable ? "row" : null;
        $groups = $this->group_rows($items, $first_row, $row_count, $splittable);

        // Page breaks move all following siblings, so the tree has to be in
        // the order of the groups
        $this->set_layout_order($splittable && $groups ? array_merge([], ...array_column($groups, 2)) : $items);

        $y = 0.0;
        $this->content_height = 0.0;
        $this->resizable = null;
        $all_spans = [];
        $all_boxes = [];
        $definite = !$splittable && $own_height !== "auto" ? $own_height : null;

        foreach ($groups as [$from, $to, $group]) {
            $boxes = [];

            foreach ($group as $i => $item) {
                $area = $item->grid_area;
                [$left] = $columns[$area["column"]];
                [$last_x, $last_width] = $columns[$area["column"] + $area["column_span"] - 1];
                $area_width = $last_x + $last_width - $left;

                $item->set_containing_block($cb_x + $left, $cb_y, $area_width, $height);
                // Has to be read before the reflow sets the used height
                $auto_height = $item->get_style()->height === "auto";
                $item->indefinite_height = $auto_height;
                $item->can_break_before = $i === 0;
                $this->layout_item($item, $area_width);

                // Forced page break before the row
                if ($page->is_full() && $item->get_position("x") === null) {
                    return;
                }

                $boxes[] = [$item, $left, $area_width, $auto_height];
            }

            $spans = $this->get_height_contributions($boxes, $from);
            $group_rows = array_slice($rows, $from - $first_row, $to - $from);
            $end = $this->position_rows($group_rows, $spans, $boxes, $from, $definite, $row_gap, $y, $cb_x, $cb_y);
            $group_height = $end - $y;

            // A container already moved to a new page keeps its first row
            if ($splittable && $group && ($from > $first_row || !$frame->_already_pushed)
                && $this->break_before_line($group[0], $cb_y + $y, $group_height)
            ) {
                return;
            }

            foreach ($spans as $span) {
                $span[0] += $from - $first_row;
                $all_spans[] = $span;
            }
            $all_boxes = array_merge($all_boxes, $boxes);
            $this->content_height = $y + $group_height;
            $y = $end + $row_gap;
        }

        if ($own_height === "auto") {
            $this->resizable = [
                "rows" => array_values($rows),
                "spans" => $all_spans,
                "boxes" => $all_boxes,
                "first_row" => $first_row,
                "gap" => $row_gap,
                "height" => $this->content_height
            ];
        }
    }

    /**
     * Size the given rows and place their items in them.
     *
     * @param array      $rows     Row tracks, from `$base_row` on.
     * @param array[]    $spans    Height contributions of the items.
     * @param array[]    $boxes    `[item, left, area width, auto height]`
     * @param float|null $definite The height of the rows, if given.
     * @param float      $y        Offset of the first row in the grid.
     *
     * @return float The offset of the end of the last row.
     */
    private function position_rows(
        array $rows,
        array $spans,
        array $boxes,
        int $base_row,
        ?float $definite,
        float $gap,
        float $y,
        float $cb_x,
        float $cb_y
    ): float {
        $style = $this->_frame->get_style();
        $stretch = in_array($style->align_content, ["normal", "stretch"], true);
        $sizes = self::size_tracks($this->resolve_tracks($rows, $definite), $spans, $definite, $gap, $stretch);

        // `align-content` distributes the space left in a given height
        [$start, $between] = [0.0, 0.0];
        if ($definite !== null && !$stretch) {
            $free = $definite - array_sum($sizes) - $gap * max(count($sizes) - 1, 0);
            [$start, $between] = self::justify($style->align_content, $free, max(count($sizes), 1));
        }

        $offsets = [];
        $offset = $y + $start;
        foreach ($sizes as $size) {
            $offsets[] = $offset;
            $offset += $size + $gap + $between;
        }

        foreach ($boxes as [$item, $left, $area_width, $auto_height]) {
            $area = $item->grid_area;
            $row = $area["row"] - $base_row;
            $last = $row + $area["row_span"] - 1;
            $top = $offsets[$row];
            $this->align_item($item, $cb_x + $left, $cb_y + $top, $area_width, $offsets[$last] + $sizes[$last] - $top, $auto_height);

            $reflower = $item->get_reflower();
            if ($reflower instanceof self && $reflower->is_subgrid(0)) {
                $lines = [];
                for ($r = $row; $r <= $last; $r++) {
                    $lines[] = [$cb_y + $offsets[$r], $sizes[$r]];
                }
                $reflower->set_parent_rows($lines);
            }
        }

        return $sizes ? $offset - $gap - $between : $y;
    }

    public function resize_height(float $height): void
    {
        $layout = $this->resizable;

        // The rows of a subgrid are set by its parent
        if ($layout === null || $height - $layout["height"] <= 0.001 || $this->is_subgrid(0)) {
            return;
        }

        $this->resizable["height"] = $height;
        $box = $this->_frame->get_content_box();
        $this->position_rows(
            $layout["rows"],
            $layout["spans"],
            $layout["boxes"],
            $layout["first_row"],
            $height,
            $layout["gap"],
            0.0,
            $box["x"],
            $box["y"]
        );
    }

    /**
     * Height contributions of laid-out items to the rows from `$base_row` on.
     * The items of a subgrid size the rows it shares.
     *
     * @param array[] $boxes `[item, left, area width, auto height]`
     *
     * @return array[] `[row, span, min, max]`
     */
    private function get_height_contributions(array $boxes, int $base_row): array
    {
        $spans = [];

        foreach ($boxes as [$item]) {
            $area = $item->grid_area;
            $reflower = $item->get_reflower();

            if ($reflower instanceof self && $reflower->is_subgrid(0) && $reflower->resizable !== null) {
                foreach ($reflower->get_subgrid_row_contributions() as [$row, $span, $size]) {
                    $spans[] = [$area["row"] - $base_row + $row, $span, $size, $size];
                }
                continue;
            }

            $outer = $item->get_margin_height();
            $spans[] = [$area["row"] - $base_row, $area["row_span"], $outer, $outer];
        }

        return $spans;
    }

    /**
     * Height contributions of the items of this subgrid to the rows of the
     * parent grid, with its margin, border and padding added at its edges.
     */
    private function get_subgrid_row_contributions(): array
    {
        $style = $this->_frame->get_style();
        $span = $this->_frame->grid_area["row_span"];
        [$margins] = $this->get_box_extras($this->_frame, 0.0);
        $top = $margins["margin_top"] + (float) $style->length_in_pt([$style->border_top_width, $style->padding_top], 0);
        $bottom = $margins["margin_bottom"] + (float) $style->length_in_pt([$style->border_bottom_width, $style->padding_bottom], 0);

        $contributions = [];
        foreach ($this->resizable["spans"] as [$row, $row_span, $size]) {
            $extra = ($row === 0 ? $top : 0.0) + ($row + $row_span === $span ? $bottom : 0.0);
            $contributions[] = [$row, $row_span, $size + $extra];
        }

        return $contributions;
    }

    /**
     * Place the items of this subgrid in the rows of the parent grid, cut to
     * its content box.
     *
     * @param array[] $lines `[y, height]` of each row it spans.
     */
    private function set_parent_rows(array $lines): void
    {
        if ($this->resizable === null) {
            return;
        }

        $box = $this->_frame->get_content_box();
        foreach ($this->resizable["boxes"] as [$item, $left, $area_width, $auto_height]) {
            $area = $item->grid_area;
            [$first_y] = $lines[$area["row"]];
            [$last_y, $last_height] = $lines[$area["row"] + $area["row_span"] - 1];
            $top = max($first_y, $box["y"]);
            $bottom = min($last_y + $last_height, $box["y"] + $box["h"]);
            $this->align_item($item, $box["x"] + $left, $top, $area_width, max($bottom - $top, 0.0), $auto_height);
        }
    }

    /**
     * Column tracks of the explicit grid, with automatic repetitions expanded.
     *
     * @return array The tracks, the indices of the `auto-fit` ones, and the
     *               line names.
     */
    private function get_column_tracks(float $width, float $gap): array
    {
        $style = $this->_frame->get_style();

        if ($this->is_subgrid(1)) {
            return [array_fill(0, $this->_frame->grid_area["column_span"], ["auto", "auto"]), [], $this->inherited_names(1)];
        }
        if ($style->grid_template_columns === "none" || self::is_subgrid_value($style->grid_template_columns)) {
            return [[], [], []];
        }

        [$tracks, $repetition, $names] = $style->parse_grid_tracks($style->grid_template_columns);

        if ($repetition === null) {
            return [$tracks, [], $names];
        }

        [$index, $repeated, $fit, $repeated_names, $after] = $repetition;
        $fixed = function (array $track) use ($style, $width) {
            foreach ($track as $breadth) {
                if (!in_array($breadth, ["auto", "min-content", "max-content"], true) && substr($breadth, -2) !== "fr") {
                    return (float) $style->length_in_pt($breadth, $width);
                }
            }
            return 0.0;
        };

        $used = array_sum(array_map($fixed, $tracks)) + $gap * count($tracks);
        $size = array_sum(array_map($fixed, $repeated)) + $gap * count($repeated);
        $count = $size > 0 ? (int) max(min(floor(($width + $gap - $used) / $size + 0.0001), 1000), 1) : 1;

        $expanded = [];
        for ($i = 0; $i < $count; $i++) {
            foreach ($repeated_names as $name => $lines) {
                foreach ($lines as $line) {
                    $names[$name][] = $index + count($expanded) + $line;
                }
            }
            $expanded = array_merge($expanded, $repeated);
        }
        array_splice($tracks, $index, 0, $expanded);
        foreach ($after as $name => $lines) {
            foreach ($lines as $line) {
                $names[$name][] = $line + count($expanded);
            }
        }

        return [$tracks, $fit ? range($index, $index + count($expanded) - 1) : [], $names];
    }

    /**
     * Resolve the placement of every item and add the implicit columns.
     *
     * @param AbstractFrameDecorator[] $items
     *
     * @param array $names Line names of the columns.
     *
     * @return array The column tracks of the grid.
     */
    private function place(array $items, array $tracks, array $collapsible, array $names): array
    {
        $style = $this->_frame->get_style();
        $areas = [];
        $area_rows = 0;
        $area_columns = 0;

        if ($style->grid_template_areas !== "none") {
            [$areas, $area_rows, $area_columns] = $style->parse_grid_areas($style->grid_template_areas);
        }

        [$row_tracks, $row_names] = $this->get_row_template();
        $explicit_rows = max(count($row_tracks), $area_rows);
        $explicit_columns = max(count($tracks), $area_columns);
        $row_names = self::add_area_names($row_names, $areas, 0);
        $column_names = self::add_area_names($names, $areas, 1);
        $this->line_names = [$row_names, $column_names];

        $requests = [];
        foreach ($items as $item) {
            $s = $item->get_style();
            [$row, $row_span] = self::resolve_lines($s->grid_row_start, $s->grid_row_end, $explicit_rows, $row_names);
            [$column, $column_span] = self::resolve_lines($s->grid_column_start, $s->grid_column_end, $explicit_columns, $column_names);
            $requests[] = [$row, $column, $row_span, $column_span];
        }

        $flow = $style->grid_auto_flow;
        $dense = substr($flow, -5) === "dense";

        if (strncmp($flow, "column", 6) === 0) {
            // Placing in columns is placing in the rows of the transposed grid
            $transpose = function (array $request) {
                return [$request[1], $request[0], $request[3], $request[2]];
            };
            $placed = array_map($transpose, self::place_items(array_map($transpose, $requests), max($explicit_rows, 1), $dense));
        } else {
            $placed = self::place_items($requests, max($explicit_columns, 1), $dense);
        }

        // A subgrid has no implicit tracks in its subgridded axes
        foreach ([0 => $explicit_rows, 1 => $explicit_columns] as $axis => $count) {
            if ($this->is_subgrid($axis)) {
                foreach ($placed as &$area) {
                    $area[$axis] = min($area[$axis], $count - 1);
                    $area[$axis + 2] = min($area[$axis + 2], $count - $area[$axis]);
                }
                unset($area);
            }
        }

        $count = max($explicit_columns, 1);
        $occupied = [];
        foreach ($placed as [, $column, , $column_span]) {
            $count = max($count, $column + $column_span);
            for ($c = $column; $c < $column + $column_span; $c++) {
                $occupied[$c] = true;
            }
        }

        $auto = $style->parse_grid_tracks($style->grid_auto_columns)[0];
        $explicit = count($tracks);
        for ($i = $explicit; $i < $count; $i++) {
            $tracks[] = $auto[($i - $explicit) % count($auto)];
        }

        // Empty `auto-fit` tracks are removed
        $removed = array_diff($collapsible, array_keys($occupied));

        foreach ($items as $i => $item) {
            [$row, $column, $row_span, $column_span] = $placed[$i];
            $column -= count(array_filter($removed, function ($index) use ($column) {
                return $index < $column;
            }));
            $item->grid_area = compact("row", "column", "row_span", "column_span");
        }

        return array_values(array_diff_key($tracks, array_flip($removed)));
    }

    /**
     * Add the implicit line names of the named areas, `<area>-start` and
     * `<area>-end`.
     *
     * @param int $axis 0 for rows, 1 for columns.
     */
    private static function add_area_names(array $names, array $areas, int $axis): array
    {
        foreach ($areas as $name => $area) {
            $names["$name-start"][] = $area[$axis];
            $names["$name-end"][] = $area[$axis] + $area[$axis + 2];
        }

        return $names;
    }

    /**
     * Resolve a pair of grid-line values in one axis.
     *
     * A name `foo` matches the line `foo-start` (or `foo-end` for the end
     * line), which includes the edges of the area `foo`, and else the first
     * line named `foo`.
     *
     * `<name> <n>` is the n-th line with that name, counting from the end if
     * negative. Missing lines are taken from the implicit grid after the
     * explicit one.
     *
     * `span <n> <name>` spans to the n-th line with that name, away from the
     * other line; only a span is like `span 1`.
     *
     * shortcut: an unknown name is `auto`, as are missing lines before the
     * explicit grid.
     *
     * @param int|string $start
     * @param int|string $end
     * @param array      $names Line indices by name.
     *
     * @return array The track index, or `null` for automatic placement, and
     *               the span.
     */
    private static function resolve_lines($start, $end, int $explicit, array $names): array
    {
        $span_of = function ($value): ?array {
            if (!is_string($value) || strncmp($value, "span ", 5) !== 0) {
                return null;
            }
            $parts = explode(" ", $value);
            return [(int) $parts[1], $parts[2] ?? null];
        };
        $line = function ($value, bool $is_end) use ($explicit, $names, $span_of) {
            if (is_int($value)) {
                // shortcut: no implicit tracks before the explicit grid
                return max($value > 0 ? $value - 1 : $explicit + 1 + $value, 0);
            }
            if ($value === "auto" || $span_of($value) !== null) {
                return null;
            }
            if (preg_match('/^(\S+) (-?\d+)$/', $value, $match)) {
                $lines = $names[$match[1]] ?? [];
                sort($lines);
                $n = (int) $match[2];
                $count = count($lines);
                if ($n > 0) {
                    return $n <= $count ? $lines[$n - 1] : $explicit + $n - $count;
                }
                return -$n <= $count ? $lines[$count + $n] : null;
            }
            foreach ([$value . ($is_end ? "-end" : "-start"), $value] as $name) {
                if (isset($names[$name])) {
                    return min($names[$name]);
                }
            }
            return null;
        };

        $from = $line($start, false);
        $to = $line($end, true);
        $start_span = $span_of($start);
        $end_span = $span_of($end);

        if ($from !== null && $to !== null) {
            return [min($from, $to), max(abs($to - $from), 1)];
        }
        if ($to !== null) {
            [$n, $name] = $start_span ?? [1, null];
            if ($name === null) {
                return [max($to - $n, 0), $n];
            }
            // shortcut: missing lines before the explicit grid are line 1
            $before = array_values(array_filter($names[$name] ?? [], function ($l) use ($to) {
                return $l < $to;
            }));
            rsort($before);
            $from = $before[$n - 1] ?? 0;
            return [min($from, $to), max($to - $from, 1)];
        }
        if ($from !== null) {
            [$n, $name] = $end_span ?? [1, null];
            if ($name === null) {
                return [$from, $n];
            }
            // Implicit lines after the explicit grid have every name
            $after = array_values(array_filter($names[$name] ?? [], function ($l) use ($from) {
                return $l > $from;
            }));
            sort($after);
            $to = $after[$n - 1] ?? max($explicit, $from) + $n - count($after);
            return [$from, max($to - $from, 1)];
        }

        // Without a definite line the end span is ignored, and a named span
        // is a span of 1
        [$n, $name] = $start_span ?? $end_span ?? [1, null];
        return [null, $name === null ? $n : 1];
    }

    /**
     * Place the items which have no definite position.
     *
     * @link https://www.w3.org/TR/css-grid-1/#auto-placement-algo
     *
     * @param array[] $requests `[row, column, row span, column span]`, with
     *                          `null` for an automatic row or column.
     * @param int     $columns  Number of explicit columns.
     * @param bool    $dense    Whether to fill earlier holes in the grid.
     *
     * @return array[] The same, with every position resolved.
     */
    public static function place_items(array $requests, int $columns, bool $dense = false): array
    {
        foreach ($requests as [, $column, , $column_span]) {
            $columns = max($columns, ($column ?? 0) + $column_span);
        }

        $cells = [];
        $placed = [];
        $is_free = function (int $row, int $column, int $row_span, int $column_span) use (&$cells) {
            for ($r = $row; $r < $row + $row_span; $r++) {
                for ($c = $column; $c < $column + $column_span; $c++) {
                    if (isset($cells[$r][$c])) {
                        return false;
                    }
                }
            }
            return true;
        };
        $take = function (int $i, int $row, int $column) use (&$cells, &$placed, $requests) {
            [, , $row_span, $column_span] = $requests[$i];
            for ($r = $row; $r < $row + $row_span; $r++) {
                for ($c = $column; $c < $column + $column_span; $c++) {
                    $cells[$r][$c] = true;
                }
            }
            $placed[$i] = [$row, $column, $row_span, $column_span];
        };

        // Fully positioned items, then those locked to a row
        foreach ($requests as $i => [$row, $column]) {
            if ($row !== null && $column !== null) {
                $take($i, $row, $column);
            }
        }
        foreach ($requests as $i => [$row, $column, $row_span, $column_span]) {
            if ($row !== null && $column === null) {
                for ($c = 0; !$is_free($row, $c, $row_span, $column_span); $c++);
                $take($i, $row, $c);
                $columns = max($columns, $c + $column_span);
            }
        }

        $cursor_row = 0;
        $cursor_column = 0;

        foreach ($requests as $i => [$row, $column, $row_span, $column_span]) {
            if ($row !== null) {
                continue;
            }

            if ($dense) {
                $cursor_row = 0;
                $cursor_column = 0;
            }

            if ($column !== null) {
                $cursor_row += $column < $cursor_column ? 1 : 0;
                $cursor_column = $column;
                while (!$is_free($cursor_row, $column, $row_span, $column_span)) {
                    $cursor_row++;
                }
            } else {
                while ($cursor_column + $column_span > $columns
                    || !$is_free($cursor_row, $cursor_column, $row_span, $column_span)
                ) {
                    if (++$cursor_column + $column_span > $columns) {
                        $cursor_column = 0;
                        $cursor_row++;
                    }
                }
            }

            $take($i, $cursor_row, $cursor_column);
        }

        ksort($placed);

        return $placed;
    }

    /**
     * Resolve lengths and percentages of the tracks. Percentages of an
     * indefinite size are `auto`.
     */
    private function resolve_tracks(array $tracks, ?float $reference): array
    {
        $style = $this->_frame->get_style();
        $resolve = function (string $breadth) use ($style, $reference) {
            if (in_array($breadth, ["auto", "min-content", "max-content"], true) || substr($breadth, -2) === "fr") {
                return $breadth;
            }
            if ($reference === null && Helpers::is_percent($breadth)) {
                return "auto";
            }
            return (float) $style->length_in_pt($breadth, $reference ?? 0);
        };

        return array_map(function (array $track) use ($resolve) {
            return [$resolve($track[0]), $resolve($track[1])];
        }, array_values($tracks));
    }

    /**
     * Size the tracks of one axis.
     *
     * @link https://www.w3.org/TR/css-grid-1/#algo-track-sizing
     *
     * @param array[]    $tracks    `[min, max]` with lengths as floats.
     * @param array[]    $spans     `[track, span, min-content, max-content]`
     *                              of every item.
     * @param float|null $available Size of the grid, `null` if indefinite.
     * @param float      $gap
     * @param bool       $stretch   Whether `auto` tracks fill the free space.
     *
     * @return float[]
     */
    public static function size_tracks(array $tracks, array $spans, ?float $available, float $gap, bool $stretch): array
    {
        $count = count($tracks);
        $base = [];
        $limit = [];
        $factor = [];

        foreach ($tracks as $i => [$min, $max]) {
            $base[$i] = is_float($min) ? $min : 0.0;
            $limit[$i] = is_float($max) ? $max : 0.0;
            if (is_string($max) && substr($max, -2) === "fr") {
                $factor[$i] = (float) $max;
            }
        }

        // Items spanning a single track first
        usort($spans, function (array $a, array $b) {
            return $a[1] <=> $b[1];
        });

        foreach ($spans as [$start, $span, $min_content, $max_content]) {
            $covered = range($start, $start + $span - 1);

            foreach (["base", "limit"] as $kind) {
                $function = $kind === "base" ? 0 : 1;
                $intrinsic = array_values(array_filter($covered, function ($i) use ($tracks, $function) {
                    return !is_float($tracks[$i][$function]);
                }));

                if (!$intrinsic) {
                    continue;
                }

                $current = $gap * ($span - 1);
                foreach ($covered as $i) {
                    $current += $kind === "base" ? $base[$i] : $limit[$i];
                }

                foreach ($intrinsic as $i) {
                    $keyword = $tracks[$i][$function];
                    $wanted = $keyword === ($kind === "base" ? "max-content" : "min-content")
                        ? ($kind === "base" ? $max_content : $min_content)
                        : ($kind === "base" ? $min_content : $max_content);
                    $extra = max($wanted - $current, 0.0) / count($intrinsic);

                    if ($kind === "base") {
                        $base[$i] += $extra;
                    } else {
                        $limit[$i] += $extra;
                    }
                }
            }
        }

        foreach ($tracks as $i => [$min, $max]) {
            $limit[$i] = max($limit[$i], $base[$i]);
        }

        if ($available === null) {
            // Flexible tracks share the size of the largest one
            $unit = 0.0;
            foreach ($factor as $i => $f) {
                $unit = max($unit, $limit[$i] / max($f, 1));
            }
            foreach ($factor as $i => $f) {
                $limit[$i] = max($base[$i], $unit * $f);
            }
            return $limit;
        }

        $sizes = $base;
        $free = $available - $gap * max($count - 1, 0) - array_sum($sizes);

        // Grow towards the growth limits
        while ($free > 0.001) {
            $growable = [];
            foreach ($sizes as $i => $size) {
                if (!isset($factor[$i]) && $limit[$i] - $size > 0.001) {
                    $growable[] = $i;
                }
            }
            if (!$growable) {
                break;
            }
            $share = $free / count($growable);
            foreach ($growable as $i) {
                $grow = min($share, $limit[$i] - $sizes[$i]);
                $sizes[$i] += $grow;
                $free -= $grow;
            }
        }

        if ($factor) {
            $flexible = $factor;
            do {
                $leftover = $available - $gap * max($count - 1, 0) - array_sum(array_diff_key($sizes, $flexible));
                $unit = max($leftover, 0) / max(array_sum($flexible), 1);
                // Tracks too small for their content don't flex
                $frozen = false;
                foreach ($flexible as $i => $f) {
                    if ($base[$i] > $unit * $f) {
                        unset($flexible[$i]);
                        $frozen = true;
                    }
                }
            } while ($frozen && $flexible);

            foreach ($flexible as $i => $f) {
                $sizes[$i] = $unit * $f;
            }
        } elseif ($stretch && $free > 0) {
            $auto = array_keys(array_filter($tracks, function (array $track) {
                return $track[1] === "auto";
            }));
            foreach ($auto as $i) {
                $sizes[$i] += $free / count($auto);
            }
        }

        return $sizes;
    }

    /**
     * @param AbstractFrameDecorator[] $items
     */
    private function get_width_contributions(array $items): array
    {
        $contributions = [];

        foreach ($items as $item) {
            $reflower = $item->get_reflower();

            // The items of a subgrid size the columns it shares
            if ($reflower instanceof self && $reflower->is_subgrid()) {
                $contributions = array_merge($contributions, $reflower->get_subgrid_contributions());
                continue;
            }

            self::save_counters($item);
            [$min, $max] = $item->get_min_max_width();
            $contributions[] = [$item->grid_area["column"], $item->grid_area["column_span"], $min, $max];
        }

        return $contributions;
    }

    /**
     * Width contributions of the items of this subgrid to the columns of the
     * parent grid. The margin, border and padding of the subgrid are added to
     * the items at its edges.
     */
    private function get_subgrid_contributions(): array
    {
        $frame = $this->_frame;
        $style = $frame->get_style();
        $area = $frame->grid_area;
        $span = $area["column_span"];
        [$items] = $this->get_items();
        $this->place($items, array_fill(0, $span, ["auto", "auto"]), [], []);

        [$margins] = $this->get_box_extras($frame, 0.0);
        $left = $margins["margin_left"] + (float) $style->length_in_pt([$style->border_left_width, $style->padding_left], 0);
        $right = $margins["margin_right"] + (float) $style->length_in_pt([$style->border_right_width, $style->padding_right], 0);

        $contributions = [];
        foreach ($items as $item) {
            $column = min($item->grid_area["column"], $span - 1);
            $column_span = min($item->grid_area["column_span"], $span - $column);
            $extra = ($column === 0 ? $left : 0.0) + ($column + $column_span === $span ? $right : 0.0);
            [$min, $max] = $item->get_min_max_width();
            $contributions[] = [$area["column"] + $column, $column_span, $min + $extra, $max + $extra];
        }

        return $contributions;
    }

    /**
     * Group the rows which are connected by spanning items. A grid that can't
     * be split is a single group.
     *
     * @param AbstractFrameDecorator[] $items
     *
     * @return array[] `[first row, row after the last, items]`
     */
    private function group_rows(array $items, int $first_row, int $row_count, bool $splittable): array
    {
        if ($row_count <= $first_row) {
            return [];
        }

        $starts = [$first_row];
        for ($row = $first_row + 1; $splittable && $row < $row_count; $row++) {
            foreach ($items as $item) {
                $area = $item->grid_area;
                if ($area["row"] < $row && $area["row"] + $area["row_span"] > $row) {
                    continue 2;
                }
            }
            $starts[] = $row;
        }

        $groups = [];
        foreach ($starts as $i => $from) {
            $to = $starts[$i + 1] ?? $row_count;
            $groups[] = [$from, $to, array_values(array_filter($items, function ($item) use ($from, $to) {
                return $item->grid_area["row"] >= $from && $item->grid_area["row"] < $to;
            }))];
        }

        return $groups;
    }

    /**
     * Whether this grid takes its rows (axis 0) or columns (axis 1) from the
     * parent grid.
     */
    private function is_subgrid(int $axis = 1): bool
    {
        $style = $this->_frame->get_style();
        $template = $axis === 0 ? $style->grid_template_rows : $style->grid_template_columns;

        return self::is_subgrid_value($template) && isset($this->_frame->grid_area[$axis === 0 ? "row_span" : "column_span"]);
    }

    /**
     * Whether a template value is `subgrid`, with or without line names.
     */
    private static function is_subgrid_value(string $template): bool
    {
        return strncmp($template, "subgrid", 7) === 0;
    }

    /**
     * Explicit row tracks and their line names.
     */
    private function get_row_template(): array
    {
        $style = $this->_frame->get_style();

        if ($this->is_subgrid(0)) {
            return [array_fill(0, $this->_frame->grid_area["row_span"], ["auto", "auto"]), $this->inherited_names(0)];
        }
        if ($style->grid_template_rows === "none" || self::is_subgrid_value($style->grid_template_rows)) {
            return [[], []];
        }

        [$tracks, , $names] = $style->parse_grid_tracks($style->grid_template_rows);

        return [$tracks, $names];
    }

    /**
     * The line names of the parent grid in the tracks this subgrid spans, and
     * its own ones, as in `subgrid [a] [b]`.
     *
     * shortcut: `repeat()` in the own line names is not supported.
     */
    private function inherited_names(int $axis): array
    {
        $style = $this->_frame->get_style();
        $area = $this->_frame->grid_area;
        [$start, $span] = $axis === 0 ? [$area["row"], $area["row_span"]] : [$area["column"], $area["column_span"]];
        $names = [];

        $parent = $this->_frame->get_parent();
        $reflower = $parent ? $parent->get_reflower() : null;
        if ($reflower instanceof self && $reflower->line_names !== null) {
            foreach ($reflower->line_names[$axis] as $name => $lines) {
                foreach ($lines as $line) {
                    if ($line >= $start && $line <= $start + $span) {
                        $names[$name][] = $line - $start;
                    }
                }
            }
        }

        $template = $axis === 0 ? $style->grid_template_rows : $style->grid_template_columns;
        preg_match_all('/\[([^\]]*)\]/', $template, $groups);
        foreach (array_slice($groups[1], 0, $span + 1) as $line => $group) {
            foreach (preg_split('/\s+/', trim($group), -1, PREG_SPLIT_NO_EMPTY) as $name) {
                $names[$name][] = $line;
            }
        }

        return $names;
    }

    /**
     * The columns of the parent grid spanned by this subgrid, relative to the
     * content box, and cut to it.
     */
    private function get_subgrid_columns(float $cb_x, float $width): array
    {
        $area = $this->_frame->grid_area;
        $parent = array_slice($area["columns"], $area["column"], $area["column_span"]);
        // The containing block of this grid starts at its first column
        $origin = $this->_frame->get_containing_block("x") - $parent[0][0] - $cb_x;

        $columns = [];
        foreach ($parent as [$x, $size]) {
            $left = max($origin + $x, 0.0);
            $right = min($origin + $x + $size, $width);
            $columns[] = [$left, max($right - $left, 0.0)];
        }

        return $columns;
    }

    private function get_justification(AbstractFrameDecorator $item): string
    {
        $justify = $item->get_style()->justify_self;

        return $justify === "auto" ? $this->_frame->get_style()->justify_items : $justify;
    }

    private function layout_item(AbstractFrameDecorator $item, float $area_width): void
    {
        $style = $item->get_style();
        [$margins, $outer] = $this->get_box_extras($item, $area_width);

        // Images keep their own size
        if (!($item instanceof ImageFrameDecorator) && $style->width === "auto") {
            $item_width = max($area_width - $outer, 0);

            if ($this->get_justification($item) !== "stretch") {
                [$min_content, $max_content] = $this->get_intrinsic_width($item);
                $item_width = min(max($min_content, $item_width), $max_content);
            }
            $style->set_used("width", $item_width);
        }

        $this->reflow_item($item, $margins);
    }

    private function align_item(
        AbstractFrameDecorator $item,
        float $x,
        float $y,
        float $area_width,
        float $area_height,
        bool $auto_height
    ): void {
        $style = $item->get_style();
        $align = $this->get_alignment($item);

        if ($align === "stretch" && $auto_height && !($item instanceof ImageFrameDecorator)) {
            $extra = $item->get_margin_height() - (float) $style->length_in_pt($style->height, $area_height);
            $style->set_used("height", Helpers::clamp(
                max($area_height - $extra, 0),
                (float) $style->length_in_pt($style->min_height === "auto" ? 0 : $style->min_height, $area_height),
                $style->max_height === "none" ? INF : (float) $style->length_in_pt($style->max_height, $area_height)
            ));
            $this->resize_item($item);
        }

        $justify = $this->get_justification($item);
        $free_x = $area_width - $item->get_margin_width();
        $free_y = $area_height - $item->get_margin_height();
        $x += $justify === "flex-end" ? $free_x : ($justify === "center" ? $free_x / 2 : 0);
        $y += $align === "flex-end" ? $free_y : ($align === "center" ? $free_y / 2 : 0);

        [$item_x, $item_y] = $item->get_position();
        $item->move($x - $item_x, $y - $item_y);
    }

    public function get_min_max_child_width(): array
    {
        if (!is_null($this->_min_max_child_cache)) {
            return $this->_min_max_child_cache;
        }

        $style = $this->_frame->get_style();
        [$items] = $this->get_items();
        $gap = (float) $style->length_in_pt($style->column_gap, 0);
        [$tracks, $collapsible, $names] = $this->get_column_tracks(0.0, $gap);
        // The placement kept for a continued grid must not be overwritten
        $areas = array_map(function (AbstractFrameDecorator $item) {
            return $item->grid_area;
        }, $items);
        $tracks = $this->resolve_tracks($this->place($items, $tracks, $collapsible, $names), null);
        $contributions = $this->get_width_contributions($items);
        foreach ($items as $i => $item) {
            $item->grid_area = $areas[$i];
        }
        $gaps = $gap * max(count($tracks) - 1, 0);

        // With no free space the tracks have their min-content size
        $min = array_sum(self::size_tracks($tracks, $contributions, 0.0, $gap, false));
        $max = array_sum(self::size_tracks($tracks, $contributions, null, $gap, false));

        return $this->_min_max_child_cache = [$min + $gaps, $max + $gaps];
    }
}
