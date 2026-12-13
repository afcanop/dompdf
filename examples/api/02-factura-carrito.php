<?php

// Factura armada con GET /carts/{id} y GET /users/{userId}: encabezado y
// totales con flex, datos del cliente y tabla de líneas con grid.
// Uso: php examples/api/02-factura-carrito.php [id del carrito]
require __DIR__ . "/_api.php";

$cart_id = (int) ($argv[1] ?? 1);
$cart = api_get("carts/$cart_id");
$user = api_get("users/" . (int) $cart["userId"]);
$address = $user["address"];

$rows = "";
foreach ($cart["products"] as $i => $p) {
    $rows .= "
    <div class='linea'>
        <div class='num'>" . ($i + 1) . "</div>
        <div class='producto'><img src='" . e($p["thumbnail"]) . "'><span>" . e($p["title"]) . "</span></div>
        <div class='num'>" . (int) $p["quantity"] . "</div>
        <div class='num'>" . money($p["price"]) . "</div>
        <div class='num'>-" . number_format($p["discountPercentage"], 1) . "%</div>
        <div class='num'><b>" . money($p["discountedTotal"]) . "</b></div>
    </div>";
}
$discount = $cart["total"] - $cart["discountedTotal"];
$date = date("d/m/Y");
$id = (int) $cart["id"];
$units = (int) $cart["totalQuantity"];
// Permite llamar funciones dentro del heredoc: {$h(e(...))}
$h = function (string $value): string {
    return $value;
};

$html = <<<HTML
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
    @page { margin: 30pt; }
    body { margin: 0; font: 9pt Helvetica; color: #223; }
    .encabezado { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 18pt; }
    .marca { font-size: 20pt; font-weight: bold; color: #2d3a4a; }
    .marca small { display: block; font-size: 8pt; font-weight: normal; color: #889; }
    .doc { text-align: right; }
    .doc b { display: block; font-size: 14pt; }
    /* Datos del cliente en dos columnas con etiquetas alineadas */
    .partes { display: grid; grid-template-columns: 1fr 1fr; gap: 12pt; margin-bottom: 16pt; }
    .caja { border: 1pt solid #dde; border-radius: 4pt; padding: 8pt; display: grid; grid-template-columns: auto 1fr; gap: 2pt 8pt; }
    .caja h3 { grid-column: 1 / -1; margin: 0 0 4pt; font-size: 9pt; text-transform: uppercase; color: #889; }
    .caja span:nth-child(even) { color: #889; }
    /* Tabla de líneas: cada fila comparte las columnas del padre con subgrid */
    .lineas { display: grid; grid-template-columns: auto 1fr auto auto auto auto; }
    .linea { grid-column: 1 / -1; display: grid; grid-template-columns: subgrid; align-items: center; border-bottom: 1pt solid #eef; padding: 4pt 0; }
    .linea > div { padding: 0 6pt; }
    .titulos { background: #2d3a4a; color: #fff; font-weight: bold; border: none; }
    .num { text-align: right; }
    .producto { display: flex; align-items: center; gap: 6pt; }
    .producto img { width: 26pt; height: 26pt; }
    /* Totales empujados a la derecha con margin-left: auto */
    .totales { display: flex; margin-top: 10pt; }
    .totales .resumen { margin-left: auto; width: 200pt; }
    .resumen div { display: flex; justify-content: space-between; padding: 3pt 0; }
    .resumen .total { border-top: 2pt solid #2d3a4a; font-size: 13pt; font-weight: bold; }
    .nota { margin-top: 24pt; color: #889; font-size: 7.5pt; text-align: center; }
</style></head><body>
<div class="encabezado">
    <div class="marca">Tienda Ejemplo<small>Datos ficticios de dummyjson.com</small></div>
    <div class="doc">Factura<b>N.º C-$id</b>{$date}</div>
</div>
<div class="partes">
    <div class="caja"><h3>Cliente</h3>
        <span>Nombre</span><span>{$h(e($user["firstName"] . " " . $user["lastName"]))}</span>
        <span>Correo</span><span>{$h(e($user["email"]))}</span>
        <span>Teléfono</span><span>{$h(e($user["phone"]))}</span></div>
    <div class="caja"><h3>Envío</h3>
        <span>Dirección</span><span>{$h(e($address["address"]))}</span>
        <span>Ciudad</span><span>{$h(e($address["city"] . ", " . $address["stateCode"]))}</span>
        <span>País</span><span>{$h(e($address["country"]))}</span></div>
</div>
<div class="lineas">
    <div class="linea titulos"><div>#</div><div>Producto</div><div class="num">Cant.</div><div class="num">Precio</div><div class="num">Dto.</div><div class="num">Total</div></div>
    $rows
</div>
<div class="totales"><div class="resumen">
    <div><span>Subtotal ($units unidades)</span><span>{$h(money($cart["total"]))}</span></div>
    <div><span>Descuentos</span><span>-{$h(money($discount))}</span></div>
    <div class="total"><span>Total</span><span>{$h(money($cart["discountedTotal"]))}</span></div>
</div></div>
<div class="nota">Documento de ejemplo generado con dompdf. No tiene validez fiscal.</div>
</body></html>
HTML;

render_pdf($html, __FILE__);
