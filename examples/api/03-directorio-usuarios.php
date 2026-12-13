<?php

// Directorio de personas desde GET /users, agrupado por departamento: grid de
// tarjetas con títulos de grupo a todo el ancho (grid-column: 1 / -1). Ocupa
// varias páginas y la rejilla se parte entre filas.
// Uso: php examples/api/03-directorio-usuarios.php
require __DIR__ . "/_api.php";

$data = api_get("users?limit=40&select=firstName,lastName,email,phone,image,company,address,age");

$departments = [];
foreach ($data["users"] as $user) {
    $departments[$user["company"]["department"]][] = $user;
}
ksort($departments);

$cards = "";
foreach ($departments as $department => $users) {
    $count = count($users);
    $cards .= "<section><h2>" . e($department) . " <small>$count persona" . ($count === 1 ? "" : "s") . "</small></h2><div class='grupo'>";
    foreach ($users as $u) {
        $cards .= "
        <div class='persona'>
            <img src='" . e($u["image"]) . "'>
            <div class='datos'>
                <b>" . e($u["firstName"] . " " . $u["lastName"]) . "</b>
                <span class='cargo'>" . e($u["company"]["title"]) . " · " . e($u["company"]["name"]) . "</span>
                <span>" . e($u["email"]) . "</span>
                <span>" . e($u["phone"]) . "</span>
            </div>
            <div class='ciudad'>" . e($u["address"]["city"]) . "<small>" . e($u["address"]["stateCode"]) . "</small></div>
        </div>";
    }
    $cards .= "</div></section>";
}

$total = count($data["users"]);
$html = <<<HTML
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
    @page { margin: 28pt; }
    body { margin: 0; font: 8.5pt Helvetica; color: #223; }
    h1 { margin: 0 0 2pt; font-size: 18pt; }
    .sub { color: #889; margin-bottom: 8pt; }
    /* Una rejilla por departamento; el título no queda solo al final de una página */
    h2 { margin: 10pt 0 6pt; font-size: 11pt; border-bottom: 1pt solid #2d3a4a; color: #2d3a4a; page-break-after: avoid; }
    .grupo { display: grid; grid-template-columns: 1fr 1fr; gap: 6pt 10pt; }
    h2 small { color: #889; font-weight: normal; font-size: 8pt; }
    .persona { display: flex; gap: 8pt; align-items: center; border: 1pt solid #dde; border-radius: 4pt; padding: 5pt; }
    .persona img { width: 36pt; height: 36pt; flex-shrink: 0; }
    .datos { display: flex; flex-direction: column; flex: 1; }
    .datos b { font-size: 10pt; }
    .datos span { color: #667; }
    .datos .cargo { color: #2d3a4a; }
    .ciudad { align-self: flex-start; text-align: right; font-weight: bold; color: #557; }
    .ciudad small { display: block; font-weight: normal; color: #99a; }
</style></head><body>
<h1>Directorio de personas</h1>
<div class="sub">$total personas de la API, agrupadas por departamento</div>
$cards
</body></html>
HTML;

render_pdf($html, __FILE__);
