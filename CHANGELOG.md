# Cambios de este fork

Cambios de [afcanop/dompdf](https://github.com/afcanop/dompdf) respecto a
[dompdf/dompdf](https://github.com/dompdf/dompdf). Los cambios del proyecto
original están en sus [releases](https://github.com/dompdf/dompdf/releases).

## 3.2.1 - 2026-12-13

- Keywords en `composer.json` para la búsqueda de Packagist.
- Badges de Packagist en el README.

## 3.2.0 - 2026-12-13

Basada en dompdf 3.1.6. Se instala con `composer require afcanop/dompdf`
(reemplaza a `dompdf/dompdf`).

### Flexbox (`src/FrameReflower/Flex.php`)

- `display: flex` e `inline-flex`. Antes dompdf los trataba como `block`.
- `flex-direction` (también `row-reverse` y `column-reverse`), `flex-wrap`
  (también `wrap-reverse`), `flex-flow`, `flex`, `flex-grow`, `flex-shrink`,
  `flex-basis` y `order`.
- `justify-content`, `align-items`, `align-self` (también `baseline`),
  `align-content`, `gap`, `row-gap` y `column-gap`.
- Márgenes `auto` en los items.
- Un item estirado o con `flex-grow` pasa su altura a su contenido flex o grid
  y a las alturas en porcentaje.
- En las columnas con `wrap`, los items toman el ancho de su línea.
- Los contenedores se parten entre páginas, también con `column-reverse` y
  `wrap-reverse`.

### CSS Grid (`src/FrameReflower/Grid.php`)

- `display: grid` e `inline-grid`.
- `grid-template-columns`, `grid-template-rows`, `grid-template-areas`,
  `grid-auto-rows`, `grid-auto-columns`, `grid-auto-flow` (`row`, `column`,
  `dense`) y los atajos `grid` y `grid-template`.
- Pistas con `repeat()` (con `auto-fill` y `auto-fit`), `minmax()`, `fr` y
  `auto`.
- Colocación con `grid-column`, `grid-row`, `grid-area`, `span`, líneas
  negativas y líneas con nombre: `[a] 1fr [b]`, `area-start`/`area-end`,
  `nombre 2` y `span nombre`.
- `subgrid` en filas y columnas: hereda los nombres de línea del padre, puede
  poner nombres propios (`subgrid [a] [b]`) y su contenido dimensiona las
  pistas del padre.
- `justify-content`, `align-content`, `justify-items`/`justify-self` y
  `align-items`/`align-self`.
- Las rejillas se parten entre filas al cambiar de página.

### Otros cambios

- Las alturas en porcentaje dentro de un item flex o grid son `auto` hasta
  conocer la altura del item. Después se resuelven contra esa altura
  (`src/FrameReflower/Block.php`).
- Al maquetar un item por segunda vez se restauran los contadores CSS, para
  que `counter()` no cuente dos veces.

### Ejemplos y pruebas

- `examples/flex`, `examples/grid`: 20 documentos HTML. Se generan con
  `php examples/render.php`.
- `examples/api`: 4 scripts PHP que generan PDF con datos de DummyJSON.
- `examples/texto`: 4 ejemplos de subíndices y superíndices.
- `tests/LayoutTest/FlexTest.php` y `GridTest.php`: 81 pruebas, que pasan en
  PHP 7.1 y 8.3.

### Documentación

- README: sección del fork, tabla de ejemplos, limitaciones del fork en
  español y tabla de licencias.
- CONTRIBUTING y SECURITY indican dónde reportar los problemas del fork.
