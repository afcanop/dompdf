<?php
namespace Dompdf\Tests\LayoutTest;

use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\Tests\TestCase;

final class FlexTest extends TestCase
{
    /**
     * Render the markup and return the border box `[x, y, w, h]` of every
     * element with an id, plus the page it was rendered on.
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
            .f { display: flex; width: 300pt } .f > div { height: 20pt } $css</style></head>
            <body>$body</body></html>"
        );
        $dompdf->render();

        return $boxes;
    }

    private function assertBoxes(array $expected, array $actual): void
    {
        foreach ($expected as $id => $box) {
            $this->assertArrayHasKey($id, $actual);
            $this->assertEquals($box, array_slice($actual[$id], 0, 4), "Box of #$id");
        }
    }

    public function testGrowSharesFreeSpace(): void
    {
        $boxes = $this->layout('<div class="f"><div id="a" style="flex: 1"></div><div id="b" style="flex: 2"></div></div>');

        $this->assertBoxes(["a" => [0, 0, 100, 20], "b" => [100, 0, 200, 20]], $boxes);
    }

    public function testShrinkRespectsMinWidth(): void
    {
        $boxes = $this->layout(
            '<div class="f"><div id="a" style="width: 200pt"></div><div id="b" style="width: 200pt; min-width: 180pt"></div></div>'
        );

        $this->assertBoxes(["a" => [0, 0, 120, 20], "b" => [120, 0, 180, 20]], $boxes);
    }

    public function testWrapAndGap(): void
    {
        $item = 'style="width: 140pt"';
        $boxes = $this->layout(
            "<div class='f' style='flex-wrap: wrap; gap: 5pt 20pt'><div id='a' $item></div><div id='b' $item></div><div id='c' $item></div></div><div id='after'>x</div>"
        );

        $this->assertBoxes(["a" => [0, 0, 140, 20], "b" => [160, 0, 140, 20], "c" => [0, 25, 140, 20]], $boxes);
        $this->assertEquals(45, $boxes["after"][1]);
    }

    public function testJustifyContent(): void
    {
        $items = '<div id="a" style="width: 50pt"></div><div id="b" style="width: 50pt"></div>';

        foreach (["center" => [100, 150], "flex-end" => [200, 250], "space-between" => [0, 250],
            "space-around" => [50, 200], "space-evenly" => [67, 183]] as $justify => [$a, $b]) {
            $boxes = $this->layout("<div class='f' style='justify-content: $justify'>$items</div>");
            $this->assertEquals([$a, $b], [$boxes["a"][0], $boxes["b"][0]], $justify);
        }
    }

    public function testAlignItemsAndStretch(): void
    {
        $boxes = $this->layout(
            '<div class="f" style="height: 100pt"><div id="a" style="width: 10pt; height: auto"></div>
            <div id="b" style="width: 10pt; align-self: center"></div>
            <div id="c" style="width: 10pt; align-self: flex-end"></div></div>'
        );

        $this->assertBoxes(["a" => [0, 0, 10, 100], "b" => [10, 40, 10, 20], "c" => [20, 80, 10, 20]], $boxes);
    }

    public function testColumnAndOrder(): void
    {
        $boxes = $this->layout(
            '<div class="f" style="flex-direction: column; height: 100pt; row-gap: 10pt">
            <div id="a" style="flex-grow: 1; order: 1"></div><div id="b"></div></div>'
        );

        $this->assertBoxes(["b" => [0, 0, 300, 20], "a" => [0, 30, 300, 70]], $boxes);
    }

    public function testColumnAutoHeightAndCentering(): void
    {
        $boxes = $this->layout(
            '<div class="f" style="flex-direction: column; align-items: center"><div id="a" style="width: 40pt"></div>
            <div id="b" style="width: 60pt; height: auto; flex: 1"><div style="height: 20pt"></div></div></div><div id="after">x</div>'
        );

        $this->assertBoxes(["a" => [130, 0, 40, 20], "b" => [120, 20, 60, 20]], $boxes);
        $this->assertEquals(40, $boxes["after"][1]);
    }

    public function testInlineFlexShrinksToFit(): void
    {
        $boxes = $this->layout(
            '<div id="c" style="display: inline-flex"><span id="a" style="width: 30pt">a</span><span id="b" style="width: 40pt">b</span></div>'
        );

        $this->assertEquals(70, $boxes["c"][2]);
        $this->assertEquals(30, $boxes["b"][0]);
    }

    public function testTextAndTableChildrenBecomeItems(): void
    {
        $boxes = $this->layout(
            '<div class="f">Hello <span id="a">world</span> <table id="t"><tr><td>cell</td></tr></table><div id="b" style="width: 10pt"></div></div>'
        );

        $this->assertGreaterThan(0, $boxes["a"][0]);
        $this->assertGreaterThan($boxes["a"][0], $boxes["t"][0]);
        $this->assertGreaterThan($boxes["t"][0], $boxes["b"][0]);
        $this->assertEquals([0, 0], [$boxes["a"][1], $boxes["b"][1]]);
    }

    public function testNestedFlexAndMargins(): void
    {
        $boxes = $this->layout(
            '<div class="f"><div id="a" style="flex: 1; margin: 0 10pt; display: flex"><div id="b" style="flex: 1; height: 20pt"></div></div></div>'
        );

        $this->assertBoxes(["a" => [10, 0, 280, 20], "b" => [10, 0, 280, 20]], $boxes);
    }

    private function pages(array $boxes): array
    {
        return array_map(function (array $box) {
            return $box[4];
        }, $boxes);
    }

    public function testColumnBreaksBetweenItems(): void
    {
        $boxes = $this->layout(
            '<div style="height: 250pt"></div><div class="f" style="flex-direction: column"><div id="a"></div>
            <div id="b"></div><div id="c"></div></div><div id="after">x</div>'
        );

        $this->assertEquals(["a" => 1, "b" => 1, "c" => 2, "after" => 2], $this->pages($boxes));
        $this->assertBoxes(["a" => [0, 250, 300, 20], "b" => [0, 270, 300, 20], "c" => [0, 0, 300, 20]], $boxes);
        $this->assertEquals(20, $boxes["after"][1]);
    }

    public function testColumnTallerThanSeveralPagesLosesNothing(): void
    {
        $items = "";
        for ($i = 0; $i < 40; $i++) {
            $items .= "<div id='i$i' style='height: 20pt; flex-shrink: 0'></div>";
        }
        $boxes = $this->layout("<div class='f' style='flex-direction: column'>$items</div>");

        $this->assertCount(40, $boxes);
        foreach ($boxes as $box) {
            $this->assertLessThanOrEqual(300, $box[1] + $box[3]);
        }
        $this->assertEquals(3, $boxes["i39"][4]);
    }

    public function testRowBreaksBetweenLines(): void
    {
        $items = "";
        foreach (["a", "b", "c", "d", "e", "f"] as $id) {
            $items .= "<div id='$id' style='width: 150pt; height: 40pt'></div>";
        }
        $boxes = $this->layout("<div style='height: 200pt'></div><div class='f' style='flex-wrap: wrap'>$items</div>");

        $this->assertEquals(["a" => 1, "b" => 1, "c" => 1, "d" => 1, "e" => 2, "f" => 2], $this->pages($boxes));
        $this->assertBoxes(["e" => [0, 0, 150, 40], "f" => [150, 0, 150, 40]], $boxes);
    }

    public function testRowBreaksBeforeWholeLine(): void
    {
        // The first item of the second line fits, the second one does not
        $boxes = $this->layout(
            '<div style="height: 240pt"></div><div class="f" style="flex-wrap: wrap; align-items: flex-end">
            <div id="a" style="width: 300pt"></div><div id="b" style="width: 150pt; height: 20pt"></div>
            <div id="c" style="width: 150pt; height: 60pt"></div></div>'
        );

        $this->assertEquals(["a" => 1, "b" => 2, "c" => 2], $this->pages($boxes));
        $this->assertBoxes(["b" => [0, 40, 150, 20], "c" => [150, 0, 150, 60]], $boxes);
    }

    public function testOrderedLinesBreakInLayoutOrder(): void
    {
        $boxes = $this->layout(
            '<div style="height: 270pt"></div><div class="f" style="flex-wrap: wrap">
            <div id="a" style="width: 300pt; order: 1"></div><div id="b" style="width: 300pt"></div></div>'
        );

        $this->assertEquals(["b" => 1, "a" => 2], $this->pages($boxes));
    }

    public function testSingleRowAndFixedHeightMoveAsAWhole(): void
    {
        foreach (["", "flex-direction: column; height: 60pt"] as $style) {
            $boxes = $this->layout(
                "<div style='height: 270pt'></div><div class='f' style='$style'><div id='a' style='height: 20pt'></div>
                <div id='b' style='height: 40pt'></div></div>"
            );

            $this->assertEquals(["a" => 2, "b" => 2], $this->pages($boxes), $style);
        }
    }

    public function testForcedBreakInColumn(): void
    {
        $boxes = $this->layout(
            '<div class="f" style="flex-direction: column"><div id="a"></div><div id="b" style="page-break-before: always"></div></div>'
        );

        $this->assertEquals(["a" => 1, "b" => 2], $this->pages($boxes));
    }

    public function testReverseDirections(): void
    {
        $items = '<div id="a" style="width: 50pt"></div><div id="b" style="width: 50pt"></div>';
        $boxes = $this->layout("<div class='f' style='flex-direction: row-reverse'>$items</div>");
        $this->assertEquals([250, 200], [$boxes["a"][0], $boxes["b"][0]]);

        $boxes = $this->layout("<div class='f' style='flex-direction: row-reverse; justify-content: flex-end'>$items</div>");
        $this->assertEquals([50, 0], [$boxes["a"][0], $boxes["b"][0]]);

        $boxes = $this->layout("<div class='f' style='flex-direction: column-reverse; height: 100pt'>$items</div>");
        $this->assertEquals([80, 60], [$boxes["a"][1], $boxes["b"][1]]);
    }

    public function testWrapReverse(): void
    {
        $item = 'style="width: 140pt"';
        $boxes = $this->layout(
            "<div class='f' style='flex-wrap: wrap-reverse'><div id='a' $item></div><div id='b' $item></div><div id='c' $item></div></div><div id='after'>x</div>"
        );

        $this->assertBoxes(["a" => [0, 20, 140, 20], "b" => [140, 20, 140, 20], "c" => [0, 0, 140, 20]], $boxes);
        $this->assertEquals(40, $boxes["after"][1]);
    }

    public function testAlignContent(): void
    {
        $items = "";
        foreach (["a", "b", "c"] as $id) {
            $items .= "<div id='$id' style='width: 140pt'></div>";
        }

        foreach (["flex-start" => [0, 20], "center" => [30, 50], "flex-end" => [60, 80],
            "space-between" => [0, 80], "space-around" => [15, 65]] as $align => [$a, $c]) {
            $boxes = $this->layout("<div class='f' style='flex-wrap: wrap; height: 100pt; align-content: $align'>$items</div>");
            $this->assertEquals([$a, $c], [$boxes["a"][1], $boxes["c"][1]], $align);
        }

        // `normal` stretches the lines, and the items of automatic height
        $boxes = $this->layout(
            "<div class='f' style='flex-wrap: wrap; height: 100pt'><div id='a' style='width: 140pt; height: auto'></div>
            <div id='b' style='width: 140pt; align-self: flex-end'></div><div id='c' style='width: 140pt'></div></div>"
        );
        $this->assertBoxes(["a" => [0, 0, 140, 50], "b" => [140, 30, 140, 20], "c" => [0, 50, 140, 20]], $boxes);
    }

    public function testBaselineAlignment(): void
    {
        $boxes = $this->layout(
            '<div class="f" style="align-items: baseline"><div id="a" style="height: auto; padding-top: 10pt">x</div>
            <div id="b" style="height: auto">y</div><div id="c" style="height: auto; font-size: 20pt">z</div></div>'
        );

        $this->assertEquals(10, $boxes["b"][1] - $boxes["a"][1]);
        $this->assertGreaterThan($boxes["c"][1], $boxes["b"][1]);
    }

    public function testAutoMargins(): void
    {
        $boxes = $this->layout(
            '<div class="f"><div id="a" style="width: 50pt"></div><div id="b" style="width: 50pt; margin-left: auto"></div></div>'
        );
        $this->assertEquals([0, 250], [$boxes["a"][0], $boxes["b"][0]]);

        // Auto margins take the space before `justify-content` and `align-self`
        $boxes = $this->layout(
            '<div class="f" style="height: 100pt; justify-content: flex-end; align-items: flex-end">
            <div id="a" style="width: 50pt; margin: auto"></div></div>'
        );
        $this->assertBoxes(["a" => [125, 40, 50, 20]], $boxes);

        $boxes = $this->layout(
            '<div class="f" style="flex-direction: column"><div id="a" style="width: 50pt; margin-left: auto"></div></div>'
        );
        $this->assertEquals(250, $boxes["a"][0]);
    }

    public function testColumnReverseBreaksAcrossPages(): void
    {
        $boxes = $this->layout(
            '<div style="height: 250pt"></div><div class="f" style="flex-direction: column-reverse">
            <div id="a"></div><div id="b"></div><div id="c"></div></div><div id="after">x</div>'
        );

        $this->assertEquals(["c" => 1, "b" => 1, "a" => 2, "after" => 2], $this->pages(array_intersect_key($boxes, array_flip(["a", "b", "c", "after"]))));
        $this->assertBoxes(["c" => [0, 250, 300, 20], "b" => [0, 270, 300, 20], "a" => [0, 0, 300, 20]], $boxes);
        $this->assertEquals(20, $boxes["after"][1]);
    }

    public function testWrapReverseBreaksBetweenLines(): void
    {
        $items = "";
        foreach (["a", "b", "c", "d", "e", "f"] as $id) {
            $items .= "<div id='$id' style='width: 150pt; height: 40pt'></div>";
        }
        $boxes = $this->layout("<div style='height: 200pt'></div><div class='f' style='flex-wrap: wrap-reverse'>$items</div>");

        $this->assertEquals(["a" => 2, "b" => 2, "c" => 1, "d" => 1, "e" => 1, "f" => 1], $this->pages($boxes));
        $this->assertBoxes(["e" => [0, 200, 150, 40], "c" => [0, 240, 150, 40], "a" => [0, 0, 150, 40], "b" => [150, 0, 150, 40]], $boxes);
    }

    public function testWrapReverseAlignsToLineEnd(): void
    {
        $boxes = $this->layout(
            "<div class='f' style='flex-wrap: wrap-reverse; align-items: flex-start'><div id='a' style='width: 150pt; height: 40pt'></div>
            <div id='b' style='width: 150pt'></div><div id='c' style='width: 300pt'></div></div>"
        );

        // Lines go from the bottom, and flex-start is the bottom of a line
        $this->assertBoxes(["c" => [0, 0, 300, 20], "a" => [0, 20, 150, 40], "b" => [150, 40, 150, 20]], $boxes);
    }

    public function testStretchedHeightReachesNestedItems(): void
    {
        $card = function (string $id, string $footer) {
            return "<div id='$id' style='display: flex; flex-direction: column; height: auto; width: 100pt'>
                <div id='{$id}-body' style='height: auto; flex: 1'><div style='height: 10pt'></div></div>
                <div id='{$id}-foot' style='$footer'></div></div>";
        };
        $boxes = $this->layout(
            "<div class='f'>" . $card("a", "height: 20pt") . $card("b", "margin-top: auto; height: 10pt")
            . "<div id='tall' style='height: 100pt; width: 50pt'></div></div>"
        );

        $this->assertBoxes([
            "a" => [0, 0, 100, 100], "a-body" => [0, 0, 100, 80], "a-foot" => [0, 80, 100, 20],
            // The growing body leaves no free space to the auto margin
            "b-body" => [100, 0, 100, 90], "b-foot" => [100, 90, 100, 10]
        ], $boxes);
    }

    public function testPercentHeightInStretchedItem(): void
    {
        $item = "<div id='%s' style='width: 100pt; height: auto'><div id='%s' style='height: 50%%'></div></div>"
            . "<div style='width: 100pt; height: 100pt'></div>";
        $boxes = $this->layout(
            "<div class='f'>" . sprintf($item, "a", "a-in") . "</div>
            <div class='f' style='align-items: flex-start'>" . sprintf($item, "b", "b-in") . "</div>"
        );

        $this->assertBoxes([
            "a" => [0, 0, 100, 100], "a-in" => [0, 0, 100, 50],
            // Not stretched, so the percentage is `auto`
            "b" => [0, 100, 100, 0], "b-in" => [0, 100, 100, 0]
        ], $boxes);
    }

    public function testSecondLayoutKeepsCounters(): void
    {
        $texts = [];
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([[
            "event" => "begin_frame",
            "f" => function (Frame $frame) use (&$texts) {
                $parent = $frame->get_parent();
                if ($parent && $parent->get_node()->nodeName === "dompdf_generated") {
                    $texts[] = $frame->get_text();
                }
            }
        ]]);
        // The first item is laid out again for its percentage height, after
        // the second item has already counted
        $item = "<div style='flex: 1'><div style='height: 100%'><h3>a</h3></div></div>";
        $dompdf->loadHtml(
            "<html><head><style>body { counter-reset: n } h3::before { counter-increment: n; content: counter(n) }</style></head>
            <body><div style='display: flex'>$item<div style='flex: 1; height: 100pt'><h3>b</h3></div></div>
            <div style='display: grid; grid-template-columns: 1fr 1fr'>$item<div style='height: 100pt'><h3>b</h3></div></div>
            <h3>c</h3></body></html>"
        );
        $dompdf->render();

        $this->assertSame(["1", "2", "3", "4", "5"], $texts);
    }

        public function testWrappedColumnStretchesItemWidths(): void
    {
        $items = "<div id='%s1' style='width: 40pt'></div><div id='%s2'></div>"
            . "<div id='%s3' style='width: 120pt'></div><div id='%s4' style='align-self: flex-start'>x</div>";
        $column = "flex-direction: column; flex-wrap: wrap; height: 60pt";
        $boxes = $this->layout(
            "<div class='f' style='$column; align-content: flex-start'>" . sprintf($items, "a", "a", "a", "a") . "</div>
            <div class='f' style='$column'>" . sprintf($items, "b", "b", "b", "b") . "</div>",
            ".f > div { height: 30pt }"
        );

        $this->assertBoxes([
            // Lines as wide as their widest item
            "a2" => [0, 30, 40, 30], "a3" => [40, 0, 120, 30], "a4" => [40, 30, 5, 30],
            // The free space goes to the lines, and so to their stretched items
            "b1" => [0, 60, 40, 30], "b2" => [0, 90, 110, 30], "b3" => [110, 60, 120, 30], "b4" => [110, 90, 5, 30]
        ], $boxes);
    }

    public function testStretchedRowReachesNestedRow(): void
    {
        $boxes = $this->layout(
            "<div class='f' style='height: 80pt'><div id='a' style='display: flex; height: auto; width: 100pt'>
            <div id='b' style='width: 50pt; height: auto'></div><div id='c' style='width: 50pt; height: 20pt; align-self: flex-end'></div></div></div>"
        );

        $this->assertBoxes(["a" => [0, 0, 100, 80], "b" => [0, 0, 50, 80], "c" => [50, 60, 50, 20]], $boxes);
    }

    public function testBaselinesOfDrawnTextMatch(): void
    {
        $baselines = [];
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([[
            "event" => "begin_frame",
            "f" => function (Frame $frame, $canvas) use (&$baselines) {
                if ($frame->is_text_node() && trim($frame->get_node()->nodeValue) !== "") {
                    $style = $frame->get_style();
                    // Where the canvas draws the baseline of the text
                    $baselines[] = $frame->get_position("y") + $canvas->get_font_baseline($style->font_family, $style->font_size);
                }
            }
        ]]);
        $dompdf->loadHtml(
            '<html><body style="margin: 0"><div style="display: flex; align-items: baseline">
            <div style="font-size: 30pt">A</div><div style="font: 9pt Courier; padding-top: 12pt">b</div>
            <div style="font-size: 16pt; line-height: 3">c</div><div style="font: 12pt DejaVu Sans; border-top: 7pt solid">d</div>
            </div></body></html>'
        );
        $dompdf->render();

        $this->assertCount(4, $baselines);
        foreach ($baselines as $baseline) {
            $this->assertEqualsWithDelta($baselines[0], $baseline, 0.001);
        }
    }

    public function testShorthands(): void
    {
        $dompdf = new Dompdf();
        $style = $dompdf->getCss()->create_style();

        foreach (["1" => [1.0, 1.0, 0.0], "none" => [0.0, 0.0, "auto"], "auto" => [1.0, 1.0, "auto"],
            "2 3 40%" => [2.0, 3.0, "40%"], "30pt" => [1.0, 1.0, 30.0]] as $value => $expected) {
            $style->set_prop("flex", (string) $value);
            $this->assertSame($expected, [$style->flex_grow, $style->flex_shrink, $style->flex_basis], "flex: $value");
        }

        $style->set_prop("flex-flow", "wrap column");
        $style->set_prop("gap", "4pt");
        $this->assertSame(["column", "wrap", 4.0, 4.0], [
            $style->flex_direction, $style->flex_wrap, $style->row_gap, $style->column_gap
        ]);
    }
}
