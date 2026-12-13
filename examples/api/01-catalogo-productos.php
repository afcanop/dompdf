<?php

// Catálogo de productos desde GET /products: grid con auto-fill y tarjetas
// cuyas filas (imagen, título, descripción, precio) se alinean con subgrid.
// Uso: php examples/api/01-catalogo-productos.php
require __DIR__ . "/_api.php";

$data = api_get("products?limit=12&select=title,description,price,discountPercentage,rating,stock,brand,category,thumbnail");

$total = (int) $data["total"];
$shown = count($data["products"]);
$cards = "";
foreach ($data["products"] as $p) {
    $final = $p["price"] * (1 - $p["discountPercentage"] / 100);
    $units = (int) $p["stock"];
    $stock = $units < 10 ? "<span class='alerta'>Quedan $units</span>" : "<span>Stock $units</span>";
    $cards .= "
    <div class='producto'>
        <img src='" . e($p["thumbnail"]) . "'>
        <div class='titulo'><b>" . e($p["title"]) . "</b><small>" . e($p["brand"] ?? $p["category"]) . "</small></div>
        <p>" . e($p["description"]) . "</p>
        <div class='precio'>
            <div><s>" . money($p["price"]) . "</s><b>" . money($final) . "</b></div>
            <span class='rating'>★ " . number_format($p["rating"], 1) . "</span>
        </div>
        <div class='pie'>$stock<span>-" . round($p["discountPercentage"]) . "%</span></div>
    </div>";
}

$html = <<<HTML
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
    @page { margin: 24pt; }
    body { margin: 0; font: 8.5pt Helvetica; color: #223; }
    header { display: flex; justify-content: space-between; align-items: baseline; border-bottom: 2pt solid #2d3a4a; margin-bottom: 10pt; }
    header h1 { margin: 0; font-size: 18pt; }
    header span { color: #889; }
    .catalogo { display: grid; grid-template-columns: repeat(auto-fill, minmax(150pt, 1fr)); gap: 0 10pt; }
    /* Cada tarjeta ocupa 5 filas del padre y las comparte: todo queda alineado */
    .producto { grid-row: span 5; display: grid; grid-template-rows: subgrid; border: 1pt solid #dde; border-radius: 4pt; padding: 6pt; margin-bottom: 10pt; }
    .producto img { width: 100%; height: 100pt; background: #f4f6ff; }
    .titulo { display: flex; flex-direction: column; padding-top: 4pt; }
    .titulo b { font-size: 10pt; }
    .titulo small { color: #889; text-transform: uppercase; font-size: 7pt; }
    .producto p { margin: 4pt 0; color: #556; }
    .precio { display: flex; justify-content: space-between; align-items: flex-end; }
    .precio s { display: block; color: #99a; font-size: 7.5pt; }
    .precio b { font-size: 12pt; color: #2a5; }
    .rating { font-family: "DejaVu Sans"; color: #c80; }
    .pie { display: flex; justify-content: space-between; border-top: 1pt solid #eef; margin-top: 4pt; padding-top: 3pt; color: #667; }
    .pie span:last-child { background: #e44; color: #fff; padding: 0 4pt; border-radius: 6pt; }
    .alerta { color: #c33; font-weight: bold; }
</style></head><body>
<header><h1>Catálogo de productos</h1><span>$total productos en la API · mostrando $shown</span></header>
<div class="catalogo">$cards</div>
</body></html>
HTML;

render_pdf($html, __FILE__);
