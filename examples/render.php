<?php
// Genera un PDF por cada .html de las subcarpetas: php examples/render.php
require __DIR__ . "/../vendor/autoload.php";

foreach (glob(__DIR__ . "/*/*.html") as $file) {
    $dompdf = new Dompdf\Dompdf();
    $dompdf->loadHtmlFile($file);
    $dompdf->setPaper("a4");
    $dompdf->render();

    $pdf = substr($file, 0, -5) . ".pdf";
    file_put_contents($pdf, $dompdf->output());
    echo substr($pdf, strlen(__DIR__) + 1), ": ", $dompdf->getCanvas()->get_page_count(), " página(s)\n";
}
