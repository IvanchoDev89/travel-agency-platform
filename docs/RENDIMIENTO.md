# Medición de rendimiento

Fecha de la medición: **2026-12-26**
Entorno: LocalWP (nginx 1.26.1 → PHP-FPM 8.5.13, MySQL 8.0.35, WordPress 7.2),
tema `travel-agency-theme` 2.0.60, plugin `travel-agency-platform` 1.39.29.
Sitio: `http://localhost:10009` (router de Local en modo `localhost`).
Base de datos local: 44,3 MB, 9.411 posts (7.008 tours publicados, 10 alojamientos).
La máquina tenía una carga media de ~3-4 durante las pruebas, así que el TTFB tiene
variación típica de ±50 % entre ráfagas.

Herramienta repetible: [`tools/perf-benchmark.py`](../tools/perf-benchmark.py)
(solo Python 3 estándar + Chrome headless para el modo navegador).

```bash
# Métricas de navegador real (caché deshabilitada, mediana de 5 corridas)
python3 tools/perf-benchmark.py --base-url http://localhost:10009 --runs 5

# Tiempos HTTP puros (7 corridas) + chequeo de compresión de assets
python3 tools/perf-benchmark.py --base-url http://localhost:10009 --http --runs 7 --assets

# Escenario móvil (390x844, CPU 4x más lenta)
python3 tools/perf-benchmark.py --base-url http://localhost:10009 --runs 3 --mobile --cpu-throttle 4

# Panel admin (requiere un login temporal que llame a wp_set_auth_cookie)
python3 tools/perf-benchmark.py --base-url http://localhost:10009 --runs 3 \
  --admin --login-url http://localhost:10009/tmp-admin-login.php
```

## 1. Tiempos HTTP puros (nginx + PHP-FPM, gzip, 7 corridas)

| Página | HTTP | TTFB mediana | TTFB min | TTFB max | Total mediana | KB (gzip) |
|---|---:|---:|---:|---:|---:|---:|
| Inicio | 200 | 322,9 ms | 297,8 ms | 474,9 ms | 323,0 ms | 18,9 |
| Tours (archivo) | 200 | 262,3 ms | 253,4 ms | 290,3 ms | 262,4 ms | 14,3 |
| Tour (galería + horarios) | 200 | 246,4 ms | 225,4 ms | 267,1 ms | 246,4 ms | 19,3 |
| Tour (extras + mapa) | 200 | 217,5 ms | 209,2 ms | 285,1 ms | 217,6 ms | 17,2 |
| Alojamientos (archivo) | 200 | 239,5 ms | 231,1 ms | 258,6 ms | 239,5 ms | 14,6 |
| Alojamiento (ficha) | 200 | 237,4 ms | 226,6 ms | 285,3 ms | 237,5 ms | 17,1 |
| Transporte (archivo) | 200 | 220,5 ms | 200,9 ms | 387,8 ms | 220,5 ms | 10,8 |
| Directorio de agencias | 200 | 211,6 ms | 205,1 ms | 223,8 ms | 211,6 ms | 12,0 |
| Búsqueda (`?s=volcan`) | 200 | 269,0 ms | 250,6 ms | 295,9 ms | 269,0 ms | 11,8 |
| Destinos | 200 | 205,3 ms | 192,6 ms | 234,9 ms | 213,0 ms | 37,1 |
| Centro de soporte | 200 | 266,8 ms | 246,1 ms | 307,9 ms | 266,8 ms | 13,4 |
| Artículo de ayuda | 200 | 214,3 ms | 195,2 ms | 277,9 ms | 214,4 ms | 11,2 |
| Blog | 200 | 260,8 ms | 232,0 ms | 278,5 ms | 260,9 ms | 13,3 |
| Checkout | 200 | 219,2 ms | 197,2 ms | 221,9 ms | 219,2 ms | 10,0 |
| Login | 200 | 160,4 ms | 152,9 ms | 182,8 ms | 160,5 ms | 4,8 |

En una segunda corrida con el sistema más cargado (load average ~4), el TTFB mediano subió a
370-690 ms en Inicio y 400-500 ms en el resto de páginas: la diferencia es de la máquina local,
no de WordPress.

## 2. Perfilado dentro de WordPress (`TAP_Perf_Budget`)

Valores registrados por el propio plugin (`tap_public_perf`): consultas SQL, segundos entre el
hook `wp` y `shutdown`, y memoria pico. Se limpió la opción y se hizo una petición por página.

| Página | Consultas | Tiempo WP | Memoria pico |
|---|---:|---:|---:|
| Inicio | 82 | 0,169 s | 10 MB |
| Tours (archivo) | 25 | 0,098 s | 8 MB |
| Tour (galería + horarios) | 46 | 0,126 s | 8 MB |
| Tour (extras + mapa) | 36 | 0,092 s | 8 MB |
| Alojamientos (archivo) | 29 | 0,088 s | 10 MB |
| Alojamiento (ficha) | 53 | 0,103 s | 8 MB |
| Transporte (archivo) | 43 | 0,074 s | 8 MB |
| Directorio de agencias | 30 | 0,079 s | 8 MB |
| Búsqueda (`?s=volcan`) | 28 | 0,100 s | 8 MB |
| Destinos | 18 | 0,117 s | 10 MB |
| Centro de soporte | 73 | 0,151 s | 8 MB |
| Artículo de ayuda | 20 | 0,072 s | 8 MB |
| Blog | 29 | 0,114 s | 8 MB |
| Checkout | 15 | 0,074 s | 8 MB |
| Página `/tours/` (shorcodes) | 97 | 0,387 s | 10 MB |
| Login (`wp-login.php`) | — | — | — (no hay contexto de snapshot) |

El TTFB (160-320 ms) menos el tiempo de WP (70-170 ms) da ~100-200 ms de bootstrap de
WordPress + PHP-FPM + nginx. La diferencia entre páginas la marcan principalmente las
consultas SQL.

## 3. Navegador real (Chrome headless, caché deshabilitada, mediana de 5 corridas, 1440x1000)

| Página | HTTP | TTFB | FCP | LCP | CLS | Load | Req | Transfer | Raw | DOM | JS |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Inicio | 200 | 781 ms | 1856 ms | 1856 ms | 0,008 | 1516 ms | 22 | 4080,3 KB | 4555,9 KB | 687 | 186 ms |
| Tours (archivo) | 200 | 535 ms | 1072 ms | 1104 ms | 0,000 | 908 ms | 18 | 638,8 KB | 1116,3 KB | 603 | 139 ms |
| Tour (galería + horarios) | 200 | 333 ms | 900 ms | 900 ms | 0,008 | 780 ms | 20 | 530,7 KB | 1017,2 KB | 744 | 183 ms |
| Tour (extras + mapa) | 200 | 394 ms | 968 ms | 968 ms | 0,008 | 737 ms | 17 | 514,3 KB | 986,1 KB | 615 | 166 ms |
| Alojamientos (archivo) | 200 | 715 ms | 1352 ms | 1352 ms | 0,008 | 1511 ms | 19 | 529,3 KB | 1014,3 KB | 733 | 312 ms |
| Alojamiento (ficha) | 200 | 502 ms | 888 ms | 888 ms | 0,008 | 842 ms | 20 | 350,2 KB | 817,9 KB | 607 | 211 ms |
| Transporte (archivo) | 200 | 427 ms | 844 ms | 876 ms | 0,011 | 661 ms | 14 | 375,4 KB | 820,8 KB | 249 | 112 ms |
| Directorio de agencias | 200 | 546 ms | 1120 ms | 1160 ms | 0,008 | 1021 ms | 14 | 468,9 KB | 929,4 KB | 381 | 294 ms |
| Búsqueda (`?s=volcan`) | 200 | 499 ms | 896 ms | 896 ms | 0,008 | 814 ms | 22 | 428,9 KB | 884,5 KB | 342 | 130 ms |
| Destinos | 200 | 338 ms | 776 ms | 776 ms | 0,008 | 1447 ms | 64 | 2729,8 KB | 3325,3 KB | 866 | 610 ms |
| Centro de soporte | 200 | 398 ms | 720 ms | 720 ms | 0,000 | 627 ms | 12 | 292,3 KB | 743,7 KB | 343 | 77 ms |
| Artículo de ayuda | 200 | 344 ms | 680 ms | 680 ms | 0,008 | 556 ms | 12 | 290,1 KB | 736,0 KB | 265 | 108 ms |
| Blog | 200 | 805 ms | 1160 ms | 1180 ms | 0,008 | 1362 ms | 22 | 1617,4 KB | 2077,2 KB | 408 | 85 ms |
| Checkout | 200 | 552 ms | 944 ms | 944 ms | 0,008 | 903 ms | 13 | 290,9 KB | 737,0 KB | 213 | 123 ms |
| Login | 200 | 638 ms | 1012 ms | 1016 ms | 0,000 | 1523 ms | 53 | 1804,5 KB | 2238,3 KB | 142 | 849 ms |

**Errores de JavaScript en consola: 0 en las 15 páginas.**

### Recursos más pesados por página (mediana)

- **Inicio**: `pexels-video-19751805.mp4` 3202,9 KB + 7 imágenes (471,2 KB) + 5 scripts.
  LCP = `DIV.tap-landing-hero-poster`.
- **Tours (archivo)**: 6 imágenes (359,2 KB), `jquery.min.js` 85,8 KB, `public.css` 50,7 KB,
  `public.js` 37,6 KB.
- **Tour (galería + horarios)**: `IMG-20240718-WA0004-1-1024x461.jpg` 135 KB, jQuery 85,8 KB,
  `public.css` 50,7 KB, `public.js` 37,6 KB, `plusjakarta-2.woff2` 31,1 KB,
  `tour-detail.js` 24,8 KB. LCP = `IMG#tap-tour-hero-img`.
- **Destinos**: 47 imágenes (2225,4 KB) + `leaflet.js` 144 KB + `leaflet.markercluster.js` 33 KB.
  La imagen más pesada es `juan-santamaria-768x398.png` (551 KB).
- **Blog**: `pexels-video-11181918.mp4` 1071 KB; LCP = `VIDEO.tap-blog-hero-video`.
- **Login**: `zxcvbn.min.js` 803 KB + video `pexels-video-38270823.mp4` (597 KB descargados en
  los primeros 1,2 s; el archivo completo mide 12,1 MB) + 13 scripts de core WP.

## 4. Escenario móvil (390x844, CPU 4x más lenta, 3 corridas)

| Página | HTTP | TTFB | FCP | LCP | CLS | Load | Req | Transfer | JS |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Inicio | 200 | 426 ms | 824 ms | 960 ms | 0,000 | 1197 ms | 17 | 565,5 KB | 278 ms |
| Tours (archivo) | 200 | 416 ms | 640 ms | 772 ms | 0,000 | 918 ms | 15 | 563,5 KB | 108 ms |
| Tour (galería + horarios) | 200 | 385 ms | 812 ms | 812 ms | **0,181** | 1067 ms | 20 | 530,7 KB | 137 ms |
| Tour (extras + mapa) | 200 | 328 ms | 612 ms | 620 ms | **0,286** | 905 ms | 17 | 704,8 KB | 129 ms |
| Alojamientos (archivo) | 200 | 334 ms | 652 ms | 652 ms | 0,005 | 875 ms | 15 | 451,2 KB | 221 ms |
| Alojamiento (ficha) | 200 | 367 ms | 608 ms | 676 ms | 0,000 | 892 ms | 20 | 350,1 KB | 179 ms |
| Búsqueda (`?s=volcan`) | 200 | 362 ms | 684 ms | 684 ms | 0,000 | 771 ms | 17 | 658,6 KB | 85 ms |
| Destinos | 200 | 337 ms | 676 ms | 1864 ms | 0,000 | 1105 ms | 60 | 3099,6 KB | 674 ms |
| Login | 200 | 250 ms | 908 ms | 908 ms | 0,000 | 1781 ms | 51 | **20873,8 KB** | 821 ms |

- **Inicio** no descarga el video en móvil (correcto: `main.js` lo omite con `max-width: 768px`).
- **Login en móvil descarga 8-20 MB de video** aunque el JS pausa el video al ejecutarse: el
  `<video autoplay preload="metadata">` del HTML empieza a bajar antes de que corra `login.js`.
  Con 3 corridas, la mediana fue 20.873,8 KB.
- **CLS móvil del detalle de tour (0,18-0,36)**: el elemento que se desplaza es
  `DIV.tap-acc-main`, que aparece en el HTML antes que `.tap-acc-sidebar`; en móvil una regla
  (`@media (max-width: 900px) { .tap-acc-sidebar { order: -1; } }`) lo manda arriba cuando
  termina de parsearse el sidebar. En escritorio el CLS es 0,008.

## 5. Panel de administración (3 corridas, escritorio)

| Página | HTTP | TTFB | FCP/LCP | CLS | Load | Req | Transfer | JS |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Admin: Escritorio | 200 | 353 ms | 644 ms | 0,008 | 1289 ms | 131 | 6273,0 KB | 740 ms |
| Admin: Posts (core WP) | 200 | 356 ms | 800 ms | 0,000 | 1332 ms | 109 | 6079,5 KB | 987 ms |
| Admin: Panel viajes | 200 | 426 ms | 760 ms | 0,036 | 1312 ms | 91 | 6121,5 KB | 1947 ms |
| Admin: Reservas | 200 | 259 ms | 660 ms | 0,000 | 1030 ms | 87 | 5914,6 KB | 571 ms |
| Admin: Agencias | 200 | 334 ms | 768 ms | 0,000 | 1083 ms | 87 | 5916,0 KB | 468 ms |
| Admin: Reportes | 200 | 256 ms | 660 ms | 0,000 | 954 ms | 87 | 5912,1 KB | 516 ms |
| Admin: Analytics | 200 | 245 ms | 524 ms | 0,000 | 1003 ms | 87 | 5913,1 KB | 511 ms |
| Admin: Facturas | 200 | 257 ms | 580 ms | 0,000 | 1044 ms | 88 | 5915,4 KB | 773 ms |
| Admin: Ajustes | 200 | 242 ms | 596 ms | 0,000 | 1058 ms | 87 | 5916,5 KB | 517 ms |
| Admin: Tours (lista) | 200 | 470 ms | 928 ms | 0,000 | 1431 ms | 112 | 6086,5 KB | 680 ms |

Todas las páginas de admin cargan ~5,9 MB de JS (59 scripts) porque WordPress 7.2 encola
`wp-commands`, que arrastra React, `block-editor.min.js` (2,4 MB), `components.min.js`
(1,76 MB), etc. **La página de Posts del core (`/wp-admin/edit.php`) carga 6,08 MB**, así que
es la línea base de WP y no un asset del plugin. Los assets propios del plugin son pequeños:
`admin.js` 5,1 KB, `admin-dashboard.js` 3,4 KB, `chart.umd.min.js` 205 KB (solo en el panel
con gráficos), `admin.css` 6,4 KB.

## 6. Compresión de assets

HTML y CSS salen con `gzip`. **JavaScript no se comprime en LocalWP**:

- nginx (`conf/nginx/includes/mime-types.conf`) sirve los `.js` como
  `Content-Type: application/x-javascript`.
- `gzip.conf` lista `application/javascript`, `application/json`, `text/css`, etc., pero no
  `application/x-javascript`.
- Resultado medido (`Accept-Encoding: gzip`): `public.js`, `main.js`, `tour-detail.js`,
  `jquery.min.js`, `zxcvbn.min.js` y `chart.umd.min.js` responden **sin** `Content-Encoding`.

Tamaño real vs. tamaño si se comprimiera:

| Archivo | Actual | Gzip | Ahorro |
|---|---:|---:|---:|
| `jquery.min.js` | 87.553 B | 30.419 B | 65 % |
| `zxcvbn.min.js` | 822.237 B | 399.130 B | 51 % |
| `public.js` | 38.170 B | 8.678 B | 77 % |
| `main.js` | 22.482 B | 5.446 B | 76 % |
| `tour-detail.js` | 25.082 B | 6.102 B | 76 % |
| `tour-calendar.js` | 4.789 B | 1.563 B | 67 % |
| `chart.umd.min.js` | 205.399 B | 69.688 B | 66 % |
| `public.css` (ya gzip) | 316.541 B | 49.341 B | 84 % |
| `style.css` (ya gzip) | 162.168 B | 25.647 B | 84 % |

En una página simple de front (ej. Centro de soporte) se cargan ~145 KB de JS sin comprimir
(unos 35-40 KB comprimidos). En admin son ~5,9 MB sin comprimir.

## 7. Consultas lentas (slow query log de MySQL, umbral 20 ms)

Se activó temporalmente `slow_query_log` con `long_query_time = 0.02` y se recorrieron 10 páginas.
Solo aparecieron 4 consultas lentas:

1. **Archivo de tours** (`/tour/`): 3 variantes de la consulta de `wp_posts` + `wp_postmeta`
   con `meta_key = '_tap_tour_is_active' AND meta_value = '1'`, exclusiones `NOT LIKE` de
   títulos de prueba (`TAP Invoice Seed%`, `Tour Parity%`, `%E2E%`) y `GROUP BY wp_posts.ID`.
   - 21,9 ms a 37,5 ms.
   - Examina **14.051 filas** para devolver **9 tours**.
2. **Búsqueda (`/?s=volcan`)**: 22,0 ms, examina 10.057 filas para devolver 10 resultados.

El resto de las consultas (incluidas Inicio, ficha de tour, ficha de alojamiento, Destinos,
Centro de soporte) estuvo por debajo de 20 ms.

## 8. Hallazgos y oportunidades (no implementadas todavía)

1. **Compresión JS rota en LocalWP** (afecta todas las páginas, incluido admin):
   agregar `application/x-javascript` a `gzip_types` o cambiar el mime type a
   `application/javascript`. Ahorra ~65-77 % de cada JS en front y ~66 % en los bundles del panel.
   Hay que replicarlo en `infra/nginx/` (documento de referencia) y en el `conf/nginx` de Local.
2. **Videos pesados**:
   - El pool de videos del hero de Inicio (`tap_hero_video_pool`) tiene 4 archivos: 1,05 MB,
     3,28 MB, 12,11 MB y 14,42 MB. Se elige uno al azar en cada render, así que Inicio puede
     pesar entre ~4 MB y ~17 MB por visita.
   - El blog (`home.php`) autoplayea `pexels-video-11181918.mp4` (1,1 MB) sin distinguir móvil
     ni ahorro de datos.
   - Login (`inc/login.php`) usa un `<video autoplay preload="metadata">` con
     `pexels-video-38270823.mp4` (12,1 MB): en móvil el JS lo pausa pero el navegador ya bajó
     ~8-20 MB. `login.js` ya llama a `video.play()` solo en escritorio, así que alcanza con
     sacar `autoplay` del HTML y dejar `preload="none"`/`metadata`.
3. **CLS móvil en detalle de tour** (0,18-0,36): invertir el orden de salida de
   `.tap-acc-sidebar`/`.tap-acc-main` en el HTML y usar `grid-template-areas` en escritorio
   mantiene el diseño y elimina el salto.
4. **Página de Destinos**: 47 imágenes / 2,2 MB, con un PNG de 551 KB; aplicar `loading="lazy"`
   y tamaños/imágenes optimizadas para las tarjetas.
5. **`TAP_Perf_Budget` escribe en cada vista pública**: `finish()` ejecuta
   `update_option('tap_public_perf', ...)` en cada request no admin/no AJAX/no cron.
   Medido: **5,98 ms** por escritura (`update_option`, opción de ~2 KB) en esta máquina.
   Además `public_snapshots()` no se muestra en ninguna pantalla (solo lo usa
   `tests/suite_performance.php`); el panel admin usa el transient `tap_dash_perf` para
   `issues()`. Conviene hacerlo opt-in (constante de debug) o muestrear.
6. **Páginas con más consultas**: `/tours/` 97 consultas (0,39 s), Inicio 82 (0,17 s),
   Centro de soporte 73 (0,15 s). Candidatas a cachear resultados repetidos.
7. **Admin**: el peso principal (5,9 MB de JS, 59 scripts) es de WordPress 7.2 core
   (`wp-commands` + block editor) y aparece igual en `/wp-admin/edit.php`. No es del plugin;
   si se quisiera reducir habría que desencolar `wp-commands` en las pantallas propias
   (se pierde el command palette), decisión de producto.
8. **Base local**: contiene ~7.000 tours de fixtures de test; eso explica las consultas que
   examinan 10-14k filas. En producción con catálogo real ese costo debería ser menor, pero
   conviene revisarlo con datos reales.

## 9. Segunda medición (2026-12-27): optimizaciones aplicadas

Cambios aplicados en las versiones 1.39.33 (plugin) / 2.0.61 (tema):

| Optimización | Antes (medido) | Después (medido) |
|---|---|---|
| Gzip de JS en nginx (`application/x-javascript`) | `public.js` 37,3 KB, `jquery.min.js` 85,5 KB, `main.js` 22,0 KB sin comprimir | 8,8 KB, 30,6 KB, 5,5 KB (cabecera `Content-Encoding: gzip`) |
| Login móvil (390px, CPU 4x) | 20.873,8 KB de transferencia; video MP4 de 12,1 MB iniciado automáticamente | 701,2 KB totales; 84 KB de video (solo poster); video pausado |
| Login escritorio | 1.804,5 KB; video autoplay | 705,3 KB en la carga inicial; el video se reproduce al llamar `play()` desde `login.js` (`currentTime` 1,38 s a los 1,5 s) |
| Blog móvil | 1.093 KB de video autoplay | 23 KB de póster, sin descargar el MP4 |
| Blog escritorio | 1.093 KB de video autoplay | Video sigue reproduciéndose (1,12 MB) solo en escritorio |
| CLS móvil detalle de tour (3 corridas) | 0,181 / 0,286 / 0,358 | **0,000** en ambos tours |
| Detalle de tour escritorio | 530,7 KB | 405,7 KB |
| Destinos | 47 imágenes = 2.225,4 KB; total 2.729,8 KB | 47 miniaturas `150x150` = 192 KB; total 450,1 KB |
| Inicio (hero pool) | 4 videos: 1,05 / 3,28 / 11,6 / 13,8 MB (Inicio podía pesar 4–17 MB) | 2 videos: 1,05 / 3,13 MB (máximo ~4 MB) |
| `TAP_Perf_Budget` en vista pública | Escribe `tap_public_perf` en cada request (~5,98 ms) | No escribe por defecto (opt-in con `TAP_PERF_PUBLIC` o filtro `tap_perf_record_public`) |
| Registro público | Sin límite ni honeypot | Honeypot + rate limit 5/hora por IP (6.º intento rechazado) |

Nota: los tiempos absolutos de TTFB/FCP varían con la carga de la máquina local
(load average ~3–5 durante las pruebas). Los tamaños de transferencia, bytes de
video, CLS y conteos de requests son deterministas y son la base de la tabla.

### Pendientes de rendimiento
- Comprimir los videos del hero a clips web de ~1 MB (no hay `ffmpeg` en este entorno).
- Cachear las vistas con más consultas (`/tours/` 97, Inicio 82, Soporte 73).
- Evaluar desencolar `wp-commands`/block-editor en pantallas admin propias (5,9 MB de JS de WP 7.2 core).
- Re-medir en producción con red real y throttling (Lighthouse/WebPageTest) para validar LCP.
