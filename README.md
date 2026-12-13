Dompdf
======

[![Latest Version](https://img.shields.io/packagist/v/afcanop/dompdf.svg)](https://packagist.org/packages/afcanop/dompdf)
[![Total Downloads](https://img.shields.io/packagist/dt/afcanop/dompdf.svg)](https://packagist.org/packages/afcanop/dompdf)
[![License](https://img.shields.io/packagist/l/afcanop/dompdf.svg)](https://packagist.org/packages/afcanop/dompdf)

> **Fork de [dompdf/dompdf](https://github.com/dompdf/dompdf)** con soporte de
> flexbox y CSS Grid. Los problemas de este fork se reportan en
> [afcanop/dompdf/issues](https://github.com/afcanop/dompdf/issues); los cambios
> están en el [CHANGELOG](CHANGELOG.md).

**Dompdf is an HTML to PDF converter**

At its heart, dompdf is (mostly) a [CSS 2.1](http://www.w3.org/TR/CSS2/) compliant
HTML layout and rendering engine written in PHP. It is a style-driven renderer:
it will download and read external stylesheets, inline style tags, and the style
attributes of individual HTML elements. It also supports most presentational
HTML attributes.

*This document applies to the latest stable code which may not reflect the current
release. For released code please
[navigate to the appropriate tag](https://github.com/dompdf/dompdf/releases).*

## Este fork: Flexbox y CSS Grid

Este repositorio es un fork de [dompdf/dompdf](https://github.com/dompdf/dompdf)
que agrega soporte para `display: flex | inline-flex | grid | inline-grid`.
El resto de dompdf no cambia. Ojo: el dompdf original trata `display: flex` y
`display: grid` como `block`, así que un HTML que ya los usaba ahora se ve
como en el navegador, no como antes.

**Flexbox** (`src/FrameReflower/Flex.php`): `flex-direction` (`row`, `column`,
`row-reverse`, `column-reverse`), `flex-wrap` (incluye `wrap-reverse`),
`flex-flow`, `flex`, `flex-grow`, `flex-shrink`, `flex-basis`, `order`,
`justify-content` (incluye `space-between`, `space-around`, `space-evenly`),
`align-items`/`align-self` (incluye `baseline`), `align-content`, márgenes
`auto` en los items (p. ej. `margin-left: auto` para empujar a la derecha),
`gap`, `row-gap`, `column-gap`, `min-/max-width` en los items. Un item
estirado o con `flex-grow` pasa su nueva altura a su contenido: a un flex o
grid anidado (por ejemplo, tarjetas del mismo alto con el botón abajo) y a las
alturas en porcentaje (`height: 100%`). En una columna con `flex-wrap`, los
items toman el ancho de su línea. Los contenedores se parten entre páginas,
incluso con `column-reverse` y `wrap-reverse`.

**CSS Grid** (`src/FrameReflower/Grid.php`): `grid-template-columns`,
`grid-template-rows`, `grid-template-areas`, `grid-auto-rows`,
`grid-auto-columns`, `grid-column`, `grid-row`, `grid-area`, `span`, líneas
negativas, `repeat()` (con `auto-fill` y `auto-fit`), `minmax()`, `fr`, `auto`,
líneas con nombre (`[main-start] 1fr [main-end]`, `grid-column: main`, y los
nombres implícitos `area-start`/`area-end`), `grid-auto-flow` (`row`, `column`,
`dense`), la n-ésima línea con nombre (`grid-column: col 2 / col -1`),
`span` hasta una línea con nombre (`grid-column: dia 1 / span dia`),
`subgrid` en filas y columnas (hereda las líneas con nombre del padre, puede
poner las suyas con `subgrid [a] [b]` y su contenido dimensiona las pistas del
padre), los atajos `grid` y `grid-template`, alturas en porcentaje dentro de
los items,
`justify-content`, `align-content`, `justify-items`/`justify-self`,
`align-items`/`align-self`, `gap`/`grid-gap`. Las rejillas se parten entre filas
al cambiar de página.

### Limitaciones del fork

* **Línea base:** `baseline` alinea la primera línea de texto de cada item
  justo donde dompdf la dibuja; `last baseline` se alinea como `baseline`.
  dompdf ubica el texto por el alto completo de la fuente, así que las líneas
  base (en general, no solo en flex) pueden quedar a 1-2pt de las de un
  navegador.
* **Alturas en porcentaje:** dentro de un item flex o grid son `auto` hasta
  conocer la altura del item; ese item se maqueta entonces una segunda vez.
  Fuera de flex y grid, dompdf sigue resolviendo un porcentaje dentro de un
  bloque de altura `auto` contra el espacio que queda en la página.
* **`align-content: normal`** estira las líneas de un contenedor flex con
  `wrap` y altura dada, como dicen el estándar y los navegadores. Use
  `align-content: flex-start` para dejarlas arriba.
* **Páginas en flex:** se parte entre líneas (`row`, también con
  `wrap-reverse`) o como un bloque (`column`, también `column-reverse`). No se
  parten una fila más alta que una página, los contenedores con altura dada (o
  `column` con `min-height`) ni `inline-flex`.
* **Grid sin soporte:** `repeat()` en los nombres de línea de una `subgrid`,
  pistas implícitas antes de la rejilla explícita (esas líneas pasan a ser la
  línea 1), `fit-content()` y `masonry`.
* **Páginas en grid:** se parte entre filas. No se parten una fila (o filas
  unidas por un item que las abarca, como una `subgrid` de filas) más alta que
  una página, las rejillas con altura dada o con filas `fr`, ni `inline-grid`.
  Como las filas de una tabla, los items de una fila nunca se parten.
* **Subíndices y superíndices** (`<sub>`, `<sup>`, `vertical-align: sub |
  super`), limitación del dompdf original: el texto de otra etiqueta en línea
  dentro de ellos (`<sub><i>n</i></sub>`) queda en la línea base salvo que esa
  etiqueta tenga `vertical-align: inherit`, y una línea puede cortarse justo
  antes de un `<sup>` incluso con `white-space: nowrap`. Las fuentes base
  (Helvetica, Times) no tienen signos como `−`, `Σ` o `→`: use DejaVu.

Las limitaciones generales de dompdf están en
[Limitations](#limitations-known-issues).

### Instalar el fork con Composer

```bash
composer require afcanop/dompdf
```

El paquete reemplaza a `dompdf/dompdf` y conserva el namespace `Dompdf\`, así
que el código existente y librerías como `barryvdh/laravel-dompdf` lo usan sin
cambios. Si ya tiene `dompdf/dompdf` instalado, quítelo antes con
`composer remove dompdf/dompdf`.

### Ejemplos

La carpeta [`examples/`](examples) trae HTML listos para convertir:

| Archivo | Qué muestra |
|---|---|
| `flex/01-propiedades.html` | Cada propiedad de flexbox por separado |
| `flex/02-factura.html` | Factura con encabezado y totales en flex |
| `flex/03-paginas.html` | Contenedores flex que ocupan varias páginas |
| `flex/04-tarjetas.html` | Catálogo de tarjetas con `flex-wrap` y `flex-basis` |
| `flex/05-hoja-de-vida.html` | Hoja de vida a dos columnas, fuente DejaVu para símbolos |
| `flex/06-reverse-baseline-margenes.html` | `*-reverse`, `wrap-reverse`, `baseline` y márgenes `auto` |
| `flex/07-align-content.html` | Todos los valores de `align-content` |
| `flex/08-tarjetas-mismo-alto.html` | Tarjetas del mismo alto con el botón o el pie abajo |
| `flex/09-reverse-paginas.html` | `column-reverse` y `wrap-reverse` partidos entre páginas |
| `flex/10-porcentajes-y-columnas.html` | `height` en porcentaje dentro de items estirados y columnas con `wrap` |
| `grid/01-grid-con-flex.html` | Grid y flex anidados |
| `grid/02-reporte.html` | Reporte con `grid-template-areas` |
| `grid/03-paginas.html` | Rejilla larga partida entre páginas |
| `grid/04-calendario.html` | Calendario mensual: 7 columnas, `grid-column-start`, `span` |
| `grid/05-etiquetas.html` | Hoja de etiquetas de envío en rejilla de 2 columnas |
| `grid/06-lineas-con-nombre.html` | Líneas con nombre y el atajo `grid-template` |
| `grid/07-auto-flow-dense.html` | `grid-auto-flow: dense` y llenado por columnas con `grid` |
| `grid/08-subgrid.html` | Tarjetas con columnas alineadas usando `subgrid` |
| `grid/09-subgrid-filas.html` | Filas alineadas entre tarjetas con `subgrid`, líneas heredadas y `dato 3` |
| `grid/10-span-nombre-subgrid-propia.html` | Horario con `span dia` y tabla con `subgrid [num] [desc] ...` |
| `texto/01-quimica.html` | Subíndices en fórmulas (H<sub>2</sub>O), reacciones y cargas de iones (SO<sub>4</sub><sup>2−</sup>) |
| `texto/02-matematicas.html` | Índices y exponentes: sumatorias, logaritmos, sucesiones y una matriz |
| `texto/03-notas-y-unidades.html` | Notas al pie, unidades (m<sup>2</sup>), ordinales, ® y ™; `<sup>` frente a `position: relative` |
| `texto/04-ficha-tecnica.html` | Ficha técnica con subíndices en magnitudes y `vertical-align: sub` / `super` |

```bash
composer install
php examples/render.php   # crea un .pdf al lado de cada .html
```

### Ejemplos con datos de una API

En `examples/api/` hay scripts PHP que piden datos a [DummyJSON](https://dummyjson.com)
(una API pública con datos ficticios), arman el HTML y generan el PDF al lado
del script. Necesitan internet; las imágenes se permiten solo desde
`dummyjson.com` y `cdn.dummyjson.com` (`setAllowedRemoteHosts`).

```bash
php examples/api/01-catalogo-productos.php
php examples/api/02-factura-carrito.php 5   # número de carrito, opcional
```

| Script | Datos | Qué muestra |
|---|---|---|
| `api/01-catalogo-productos.php` | `GET /products` | Catálogo en rejilla `auto-fill` con tarjetas alineadas por `subgrid` e imágenes remotas |
| `api/02-factura-carrito.php` | `GET /carts/{id}`, `GET /users/{id}` | Factura con datos del cliente, líneas en `subgrid` y totales con `margin-left: auto` |
| `api/03-directorio-usuarios.php` | `GET /users` | Directorio agrupado por departamento en varias páginas |
| `api/04-reporte-inventario.php` | `GET /products?limit=0` | Indicadores y gráfico de barras por categoría, solo con CSS |

Pruebas: `vendor/bin/phpunit tests/LayoutTest/FlexTest.php tests/LayoutTest/GridTest.php`

## Features

* Handles most CSS 2.1 and a few CSS3 properties, including @import, @media &
   @page rules
* Supports most presentational HTML 4.0 attributes
* Supports external stylesheets, either local or through http/ftp (via
   fopen-wrappers)
* Supports complex tables, including row & column spans, separate & collapsed
   border models, individual cell styling
* CSS Flexbox and CSS Grid layout, including `subgrid` (added by this fork)
* Image support (gif, png (8, 24 and 32 bit with alpha channel), bmp, jpeg, webp & svg)
* No dependencies on external PDF libraries, thanks to the R&OS PDF class
* Inline PHP support
* Basic SVG support (see "Limitations" below)

## Requirements

* PHP version 7.1 or higher (this fork is tested on PHP 7.1 and 8.3)
* DOM extension
* MBString extension
* php-font-lib
* php-svg-lib
* GD (for image processing)
  * Additionally, the IMagick or GMagick extension improves image processing performance for certain image types

Note that some required dependencies may have further dependencies.

Visit the wiki for more information:
<https://github.com/dompdf/dompdf/wiki/Requirements>

## About Fonts & Character Encoding

PDF documents internally support the following fonts: Helvetica, Times-Roman,
Courier, Zapf-Dingbats, & Symbol. These fonts only support Windows ANSI
encoding. In order for a PDF to display characters that are not available in
Windows ANSI, you must supply an external font. Dompdf will embed any referenced
font in the PDF so long as it has been pre-loaded or is accessible to dompdf and
reference in CSS @font-face rules. See the
[font overview](https://github.com/dompdf/dompdf/wiki/About-Fonts-and-Character-Encoding)
for more information on how to use fonts.

The [DejaVu TrueType fonts](https://dejavu-fonts.github.io/) have been pre-installed
to give dompdf decent Unicode character coverage by default. To use the DejaVu
fonts reference the font in your stylesheet, e.g. `body { font-family: DejaVu
Sans; }` (for DejaVu Sans). The following DejaVu 2.34 fonts are available:
DejaVu Sans, DejaVu Serif, and DejaVu Sans Mono.

## Easy Installation

### Install with composer

To install with [Composer](https://getcomposer.org/), simply require the
latest version of this package (this fork: `afcanop/dompdf`).

```bash
composer require afcanop/dompdf
```

Make sure that the autoload file from Composer is loaded.

```php
// somewhere early in your project's loading, require the Composer autoloader
// see: http://getcomposer.org/doc/00-intro.md
require 'vendor/autoload.php';
```

### Download and install

Download a packaged archive of dompdf and extract it into the
directory where dompdf will reside

* You can download stable copies of dompdf from
   <https://github.com/dompdf/dompdf/releases>
* Or download a nightly (the latest, unreleased code) from
   <http://eclecticgeek.com/dompdf>

Use the packaged release autoloader to load dompdf, libraries,
and helper functions in your PHP:

```php
// include autoloader
require_once 'dompdf/autoload.inc.php';
```

Note: packaged releases are named according to semantic
versioning (*dompdf-MAJOR.MINOR.PATCH.zip*). So the 3.1.6
release is dompdf-3.1.6.zip (releases before 2.0.4 used the
form dompdf_2-0-3.zip). Packaged releases include
the dependency releases available at the time of release
and are not necessarily updated to include updated dependencies.

## Framework Integration

* For Symfony: [nucleos/dompdf-bundle](https://github.com/nucleos/NucleosDompdfBundle)
* For Laravel: [barryvdh/laravel-dompdf](https://github.com/barryvdh/laravel-dompdf)
* For Redaxo: [PdfOut](https://github.com/FriendsOfREDAXO/pdfout)

## Quick Start

Just pass your HTML in to dompdf and stream the output:

```php
// reference the Dompdf namespace
use Dompdf\Dompdf;

// instantiate and use the dompdf class
$dompdf = new Dompdf();
$dompdf->loadHtml('hello world');

// (Optional) Setup the paper size and orientation
$dompdf->setPaper('A4', 'landscape');

// Render the HTML as PDF
$dompdf->render();

// Output the generated PDF to Browser
$dompdf->stream();
```

### Setting Options

Set options during dompdf instantiation:

```php
use Dompdf\Dompdf;
use Dompdf\Options;

$options = new Options();
$options->set('defaultFont', 'Courier');
$dompdf = new Dompdf($options);
```

or at run time

```php
use Dompdf\Dompdf;

$dompdf = new Dompdf();
$options = $dompdf->getOptions();
$options->setDefaultFont('Courier');
$dompdf->setOptions($options);
```

See [Dompdf\Options](src/Options.php) for a list of available options.

### Resource Reference Requirements

In order to protect potentially sensitive information Dompdf imposes
restrictions on files referenced from the local file system or the web.

Files accessed through web-based protocols have the following requirements:

* The Dompdf option "isRemoteEnabled" must be set to "true"
* PHP must either have the curl extension enabled or the
   allow_url_fopen setting set to true

Files accessed through the local file system have the following requirement:

* The file must fall within the path(s) specified for the Dompdf "chroot" option

## Limitations (Known Issues)

See also the [limitations of this fork](#limitaciones-del-fork) (flexbox, grid,
subscripts).

* Table cells are not pageable, meaning a table row must fit on a single page: See <https://github.com/dompdf/dompdf/issues/98>
* Elements are rendered on the active page when they are parsed.
* Embedding "raw" SVG's (`<svg><path...></svg>`) isn't working yet: See <https://github.com/dompdf/dompdf/issues/320>  
   Workaround: Either link to an external SVG file, or use a DataURI like this:

     ```php
     $html = '<img src="data:image/svg+xml;base64,' . base64_encode($svg) . '">';
     ```

* A single Dompdf instance should not be used to render more than one HTML document
   because persisted parsing and rendering artifacts can impact future renders.

## Licencias (License)

Este fork mantiene la licencia del proyecto original. Al redistribuirlo o
modificarlo hay que conservar estos avisos de licencia.

| Componente | Licencia |
|---|---|
| dompdf (este fork, incluido el soporte de flexbox y grid) | [LGPL-2.1](LICENSE.LGPL) |
| `lib/Cpdf.php` (R&OS PDF class, Wayne Munro) | Dominio público |
| [dompdf/php-font-lib](https://github.com/dompdf/php-font-lib) | LGPL-2.1-or-later |
| [dompdf/php-svg-lib](https://github.com/dompdf/php-svg-lib) | LGPL-3.0-or-later |
| [masterminds/html5](https://github.com/Masterminds/html5-php) | MIT |
| [sabberworm/php-css-parser](https://github.com/MyIntervals/PHP-CSS-Parser) (dependencia de php-svg-lib) | MIT |
| Fuentes DejaVu (`lib/fonts/DejaVu*`) | [Licencia libre DejaVu / Bitstream Vera](https://dejavu-fonts.github.io/License.html) |
| Métricas de las 14 fuentes base de Adobe (`lib/fonts/*.afm`) | Licencia de Adobe para archivos AFM (libre redistribución) |
| Perfil de color `lib/res/sRGB2014.icc` | Licencia del International Color Consortium (libre uso y distribución) |

La LGPL permite usar dompdf en software propietario o comercial. Si se
distribuye una versión **modificada de dompdf**, el código fuente de esas
modificaciones debe publicarse bajo la LGPL (este repositorio público lo
cumple). El código de su aplicación que solo usa dompdf no queda bajo la LGPL.

---

[![Donate button](https://www.paypal.com/en_US/i/btn/btn_donate_SM.gif)](http://goo.gl/DSvWf)

*If you find this project useful, please consider making a donation.
Any funds donated will be used to help further development on this project.)*
