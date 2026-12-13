<?php

// Reporte de inventario con todos los productos de GET /products?limit=0:
// los datos se agregan por categoría en PHP y se muestran con indicadores en
// grid y barras horizontales hechas con flex (sin imágenes ni librerías).
// Uso: php examples/api/04-reporte-inventario.php
require __DIR__ . "/_api.php";

$data = api_get("products?limit=0&select=category,price,stock,rating");
$products = $data["products"];

$categories = [];
foreach ($products as $p) {
    $c = &$categories[$p["category"]];
    $c["count"] = ($c["count"] ?? 0) + 1;
    $c["stock"] = ($c["stock"] ?? 0) + $p["stock"];
    $c["value"] = ($c["value"] ?? 0) + $p["price"] * $p["stock"];
    $c["rating"] = ($c["rating"] ?? 0) + $p["rating"];
}
unset($c);
uasort($categories, function (array $a, array $b) {
    return $b["value"] <=> $a["value"];
});

$total_value = array_sum(array_column($categories, "value"));
$total_stock = array_sum(array_column($categories, "stock"));
$max_value = max(array_column($categories, "value"));
$low_stock = count(array_filter($products, function (array $p) {
    return $p["stock"] < 10;
}));

$bars = "";
foreach ($categories as $name => $c) {
    $width = round($c["value"] / $max_value * 100, 1);
    $bars .= "
    <div class='fila'>
        <div class='nombre'>" . e(ucwords(str_replace("-", " ", $name))) . "<small>{$c["count"]} productos</small></div>
        <div class='pista'><div class='barra' style='width: $width%'></div></div>
        <div class='valor'>" . money($c["value"]) . "</div>
        <div class='valor'>" . number_format($c["rating"] / $c["count"], 1) . "</div>
    </div>";
}

$kpis = [
    ["Productos", number_format(count($products), 0, ",", ".")],
    ["Categorías", count($categories)],
    ["Unidades en stock", number_format($total_stock, 0, ",", ".")],
    ["Valor del inventario", "US$ " . number_format($total_value, 0, ",", ".")],
    ["Con stock bajo (< 10)", $low_stock]
];
$kpi_html = "";
foreach ($kpis as [$label, $value]) {
    $kpi_html .= "<div class='kpi'><span>" . e($label) . "</span><b>" . e($value) . "</b></div>";
}
$date = date("d/m/Y H:i");

$html = <<<HTML
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
    @page { margin: 28pt; }
    body { margin: 0; font: 8.5pt Helvetica; color: #223; }
    header { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2pt solid #2d3a4a; padding-bottom: 4pt; margin-bottom: 10pt; }
    header h1 { margin: 0; font-size: 18pt; }
    header span { color: #889; }
    /* Indicadores: tantas columnas como quepan */
    .kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(90pt, 1fr)); gap: 8pt; margin-bottom: 14pt; }
    .kpi { background: #f4f6ff; border-left: 3pt solid #2d3a4a; padding: 6pt; display: flex; flex-direction: column; }
    .kpi span { color: #667; }
    .kpi b { font-size: 13pt; margin-top: auto; padding-top: 4pt; }
    /* Barras: grid con líneas con nombre; cada fila es una subgrid */
    .grafico { display: grid; grid-template-columns: [nombre] 120pt [barra] 1fr [valor] auto [rating] auto [fin]; gap: 3pt 8pt; }
    .fila { grid-column: nombre / fin; display: grid; grid-template-columns: subgrid; align-items: center; }
    .titulos { font-weight: bold; color: #889; border-bottom: 1pt solid #dde; padding-bottom: 2pt; }
    .nombre small { display: block; color: #99a; }
    .pista { background: #eef0f8; height: 10pt; }
    .barra { background: #4a6fd1; height: 10pt; }
    .valor { text-align: right; }
</style></head><body>
<header><h1>Inventario por categoría</h1><span>Fuente: dummyjson.com · $date</span></header>
<div class="kpis">$kpi_html</div>
<div class="grafico">
    <div class="fila titulos"><div>Categoría</div><div>Valor del inventario (precio × stock)</div><div class="valor">Valor</div><div class="valor">Rating</div></div>
    $bars
</div>
</body></html>
HTML;

render_pdf($html, __FILE__);
