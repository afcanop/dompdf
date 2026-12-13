<?php
namespace Dompdf\Tests\LayoutTest;

use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\Tests\TestCase;

final class GridTest extends TestCase
{
    /**
     * Render the markup and return `[x, y, w, h, page]` of the border box of
     * every element with an id.
     */
    private function layout(string $body, string $css = ""): array
    {
        $boxes = [];
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([[
            "event" => "begin_frame",
            "f" => function (Frame $frame, $canvas) use (&$boxes) {
                $node = $frame->get_node();
                if ($node instanceof \DOMElement && $node->hasAttribute("id")) {
                    $box = $frame->get_border_box();
                    $boxes[$node->getAttribute("id")] = [
                        round($box["x"]), round($box["y"]), round($box["w"]), round($box["h"]),
                        $canvas->get_page_number()
                    ];
                }
            }
        ]]);
        $dompdf->loadHtml(
            "<html><head><style>@page { size: 400pt 300pt; margin: 0 } body { margin: 0; font-size: 10pt }
            .g { display: grid; width: 300pt } $css</style></head><body>$body</body></html>"
        );
        $dompdf->render();

        return $boxes;
    }

    private function assertBoxes(array $expected, array $actual, string $message = ""): void
    {
        foreach ($expected as $id => $box) {
            $this->assertArrayHasKey($id, $actual, $message);
            $this->assertEquals($box, array_slice($actual[$id], 0, count($box)), "Box of #$id $message");
        }
    }

    private function items(array $ids, string $style = "height: 20pt"): string
    {
        return implode("", array_map(function ($id) use ($style) {
            return "<div id='$id' style='$style'></div>";
        }, $ids));
    }

    public function testFixedAndFlexibleColumnsWithGap(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: 60pt 1fr 2fr; gap: 5pt 15pt'>"
            . $this->items(["a", "b", "c", "d"]) . "</div><div id='after'>x</div>"
        );

        $this->assertBoxes([
            "a" => [0, 0, 60, 20], "b" => [75, 0, 70, 20], "c" => [160, 0, 140, 20], "d" => [0, 25, 60, 20]
        ], $boxes);
        $this->assertEquals(45, $boxes["after"][1]);
    }

    public function testRepeatAndAutoFill(): void
    {
        foreach (["repeat(3, 1fr)", "repeat(auto-fill, minmax(90pt, 1fr))"] as $columns) {
            $boxes = $this->layout("<div class='g' style='grid-template-columns: $columns'>" . $this->items(["a", "b", "c", "d"]) . "</div>");

            $this->assertBoxes(["b" => [100, 0, 100, 20], "c" => [200, 0, 100, 20], "d" => [0, 20, 100, 20]], $boxes);
        }
    }

    public function testAutoFitCollapsesEmptyTracks(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: repeat(auto-fit, minmax(60pt, 1fr))'>" . $this->items(["a", "b"]) . "</div>"
        );

        $this->assertBoxes(["a" => [0, 0, 150, 20], "b" => [150, 0, 150, 20]], $boxes);
    }

    public function testLinePlacementAndSpans(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: repeat(3, 100pt); grid-auto-rows: 20pt'>
            <div id='a' style='grid-column: 1 / -1'></div>
            <div id='b' style='grid-column: 3; grid-row: 2 / span 2'></div>
            <div id='c' style='grid-column: span 2'></div>
            <div id='d'></div><div id='e'></div></div>"
        );

        $this->assertBoxes([
            "a" => [0, 0, 300, 20], "b" => [200, 20, 100, 40], "c" => [0, 20, 200, 20],
            "d" => [0, 40, 100, 20], "e" => [100, 40, 100, 20]
        ], $boxes);
    }

    public function testTemplateAreas(): void
    {
        $boxes = $this->layout(
            "<div class='g' style=\"grid-template-columns: 80pt 1fr; grid-template-areas: 'head head' 'side main' 'foot foot'\">
            <div id='f' style='grid-area: foot; height: 10pt'></div><div id='m' style='grid-area: main; height: 100pt'></div>
            <div id='s' style='grid-area: side'></div><div id='h' style='grid-area: head; height: 30pt'></div></div>"
        );

        $this->assertBoxes([
            "h" => [0, 0, 300, 30], "s" => [0, 30, 80, 100], "m" => [80, 30, 220, 100], "f" => [0, 130, 300, 10]
        ], $boxes);
    }

    public function testAutoColumnsFollowContent(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: auto 1fr'><div id='a'><div style='width: 40pt; height: 10pt'></div></div><div id='b'></div></div>"
        );

        $this->assertBoxes(["a" => [0, 0, 40, 10], "b" => [40, 0, 260, 10]], $boxes);
    }

    public function testAlignment(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: 100pt 100pt; height: 100pt; justify-content: center'>
            <div id='a' style='width: 20pt; height: 20pt; justify-self: center; align-self: center'></div>
            <div id='b' style='width: 20pt; height: 20pt; justify-self: end; align-self: end'></div></div>"
        );

        $this->assertBoxes(["a" => [90, 40, 20, 20], "b" => [230, 80, 20, 20]], $boxes);
    }

    public function testFlexibleRowsAreEqual(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-rows: repeat(2, 1fr)'><div id='a'><div style='height: 10pt'></div></div>
            <div id='b'><div style='height: 40pt'></div></div></div>"
        );

        $this->assertBoxes(["a" => [0, 0, 300, 40], "b" => [0, 40, 300, 40]], $boxes);
    }

    public function testInlineGridShrinksToFit(): void
    {
        $boxes = $this->layout(
            "<div id='g' style='display: inline-grid; grid-template-columns: auto auto; column-gap: 10pt'>
            <div style='width: 30pt'>a</div><div style='width: 40pt'>b</div></div>"
        );

        $this->assertEquals(80, $boxes["g"][2]);
    }

    public function testCoexistsWithFlex(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: 1fr 1fr'>
            <div style='display: flex; justify-content: space-between'>" . $this->items(["a", "b"], "width: 20pt; height: 20pt") . "</div>
            <div></div></div>
            <div style='display: flex; width: 300pt'><div class='g' style='flex: 1; width: auto; grid-template-columns: 1fr 1fr'>"
            . $this->items(["c", "d"]) . "</div></div>"
        );

        $this->assertBoxes(["a" => [0, 0], "b" => [130, 0], "c" => [0, 20, 150, 20], "d" => [150, 20, 150, 20]], $boxes);
    }

    public function testBreaksBetweenRowsKeepingColumns(): void
    {
        // The explicit placement and the width of the `auto` column are kept
        $boxes = $this->layout(
            "<div style='height: 250pt'></div><div class='g' style='grid-template-columns: auto 1fr'>
            <div id='a' style='height: 20pt'><div style='width: 50pt'></div></div><div id='b' style='height: 20pt'></div>
            <div id='d' style='height: 40pt; grid-column: 2'></div></div><div id='after'>x</div>"
        );

        $this->assertBoxes(["a" => [0, 250, 50, 20, 1], "b" => [50, 250, 250, 20, 1], "d" => [50, 0, 250, 40, 2]], $boxes);
        $this->assertEquals([40, 2], [$boxes["after"][1], $boxes["after"][4]]);
    }

    public function testSpannedRowsStayTogether(): void
    {
        $boxes = $this->layout(
            "<div style='height: 240pt'></div><div class='g' style='grid-template-columns: 1fr 1fr'>"
            . $this->items(["a", "b"], "height: 30pt") . "<div id='c' style='grid-row: span 2'></div>"
            . $this->items(["d", "e"], "height: 30pt") . "</div>"
        );

        $this->assertEquals([1, 1, 2, 2, 2], array_column([$boxes["a"], $boxes["b"], $boxes["c"], $boxes["d"], $boxes["e"]], 4));
    }

    public function testLongGridLosesNothing(): void
    {
        $ids = array_map(function ($i) {
            return "i$i";
        }, range(0, 79));
        $boxes = $this->layout("<div class='g' style='grid-template-columns: 1fr 1fr'>" . $this->items($ids) . "</div>");

        $this->assertCount(80, $boxes);
        foreach ($boxes as $box) {
            $this->assertLessThanOrEqual(300, $box[1] + $box[3]);
        }
        $this->assertEquals(3, $boxes["i79"][4]);
    }

    public function testLineNames(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: [full-start] 50pt [main-start] 1fr [main-end] 50pt [full-end]'>
            <div id='a' style='grid-column: main; height: 20pt'></div>
            <div id='b' style='grid-column: full-start / main-end; height: 20pt'></div>
            <div id='c' style='grid-column: main-end / full; height: 20pt'></div></div>"
        );

        $this->assertBoxes(["a" => [50, 0, 200, 20], "b" => [0, 20, 250, 20], "c" => [250, 20, 50, 20]], $boxes);
    }

    public function testLineNamesAroundAutoRepetition(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: [first] repeat(auto-fill, [col] 100pt) [last]'>
            <div id='a' style='grid-column: first / last; height: 20pt'></div>
            <div id='b' style='grid-column: last; height: 20pt'></div></div>"
        );

        $this->assertBoxes(["a" => [0, 0, 300, 20]], $boxes);
        $this->assertEquals(300, $boxes["b"][0]);
    }

    public function testAutoFlowColumn(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-rows: 20pt 20pt; grid-auto-flow: column; grid-auto-columns: 50pt'>"
            . $this->items(["a", "b", "c"], "") . "</div>"
        );

        $this->assertBoxes(["a" => [0, 0, 50, 20], "b" => [0, 20, 50, 20], "c" => [50, 0, 50, 20]], $boxes);
    }

    public function testDensePacking(): void
    {
        $items = "<div id='a'></div><div id='b' style='grid-column: span 3'></div><div id='c'></div>";

        $boxes = $this->layout("<div class='g' style='grid-template-columns: repeat(3, 100pt); grid-auto-rows: 20pt'>$items</div>");
        $this->assertBoxes(["a" => [0, 0], "b" => [0, 20], "c" => [0, 40]], $boxes);

        $boxes = $this->layout("<div class='g' style='grid-template-columns: repeat(3, 100pt); grid-auto-rows: 20pt; grid-auto-flow: dense'>$items</div>");
        $this->assertBoxes(["a" => [0, 0], "b" => [0, 20], "c" => [100, 0]], $boxes);
    }

    public function testAlignContent(): void
    {
        foreach (["center" => [30, 50], "flex-end" => [60, 80], "space-between" => [0, 80], "space-evenly" => [20, 60]] as $align => $tops) {
            $boxes = $this->layout(
                "<div class='g' style='height: 100pt; grid-template-rows: 20pt 20pt; align-content: $align'>" . $this->items(["a", "b"], "") . "</div>"
            );
            $this->assertEquals($tops, [$boxes["a"][1], $boxes["b"][1]], $align);
        }
    }

    public function testSubgridColumns(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: 100pt 50pt 150pt'>
            <div style='grid-column: 1 / -1; display: grid; grid-template-columns: subgrid; padding: 0 10pt'>"
            . $this->items(["a", "b", "c", "d"]) . "</div>"
            . $this->items(["e"]) . "</div>"
        );

        $this->assertBoxes([
            "a" => [10, 0, 90, 20], "b" => [100, 0, 50, 20], "c" => [150, 0, 140, 20], "d" => [10, 20, 90, 20], "e" => [0, 40, 100, 20]
        ], $boxes);
    }

    public function testSubgridItemsSizeParentColumns(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: auto 1fr'>
            <div style='grid-column: span 2; display: grid; grid-template-columns: subgrid; padding-left: 5pt'>
            <div id='a'><div style='width: 80pt; height: 10pt'></div></div><div id='b'></div></div>
            <div id='c' style='height: 10pt'></div></div>"
        );

        $this->assertBoxes(["a" => [5, 0, 80, 10], "b" => [85, 0, 215, 10], "c" => [0, 10, 85, 10]], $boxes);
    }

    public function testSubgridRows(): void
    {
        $card = function (string $id, int $title, int $body) {
            return "<div id='$id' style='grid-row: span 2; display: grid; grid-template-rows: subgrid'>
                <div id='$id-title' style='height: {$title}pt'></div><div id='$id-body' style='height: {$body}pt'></div></div>";
        };
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: 1fr 1fr'>" . $card("a", 40, 10) . $card("b", 10, 30) . "</div><div id='after'>x</div>"
        );

        // Titles share the first row, bodies the second
        $this->assertBoxes([
            "a" => [0, 0, 150, 70], "a-body" => [0, 40, 150, 10], "b-title" => [150, 0, 150, 10], "b-body" => [150, 40, 150, 30]
        ], $boxes);
        $this->assertEquals(70, $boxes["after"][1]);
    }

    public function testSubgridInheritsLineNames(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: [a] 50pt [b] 100pt [c] 150pt [d]'>
            <div style='grid-column: b / d; display: grid; grid-template-columns: subgrid'>
            <div id='x' style='grid-column: c / d; height: 10pt'></div></div></div>"
        );

        $this->assertBoxes(["x" => [150, 0, 150, 10]], $boxes);
    }

    public function testNthNamedLine(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: repeat(3, [col] 100pt)'>
            <div id='a' style='grid-column: col 2 / col 3; height: 10pt'></div>
            <div id='b' style='grid-column: col -1; height: 10pt'></div>
            <div id='c' style='grid-column: 2 col / span 2; height: 10pt'></div></div>"
        );

        $this->assertBoxes(["a" => [100, 0, 100, 10], "b" => [200, 0, 100, 10], "c" => [100, 10, 200, 10]], $boxes);
    }

    public function testSpanToNamedLine(): void
    {
        // Lines 0 a, 1, 2 a, 3, 4 a
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: [a] 50pt 50pt [a] 50pt 50pt [a] 50pt 50pt'>
            <div id='x' style='grid-column: 2 / span a; height: 10pt'></div>
            <div id='y' style='grid-row: 2; grid-column: span a 2 / 5; height: 10pt'></div>
            <div id='z' style='grid-row: 3; grid-column: 3 / span 3 a; height: 10pt'></div>
            <div id='w' style='grid-row: 4; grid-column: span a; height: 10pt'></div></div>"
        );

        $this->assertBoxes([
            "x" => [50, 0, 50, 10],
            "y" => [0, 10, 200, 10],
            // Two named lines after line 3, then the first implicit one
            "z" => [100, 20, 200, 10],
            // Without a definite line, a named span is a span of 1
            "w" => [0, 30, 50, 10]
        ], $boxes);
    }

    public function testSubgridOwnLineNames(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: [p] 50pt 100pt 150pt'>
            <div style='grid-column: 1 / -1; display: grid; grid-template-columns: subgrid [] [mid] [] [last]'>
            <div id='x' style='grid-column: mid / last; height: 10pt'></div>
            <div id='y' style='grid-column: p; height: 10pt'></div></div></div>"
        );

        $this->assertBoxes(["x" => [50, 0, 250, 10], "y" => [0, 10, 50, 10]], $boxes);
    }

    public function testPercentHeightInStretchedItem(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: 1fr 1fr'>
            <div id='a'><div id='in' style='height: 100%'><div id='deep' style='height: 50%'></div></div></div>
            <div style='height: 80pt'></div></div>"
        );

        $this->assertBoxes(["a" => [0, 0, 150, 80], "in" => [0, 0, 150, 80], "deep" => [0, 0, 150, 40]], $boxes);
    }

        public function testStretchedHeightReachesNestedGrid(): void
    {
        $boxes = $this->layout(
            "<div class='g' style='grid-template-columns: 1fr 1fr'>
            <div id='card' style='display: grid; grid-template-rows: auto 1fr auto'>"
            . $this->items(["head", "body", "foot"], "height: 10pt") . "</div><div style='height: 100pt'></div></div>"
        );

        $this->assertBoxes(["card" => [0, 0, 150, 100], "body" => [0, 10, 150, 10], "foot" => [0, 90, 150, 10]], $boxes);
    }

    public function testTemplateShorthands(): void
    {
        foreach (["grid-template", "grid"] as $property) {
            $boxes = $this->layout(
                "<div class='g' style='$property: \"head head\" 30pt \"side main\" 20pt / 100pt 1fr'>
                <div id='m' style='grid-area: main'></div><div id='h' style='grid-area: head'></div></div>"
            );
            $this->assertBoxes(["h" => [0, 0, 300, 30], "m" => [100, 30, 200, 20]], $boxes, $property);
        }

        $boxes = $this->layout("<div class='g' style='grid: auto-flow 25pt / 1fr 2fr'>" . $this->items(["a", "b", "c"], "") . "</div>");
        $this->assertBoxes(["b" => [100, 0, 200, 25], "c" => [0, 25, 100, 25]], $boxes);
    }

    public function testShorthandsAndParsing(): void
    {
        $dompdf = new Dompdf();
        $style = $dompdf->getCss()->create_style();
        $lines = function () use ($style) {
            return [$style->grid_row_start, $style->grid_column_start, $style->grid_row_end, $style->grid_column_end];
        };

        $style->set_prop("grid-area", "main");
        $this->assertSame(["main", "main", "main", "main"], $lines());
        $style->set_prop("grid-area", "2 / 1 / span 2 / -1");
        $this->assertSame([2, 1, "span 2", -1], $lines());
        $style->set_prop("grid-column", "main 2");
        $this->assertSame(["main 2", "auto"], [$style->grid_column_start, $style->grid_column_end]);
        $style->set_prop("grid-row", "-1 main / span 2");
        $this->assertSame(["main -1", "span 2"], [$style->grid_row_start, $style->grid_row_end]);
        $style->set_prop("grid-column", "main span / 2 span main");
        $this->assertSame(["span 1 main", "span 2 main"], [$style->grid_column_start, $style->grid_column_end]);
        // Invalid, so the previous value is kept
        $style->set_prop("grid-column", "span 0 main");
        $this->assertSame("span 1 main", $style->grid_column_start);
        $style->set_prop("grid-template-columns", "SubGrid [a]  [b c]");
        $this->assertSame("subgrid [a] [b c]", $style->grid_template_columns);
        $style->set_prop("grid-gap", "4pt");
        $this->assertSame([4.0, 4.0], [$style->row_gap, $style->column_gap]);

        $this->assertSame(["start" => [0], "End" => [1]], $style->parse_grid_tracks("[start] 1fr [End]")[2]);
        $this->assertNull($style->parse_grid_tracks("[start]"));
        $this->assertNull($style->parse_grid_tracks("[1a] 1fr"));

        $style->set_prop("grid", "auto-flow dense 30pt / repeat(3, 1fr)");
        $this->assertSame(["row dense", "30pt", "repeat(3, 1fr)", "none"], [
            $style->grid_auto_flow, $style->grid_auto_rows, $style->grid_template_columns, $style->grid_template_rows
        ]);
        $style->set_prop("grid-template", "[top] 'a a' 40pt [mid] 'b c' / 1fr 2fr");
        $this->assertSame(["[top] 40pt [mid] auto", "1fr 2fr"], [$style->grid_template_rows, $style->grid_template_columns]);
        $this->assertNull($style->parse_grid_areas('"a b" "b a"'));
        $this->assertCount(4, $style->parse_grid_tracks("repeat(2, 10pt minmax(0, 1fr))")[0]);
    }
}
