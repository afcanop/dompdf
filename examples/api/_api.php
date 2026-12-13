<?php

/**
 * Utilidades compartidas por los ejemplos que leen datos de una API.
 *
 * Los datos vienen de DummyJSON (https://dummyjson.com), una API pública de
 * datos ficticios: productos, carritos y usuarios inventados.
 */

require __DIR__ . "/../../vendor/autoload.php";

use Dompdf\Dompdf;
use Dompdf\Options;

const API_URL = "https://dummyjson.com/";

/**
 * GET a la API y JSON decodificado. Lanza una excepción si falla, para no
 * generar un PDF con datos incompletos.
 */
function api_get(string $path): array
{
    $context = stream_context_create(["http" => [
        "timeout" => 15,
        "header" => "Accept: application/json\r\n",
        "ignore_errors" => true
    ]]);
    $body = @file_get_contents(API_URL . $path, false, $context);
    $status = isset($http_response_header[0]) ? (int) explode(" ", $http_response_header[0])[1] : 0;

    if ($body === false || $status !== 200) {
        throw new RuntimeException("La API respondió $status para $path");
    }

    $data = json_decode($body, true);
    if (!is_array($data)) {
        throw new RuntimeException("Respuesta JSON inválida para $path");
    }

    return $data;
}

/**
 * Escapa un valor de la API antes de ponerlo en el HTML: los datos externos
 * nunca se insertan sin escapar.
 */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function money(float $value): string
{
    return "US$ " . number_format($value, 2, ",", ".");
}

/**
 * Genera `<nombre del script>.pdf` al lado del script.
 */
function render_pdf(string $html, string $script, string $paper = "a4", string $orientation = "portrait"): void
{
    $options = new Options();
    // Las imágenes vienen de la API: se permite la red, pero solo a sus dominios
    $options->setIsRemoteEnabled(true);
    $options->setAllowedRemoteHosts(["dummyjson.com", "cdn.dummyjson.com"]);

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper($paper, $orientation);
    $dompdf->render();

    $pdf = preg_replace('/\.php$/', ".pdf", $script);
    file_put_contents($pdf, $dompdf->output());
    echo basename($pdf), ": ", $dompdf->getCanvas()->get_page_count(), " página(s)\n";
}
