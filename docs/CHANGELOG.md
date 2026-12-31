# Changelog

All notable changes to the **Travel Agency Platform** are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/) and the project adheres to [Semantic Versioning](https://semver.org/).

---

## [1.39.52] — 2026-12-31

### Auditoría visual pública: portada, planes, itinerario, blog y modo oscuro
- **Portada sin datos de prueba**: “Experiencias seleccionadas”, “Tours destacados” y “Agencias verificadas” excluyen fixtures (`tap_exclude_test_listings`, `TAP_Archive_Query::is_test_title()`), y los contadores usan `TAP_Archive_Query::count_public_listings()` en lugar de `wp_count_posts()` (pasa de mostrar `TAP Invoice Seed`, `Pay E2E Agency`, etc. a 19 servicios, 3 agencias y 8 tours reales). Se listan las 3 agencias reales (antes la consulta de 12 agencias quedaba llena de fixtures y ocultaba a la tercera).
- **Planes (`[tap_plans]`)**: se deduplican las características que repetían `listing_limit`, `commission_rate` y `featured_slots` (la tarjeta ya no muestra “Listados ilimitados / Comisión 5% / 3 destacados” dos veces), el plan Gratis muestra “Sin destacados” en lugar de “0 destacado(s)” y la página se envuelve en `.tap-container.tap-plans-page`.
- **Itinerario (`/armar-mi-viaje/`)**: el título visible “Armá tu itinerario” pasa a `H1` dentro de `.tap-itin-head` y el tema oculta el encabezado genérico de página en todos los anchos (antes quedaban dos `H1`, uno con dimensiones 0×0).
- **Blog**: se omiten las portadas generadas `tap-cover-*` (que ya traen el título incrustado) en el hero de `/blog/` y en las tarjetas de la portada, evitando el “Blog” duplicado; el hero tiene gradiente de respaldo, el overlay del video ahora usa el selector correcto (`.tap-blog-hero-overlay`, antes no se aplicaba) y el kicker del artículo destacado mantiene contraste en modo oscuro.
- **Contraste y modo oscuro**: se corrigieron enlaces del footer, CTA de precio, estrellas de reseñas y sociales, badge de éxito, chip activo de búsqueda, precio del mapa de destinos, etiqueta de conservación del destino, atribución de Leaflet, botones de compartir, newsletter del post, enlace de idioma, skip-link, nota de filtros de tours y clusters del mapa (colores `#0f766e` / `#115e59` / `#064e3b`).
- **Móvil e iOS**: controles de búsqueda de alojamientos, tours, búsqueda general, itinerario, comentarios y formularios a 16 px hasta 768 px; botones de fechas y chips a 40 px de alto; botones de zoom de Leaflet y chips del mapa a 40 px.
- **Hero de portada**: se agregó una capa de oscurecimiento suave (`.tap-landing-hero-scrim`) para que el texto blanco siga legible sobre la foto/video, sin tapar la onda inferior.
- **Tests nuevos**: `tests/suite_public_ui.php` (filtro de fixtures, planes, itinerario, portadas del blog y contratos de CSS).
- **Plugin 1.39.52** (tema 2.0.74).

## [1.39.51] — 2026-12-31

### Panel de agencia: correcciones y pulido de UI/UX móvil
- **Menú móvil arreglado**: los grupos de navegación (`.tap-dash-nav-group`) se aplanan con `display: contents` en ≤1024 px para que Resumen, Operaciones, Calendario, Listados y “Más” queden en una sola fila compacta (la barra baja de 196 px a ~61 px; “Más” pasa de 183 px de alto a 54×48 px).
- **Hoja “Más” accesible**: `role="dialog"`, `aria-modal`, bloqueo del scroll del fondo, alto máximo del 85 % con scroll propio, trampa de foco con Tab, cierre con Escape y con el fondo.
- **Tablas compactas legibles en móvil**: el `white-space: nowrap` global de `public.css` (≤480 px) y el del tema (≤768 px) ya no se aplican a `.tap-table-compact`; las celdas permiten saltar línea (`min-width: 0`, `overflow-wrap: anywhere`) y el checkbox de la tarjeta mide 20 px (antes se estiraba a 315 px).
- **Códigos largos sin recortes**: los códigos de reserva como `TAP-MKPZD8RBEWS3-261231` se parten dentro de su celda en las tarjetas en lugar de desbordar (verificado con datos reales de una agencia).
- **Tablas en escritorio/tablet (>640 px)**: las celdas compactas se mantienen en una línea y la tabla se desplaza dentro de `.tap-table-scroll` en vez de comprimir fechas y montos; Facturas, Calendario y Liquidaciones quedan envueltas en `.tap-table-scroll`.
- **Etiquetas en todas las tarjetas**: `data-label` añadido a las celdas de Operaciones, Disputas, Facturas, Calendario, Liquidaciones, Referidos, Analíticas, Actividad, Equipo, Destacados, Leads y al historial de puntos del viajero, para que cada tarjeta muestre su etiqueta.
- **Fechas con flecha real**: las fechas de reserva muestran `→` en lugar del `&rarr;` escapado.
- **Finanzas sin importes negativos en cero**: `-$ 0.00` pasa a `$ 0.00` (los importes mayores a cero conservan el signo).
- **Formulario “Agregar empleado”**: `.tap-bo-form` y la tarjeta `.tap-dash-card` del panel de agencia ahora tienen estilos propios (input, foco, botón, layout móvil a una columna, 16 px para evitar el zoom de iOS) en claro y oscuro.
- **Título H1 accesible**: el panel de agencia incluye un `H1` oculto (“Panel de agencia”) y el tema define la utilidad `.screen-reader-text`.
- **Modo oscuro**: mejor contraste en los chips de estado (Aprobada / Aprobación en revisión / No aprobada), en los avisos de información/advertencia/error y `color-scheme: dark` en el panel para que inputs de fecha y checkboxes nativos sean legibles.
- **Campana de notificaciones dentro de la pantalla**: en ≤480 px el desplegable se ancla a la barra de contexto (agencia) o al encabezado (viajero); antes se salía por la izquierda (x = −227 px en 390 px). Verificado en 320, 360, 390 y 480 px.
- Tests nuevos en `tests/suite_dashboard_ui.php`.
- **Plugin 1.39.51** (tema 2.0.73).

## [1.39.50] — 2026-12-31

### Mapa de destinos: segunda pasada de UX móvil y accesibilidad
- **Mapa completo visible al cargar**: altura móvil ajustada a `clamp(300px, 54vh, 480px)` para que el mapa termine por encima de la barra fija de “Mostrar lista” (antes quedaban ~9 px tapados).
- **Filtros de tipo de destino sin recarga**: los chips de tipo ahora filtran en vivo (mapa + lista + contador) y actualizan la URL; se agregó chip **“Todos”**. El payload incluye todos los destinos aunque haya `?spot_type=` para poder cambiar de filtro sin recargar; los enlaces siguen funcionando como fallback sin JS.
- **Accesibilidad del modal**: se agregó el `id="tap-destmap-modal-title"` que faltaba (el `aria-labelledby` apuntaba a un ID inexistente), foco atrapado con Tab dentro del modal y cierre con Escape.
- **Pestañas por teclado**: con la capa “Todo” ninguna pestaña tenía `tabindex="0"`; ahora “Destinos” queda alcanzable por teclado.
- **Scroll del listado**: al abrir el detalle de un ítem ya no se intenta hacer scroll de la lista si la hoja está colapsada.
- Tests nuevos en `tests/suite_map_services.php`.
- **Plugin 1.39.50** (tema 2.0.72).

## [1.39.49] — 2026-12-30

### Mapa de destinos: optimización móvil
- **Mapa primero en móvil**: la hoja de lista ahora arranca colapsada en pantallas ≤900 px (antes tapaba por completo el mapa y parte de los filtros). El mapa queda visible completo al cargar y se abre la lista con “Mostrar lista”.
- **Menos ruido arriba del mapa**: se oculta el título genérico de página en `/destinos/` (el intro del mapa pasa a ser el `H1` real), se compacta la intro (sin recorte “…”, texto completo) y la toolbar baja de ~195 px a 80 px en móvil.
- **Toolbar optimizada**: selector de capas en una fila con scroll horizontal sin barra visible, botón “Compartir vista” solo icono (40 px, con `aria-label`), filtros de tipo con scroll sin scrollbar y filtros de servicios ocultos cuando la capa activa es “Todo” (se muestran al elegir “Servicios”).
- **Leyenda y controles**: la leyenda pasa arriba a la derecha para no quedar tapada por la barra inferior fija; los botones de zoom de Leaflet pasan a 40×40 px.
- **Clusters de marca**: los agrupadores de marcadores usan la paleta teal del sitio en vez de los colores por defecto de Leaflet.
- **Modal de detalle**: en móvil ahora es un bottom-sheet (hasta 92vh) con botón de cierre de 40 px y contenido scrolleable.
- **Datos limpios**: `TAP_Destination_Spots::services_map_data()` excluye fixtures (`tap_exclude_test_listings`) y se invalidó la caché (`tap_services_map_data_v5_`). “Servicios” pasa de 20 (con `TAP Map Fixture`) a 18 reales.
- Tests nuevos en `tests/suite_dashboard_ui.php`.
- **Tema 2.0.72 / plugin 1.39.49**.

## [1.39.48] — 2026-12-30

### Checkout: resumen responsive y limpieza de salida
- **Desborde horizontal en móvil**: el resumen de la reserva en `/checkout` era una tabla `.tap-table` afectada por `.tap-table td { white-space: nowrap; }` (≤480 px), que la forzaba a 401 px en un viewport de 390 px. Se agregaron reglas propias para `.tap-checkout-summary` (tabla `table-layout: fixed`, celdas con salto de línea y padding compacto). Verificado: `390/390`, sin zoom/scroll horizontal.
- **`?>` literal impreso antes del footer**: se eliminó un tag de cierre PHP suelto en `class-shortcode-booking.php`, que se mostraba como texto en el checkout.
- **Métodos de pago offline vacíos**: si no hay `tap_sinpe_phone` o `tap_manual_bank_info` configurados, ya no se muestran “SINPE Móvil al número .” ni la transferencia bancaria vacía.
- Tests nuevos en `tests/suite_dashboard_ui.php`.
- **Plugin 1.39.48** (tema 2.0.71).

## [1.39.47] — 2026-12-30

### Alojamiento: selector de habitaciones dentro del modal de reserva
- En móvil, el modal de reserva de alojamiento ahora muestra las habitaciones disponibles como tarjetas seleccionables (nombre, capacidad/camas, precio y disponibilidad). Ya no hace falta cerrar el modal para elegir una habitación.
- La habitación más económica disponible queda preseleccionada; al cambiar fechas o cantidad de adultos se consulta el endpoint existente `tap_get_rooms` y se actualizan precio total por noches, disponibilidad y estado del botón de reserva.
- Si la habitación elegida deja de estar disponible, se selecciona automáticamente la primera disponible; si ninguna lo está, se muestra un aviso y se deshabilita el envío.
- Sincronización bidireccional: elegir una habitación en el modal actualiza la página, y tocar “Seleccionar” en la lista de habitaciones en móvil abre el modal con esa habitación marcada.
- Los errores de reserva de alojamiento usan `tapToast` en vez de `alert()`.
- 4 cadenas nuevas traducidas (4768 msgids). Tests nuevos en `tests/suite_dashboard_ui.php`.
- **Tema 2.0.71 / plugin 1.39.47**.

## [1.39.46] — 2026-12-29

### Modal de reserva en móvil, imágenes de mapa y error de email
- **Modal de reserva en celular** (tour, alojamiento y servicios genéricos): en `≤768px` el formulario inline ya no se muestra “atravesado” dentro de la página. Ahora el botón fijo **Reservar** abre un bottom-sheet modal (`booking-widget.js`) con:
  - backdrop con blur, hoja redondeada con tirador visual, título y botón de cierre,
  - bloqueo de scroll del fondo, `role="dialog"`, `aria-modal`, foco inicial y foco atrapado con Tab,
  - cierre con botón, backdrop o Escape; devuelve el foco al botón que abrió.
  - En escritorio todo sigue igual: widget lateral inline.
  - El formulario sigue calculando: fechas, horarios, total y habilitación de “Reservar ahora” verificados.
- **Marcadores de Leaflet**: `leaflet.css` apuntaba a `images/marker-icon.png`, `images/marker-shadow.png` y `images/layers.png`, pero los archivos están en `assets/leaflet/`. Corregidas las URLs: el mapa del tour carga el pin y la sombra sin 404.
- **Error de validación de email siempre visible**: la regla `.tap-field-error { display: block; }` anulaba el `display:none` por defecto en alojamiento y servicios genéricos. Ahora solo se muestra cuando el script agrega `.is-visible`; verificado con email inválido/válido.
- **Error JS en transporte/servicios genéricos**: la validación de email quedó fuera del `jQuery(document).ready(function($){…})` y provocaba `TypeError: $ is not a function`. Quedó dentro de su propio `jQuery(function($){…})`.
- Traducciones en inglés para los títulos del modal y el mensaje de email inválido.
- Tests nuevos en `tests/suite_dashboard_ui.php`.
- **Tema 2.0.70 / plugin 1.39.46**.

## [1.39.45] — 2026-12-29

### Panel del viajero: próximo viaje, favoritos y mensajes sin leer
- **Tarjeta “Tu próximo viaje”** en el Resumen: muestra el servicio, fecha (formateada), cuándo es (“Hoy”, “Mañana”, “En N días”), agencia, estado y accesos directos a **Ver voucher**, **Chat con la agencia** (ancla a la reserva) y **Añadir a calendario**. Botones legibles en claro y oscuro.
- **Favoritos**: placeholder visual cuando el servicio no tiene imagen, tipo de servicio, precio o “Consultar precio”, y botón **Quitar** con etiqueta accesible (`aria-label` que incluye el nombre del servicio) en lugar de una “×” sin texto.
- **Mensajes sin leer**: nuevo `TAP_Chat::unread_total_for_client()` y badge rojo en la pestaña **Mis reservas** de la navegación del viajero (desktop y móvil) con la cantidad de mensajes de agencia no leídos.
- **Cancelar reserva en el voucher**: el modal accesible ahora muestra la **política aplicable** y el **reembolso estimado** antes de confirmar, con los saltos de línea visibles.
- 4 cadenas nuevas traducidas (4764 msgids). Tests nuevos en `tests/suite_dashboard_ui.php`.
- **Plugin 1.39.45** (tema 2.0.69 sin cambios en este bloque).

## [1.39.44] — 2026-12-29

### Voucher, Comunidad, cabecera e itinerario
- **Voucher con JS externo**: el script inline del detalle de reserva se movió a `assets/js/booking-detail.js` (encolado como `tap-booking-detail` con `tapBookingDetail`). Maneja cancelar con modal accesible, copiar código, enviar mensajes y polling del chat; errores con `tapToast` en vez de `alert()`. El botón "Copiar" ahora tiene fallback a `execCommand('copy')` si la Clipboard API es rechazada.
- **Página vieja de reservas** (`[tap_my_bookings]`): el botón Cancelar usa el mismo modal accesible (`window.tapConfirm`) y `tapToast` en vez de `confirm()`/`alert()`.
- **Comunidad (`/comunidad/`)**: “Top referidores” ya no se ve como tarjeta dentro de otra tarjeta; el hero muestra **“Ver mi perfil público”** cuando el viajero tiene perfil público activo (enlaza a `/viajero/{slug}/`).
- **Cabecera**: el botón de usuario muestra el avatar local del viajero (`public_avatar_url`, nunca Gravatar).
- **Itinerario**: los resultados AJAX excluyen fixtures/listados de prueba (`tap_exclude_test_listings`), manteniendo los servicios normales.
- **Pie de página móvil**: los enlaces del footer tienen mayor área táctil.
- **Disputa**: etiquetas de motivo/detalles asociadas a sus campos (`for`/`id`).
- 1 cadena nueva traducida ("Ver mi perfil público" → "View my public profile"). Tests nuevos en `suite_itinerary` y `suite_dashboard_ui`.
- **Tema 2.0.69 / plugin 1.39.44**.

## [1.39.43] — 2026-12-29

### Armá tu viaje, planes y soporte
- **Itinerario (`/armar-mi-viaje/`) reparado**: `itinerary.js` asignaba `box.innerHTML = …` sobre objetos jQuery, por lo que no se renderizaban los chips de intereses, destinos ni tipos de servicio. Ahora usa `.html()`, y el total lee la clave localizada `currency_symbol` (antes `currencySymbol`, que daba `undefined`). El paso 1 muestra los 12 intereses, el paso 2 los destinos y el paso 4 los tipos.
- **Nombres con entidades HTML**: `TAP_Itinerary::terms_data()` decodifica entidades (`Bienestar &amp; Spa` → `Bienestar & Spa`).
- **Planes (`/planes/`)**: `TAP_Subscriptions::get_plans()` excluye planes de prueba (`Pay E2E%`, `Test Plan%`, `E2E%`) sin borrar filas de la base; la página pública queda con Gratis, Básico y Pro.
- **Soporte (`/centro-de-soporte/`)**: `page.php` omite el título genérico cuando el contenido tiene `[tap_support_center]`, porque el hero del centro de soporte ya tiene su propio H1; queda un solo H1 visible.
- Tests nuevos en `tests/suite_itinerary.php` y `tests/suite_dashboard_ui.php`.
- **Tema 2.0.68 / plugin 1.39.43**.

## [1.39.42] — 2026-12-29

### Búsqueda, QR y modal accesible en el voucher
- **Resultados de búsqueda sin fixtures**: `[tap_search_results]` y `GET /tap/v1/search` ahora aplican `tap_exclude_test_listings` (antes `/search-results/?keyword=tour` devolvía solo `Pay E2E Tour`, `Tour Parity`, `Parity E2E`). La clave de caché incluye los patrones de `TAP_Archive_Query::TEST_TITLE_PATTERNS` para no reutilizar IDs cacheados con fixtures.
- **QR de referidos opt-in**: el widget ya no incrusta automáticamente una imagen de `api.qrserver.com` al cargar (evita enviar el enlace del viajero a un tercero y una petición externa innecesaria). Ahora muestra el botón "Mostrar código QR" y el script `public.js` carga la imagen solo al hacer clic, con `referrerpolicy="no-referrer"`.
- **Cancelar reserva en el voucher**: se reemplazaron `confirm()`/`alert()` nativos por un modal accesible (`.tap-modal-overlay`) y `tapToast` para errores, con textos localizados en `tapI18n` (`confirmYes`/`confirmNo`).
- **Título duplicado fuera del DOM**: `page.php` ya no imprime el `.tap-page-header` en `/comunidad/` ni en el panel del viajero (mantiene el encabezado en el panel de agencias), así que queda un solo `<h1>` real en el documento; se quitaron los parches CSS que solo lo ocultaban.
- 1 cadena nueva traducida ("Mostrar código QR" → "Show QR code"). Tests nuevos en `tests/suite_dashboard_ui.php`.
- **Tema 2.0.67 / plugin 1.39.42**.

## [1.39.41] — 2026-12-28

### Catálogo y detalle de servicio: limpieza visual y accesibilidad
- **Listados de prueba fuera de las vistas públicas**: se agregaron los patrones `TAP Map Fixture%`, `Req Acc%` y `SB acc%` a `TAP_Archive_Query::TEST_TITLE_PATTERNS`; el archivo de alojamientos (`/accommodation/`) y el shortcode `[tap_services]` ahora también aplican `tap_exclude_test_listings`, y los "Alojamientos similares" excluyen fixtures. `/tours/` y `/accommodation/` ya no muestran `TAP Map Fixture`, `Req Acc`, `SB acc` ni `Hotel de prueba`.
- **Etiquetas de formularios accesibles**: los `<label>` de los widgets de reserva de tour, alojamiento y servicios genéricos, y del formulario "Solicitar información", ahora tienen `for` apuntando al `id` de su campo. En el formulario de leads los IDs son únicos por render (`wp_unique_id`).
- **ID duplicado**: se quitó el `id="main-content"` repetido de `single-tap_tour.php` y `templates/single-service.php` (el `<main id="main-content">` real está en `header.php`).
- **Objetivos táctiles**: botones de galería del tour (flechas/zoom), campana de notificaciones y botones del buscador del header pasaron a ≥40 px.
- Tests nuevos en `tests/suite_dashboard_ui.php`.
- **Tema 2.0.66 / plugin 1.39.41**.

## [1.39.40] — 2026-12-28

### Navegación del viajero y voucher: segunda ronda de UI/UX
- **Menú de cuenta en móvil**: tocar el nombre de usuario en el drawer no hacía nada porque `main.js` retornaba en anchos < 769 px. Ahora abre el menú de cuenta, lo desplaza a la vista y se cierra al cerrar el drawer; cuando está cerrado no reserva espacio vacío.
- **Enlaces del menú de usuario al panel unificado**: Panel → `/mi-cuenta/`, Mis reservas → `/mi-cuenta/?seccion=bookings`, Favoritos → `/mi-cuenta/?seccion=favorites`, Mi perfil → `/mi-cuenta/?seccion=profile`, Cerrar sesión. Las páginas viejas `/my-bookings/` y `/favorites/` redirigen 301 a su sección del panel (igual que `/dashboard/`); también se eliminó la redirección innecesaria de `/dashboard/` en el enlace.
- **Comunidad (`/comunidad/`)**: se oculta el título genérico "Comunidad" del tema que duplicaba el hero "Comunidad de viajeros" (146 px menos y un solo H1 visible).
- **Detalle de reserva / voucher**:
  - Botón "Copiar" legible sobre el encabezado teal (antes texto oscuro sobre fondo oscuro).
  - Tabla del voucher adaptada a móvil: cada línea apila descripción y columnas Cant./Precio/Total con etiquetas, sin partir montos como `$ 650.00`.
  - Botones de acción en grilla de 2 columnas en móvil y chat con textarea/botón a ancho completo.
  - El enlace "← Mis reservas" lleva a `/mi-cuenta/?seccion=bookings` para usuarios logueados (mantiene `/my-bookings/` para invitados).
- **"Explora experiencias"**: se excluye el listado de prueba "Hotel de prueba" mediante `TEST_TITLE_PATTERNS`.
- **Tema 2.0.65 / plugin 1.39.40**; tests nuevos en `suite_login_ui` y `suite_dashboard_ui`.

## [1.39.39] — 2026-12-28

### Panel del viajero (`/mi-cuenta/`): mejoras de UI/UX
- **Navegación móvil**: la barra inferior del viajero ahora muestra 4 pestañas primarias con ancho parejo (Resumen, Mis reservas, Favoritos, Mi perfil) + "Más"; el resto (Mis viajes, Mis reseñas, Puntos y referidos, Mis contratos, Cerrar sesión) vive en la hoja "Más", que ahora tiene fondo oscurecido, título, botón de cierre y cierre con Escape/backdrop.
- **Menos ruido vertical**: se oculta el título genérico de página "Mi Cuenta" en el panel (el panel ya tiene saludo/encabezado de sección). En móvil desaparecen ~180 px de arriba y la barra de navegación queda a 168 px del borde superior (antes 242 px).
- **Resumen más compacto**: las 4 tarjetas de estadísticas ahora son enlaces a Mis reservas / Favoritos; en móvil se muestran en grilla 2×2; el widget completo "Invita y gana" se reemplazó por una tarjeta compacta con código y enlace a Puntos y referidos (la página de resumen pasó de 2948 px a 1878 px en escritorio y de 4472 px a 3112 px en móvil).
- **Reservas recientes en móvil**: se muestran como tarjetas (código, estado, servicio, fechas, total) en vez de tabla ancha; en escritorio la tabla sigue igual. Fechas formateadas `dd/mm/aaaa`.
- **Reseñas**: badge de estado (Publicada / En revisión / Oculta), chip "Con foto", fecha formateada y texto alternativo traducido ("Servicio eliminado").
- **Fidelidad**: aviso de puntos faltantes para el siguiente nivel y fechas del historial formateadas.
- **Avatares sin Gravatar**: la barra lateral y el encabezado usan el avatar local/upload (`TAP_Social_Profiles::public_avatar_url`), nunca Gravatar (elimina el hash md5 del email); al subir/quitar la foto en "Mi perfil" se actualiza en vivo.
- **Notificaciones push**: se quitó el script inline y los estilos inline; la preferencia se guarda desde `dashboard.js`. Corregido un bug real: el checkbox "Nuevos seguidores" no se guardaba porque `followers` faltaba en la lista blanca de `TAP_Ajax_Public::save_push_prefs()`.
- **Icono**: "Puntos y referidos" usa el icono `award` (antes repetía la estrella de "Mis reseñas").
- 8 cadenas nuevas traducidas (4758 msgids). Tests nuevos en `tests/suite_dashboard_ui.php`.
- **Plugin 1.39.39**.

## [1.39.38] — 2026-12-28

### Login de viajeros y agencias: redirección a `/mi-cuenta/`
- Corregido: al iniciar sesión, WordPress enviaba a los usuarios sin permiso de edición de entradas (viajeros `tap_client`, suscriptores y personal de agencia) a `wp-admin/profile.php` (comportamiento por defecto de `wp-login.php`).
- Nuevo filtro `login_redirect` en `TAP_Front_Dash::login_redirect()`: los no administradores van directo a `/mi-cuenta/`; los administradores conservan el destino por defecto; un `redirect_to` explícito del front-end se respeta (por ejemplo, volver a la página de reseña o a `/comunidad/`), pero un `redirect_to` hacia `wp-admin` para un no administrador se reenvía a `/mi-cuenta/`.
- Tests nuevos en `tests/suite_dashboard.php` (viajero, administrador, agencia y suscriptor).
- **Plugin 1.39.38**.

## [1.39.37] — 2026-12-27

### Página de registro (`/register/`): segunda pasada de UI/UX
- Hero con chips de confianza ("Registro gratuito", "Sin tarjeta de crédito", "Atención en español").
- Tarjetas con icono propio (viajero/agencia), beneficios del viajero con iconos y título "Con tu cuenta podés:", placeholders y atributos `autocomplete`/`autocapitalize` en los campos, y nota legal con enlaces a Términos y Aviso de Privacidad.
- Wizard de agencia: barra de progreso en el stepper (avanza según el paso activo), toggle Mostrar/Ocultar contraseña con accesibilidad (`aria-pressed`), hint de contraseña y usuario, placeholders y autocomplete en todos los campos, y estados `aria-label` en los pasos.
- Estado para usuario ya logueado: en vez de mostrar los formularios, se muestra una tarjeta "Ya tenés una cuenta iniciada" con enlaces a Mi cuenta y Cerrar sesión; el mensaje del shortcode `[tap_agency_register]` también quedó en español.
- 28 cadenas nuevas traducidas en `es_ES`/`en_US` (total 4750 msgids).
- **Tema 2.0.64 / plugin 1.39.37**; tests actualizados en `suite_login_ui` y `suite_agency_panel`.

## [1.39.36] — 2026-12-27

### Página de registro (`/register/`)
- Corregido el título: el H1 y `<title>` decían "Registra tu agencia" aunque la página permite registrarse como viajero o como agencia; ahora es "Creá tu cuenta" con subtítulo general.
- Tarjeta del viajero: lista de beneficios (reservas, favoritos/agencias, perfil público), aviso de que se enviará un correo para crear la contraseña y botón `<button>` estilizado.
- Corregido en modo oscuro el botón primario `<input type="submit">`, que quedaba oscuro porque la regla global `html.dark input` le pisaba el fondo teal.
- Formulario de agencia convertido en un **wizard real de 4 pasos** (Cuenta → Contacto → Ubicación → Verificación) con stepper clickeable, botones Atrás/Siguiente, validación por paso, Enter avanza y el envío final envía todos los campos.
- El bloque de comisiones ahora está fuera de los pasos (visible siempre) y los fieldsets ocupan todo el ancho, en lugar de dos columnas de ~185px con una tarjeta de 2.186px de alto.
- El JavaScript inline del shortcode `[tap_agency_register]` se movió a `assets/js/register.js` (enqueued en `functions.php` con `tapRegister` localizado) y el honeypot usa `.tap-hp-field` sin estilos inline.
- Tema 2.0.63 / plugin 1.39.36; tests en `suite_login_ui` y `suite_agency_panel`.

## [1.39.35] — 2026-12-27

### Comunidad de viajeros (Fase 3: actividad, notificaciones, avatar, bloqueo y moderación)
- **Feed de actividad** en `/comunidad/` y en `GET /tap/v1/community`: mezcla recomendaciones y reseñas aprobadas de viajeros con perfil público (`TAP_Community::review_activity()` / `activity_feed()`), ordenado de más reciente a más antiguo. La página ahora muestra "Actividad reciente" con ambos tipos (`data-activity-type`).
- **Notificación de nuevo seguidor**: al seguir a un viajero o a una agencia se dispara `tap_follow_created` → `TAP_Emails_Send::send_new_follower()` (email HTML con el nombre del seguidor y enlaces; respeta `_tap_push_prefs` categoría `followers` y usa push si hay suscripción). No se reenvía en intentos duplicados. Nueva preferencia "Nuevos seguidores" en el panel del viajero.
- **Avatar propio**: subida desde `Mi perfil` (AJAX `tap_social_avatar_upload` / `tap_social_avatar_remove`) con validación de MIME real (`jpg/jpeg/png/webp`), tamaño máximo 2 MB, redimensionado/crop 256×256, almacenado como attachment del usuario y aplicado en todo el sitio mediante `pre_get_avatar_data`; fallback a Gravatar. Se borra el attachment anterior si pertenece al usuario.
- **Bloquear / desbloquear usuarios**: `TAP_Social_Profiles::block()/unblock()` con meta `tap_blocked_users`; al bloquear se eliminan los follows en ambas direcciones, se ocultan los perfiles mutuamente (404 para el bloqueado, aviso para quien bloqueó) y se impide seguir. Botón en el perfil público.
- **Reportar perfiles**: formulario en el perfil público (AJAX `tap_report_profile`, rate limit 10/hora por usuario) → tabla `wp_tap_profile_reports`; la página de Moderación de admin lista los reportes pendientes con acciones "Marcar resuelto", "Descartar" y "Desactivar perfil público".
- **Panel de agencia**: tarjeta "Seguidores" en Perfil de la agencia con contador y lista de seguidores con perfil público, enlace al perfil público y badge de seguidores en `[tap_agency_profile]`.
- **Privacidad**: avatar, usuarios bloqueados y reportes incluidos en la exportación/borrado de `TAP_Privacy` y en `TAP_PII_Inventory`.
- **Tests**: nueva `tests/suite_community_social.php` (incluida en `tests/run.sh`) y 49 cadenas nuevas en es_ES/en_US.

## [1.39.34] — 2026-12-27

### Comunidad de viajeros (Fase 2: recomendaciones, puntos e insignias)
- **Recomendar servicios**: botón "Recomendar" en fichas de tour, alojamiento y servicios genéricos (`TAP_Community::recommend_box()`), con URL de referido `?ref=CODE&service=ID`, botones WhatsApp/Email/Copiar y registro en la nueva tabla `wp_tap_recommendations` (idempotente por usuario + servicio). Se muestra en el perfil público ("Recomendaciones") y en `/comunidad/`.
- **Puntos solo por actividad verificada** (`TAP_Loyalty::award()` idempotente):
  - Reseña verificada aprobada: `+25` puntos (configurable) y `+10` extra si incluye foto (`source='review'`, `source_id=review_id`). Al desaprobar/eliminar la reseña se descuentan los puntos una sola vez (`review_clawback`). Enganchado en aprobación/desaprobación/borrado de admin, moderación y borrado del viajero.
  - Perfil público completo (ciudad + bio): `+10` puntos una sola vez (`source='profile'`, `source_id=user_id`).
  - Los puntos por reserva referida pagada siguen como estaban (5% configurable, revisión manual ≥ 500 puntos, clawback por reembolso). No se otorgan puntos por clicks, follows ni compartidos.
- **Insignias**: "Embajador" (al menos un referido recompensado) y "Organizador" (recomendación convertida en reserva mediante el código del usuario), sumadas a las de reseñas existentes ("Viajero verificado", "Top reviewer", "Fotógrafo"). Se muestran en el perfil público.
- **Atribución de invitados al registrarse**: `TAP_Customer_Referrals::on_user_register()` vincula al nuevo usuario con el referidor (campo oculto `tap_registration_ref` o cookie `tap_referral_code`) con estado `registered`; al reservar se reutiliza esa fila como `booked` en vez de duplicarla. El registro con `/register/?ref=CODE` muestra "Te invitó {nombre}" y el descuento.
- **Ranking**: `[tap_referral_leaderboard]` ahora enlaza a perfiles públicos y muestra avatar; se incluye en la nueva página pública `/comunidad/` (`[tap_community]`, auto-creada): viajeros públicos, top referidores y últimas recomendaciones. Nuevo REST público `GET /tap/v1/community`.
- **Panel del viajero**: sección "Recomendaciones" y contadores en el perfil público; sección "Siguiendo" con enlace "Ver comunidad"; fidelidad muestra los valores de puntos y traduce el origen del historial.
- **Admin**: página de Referidos con los 3 valores de puntos configurables; nuevos handlers en el inventario de endpoints (`tap_recommend_service`) y nuevos datos en exportación/borrado de privacidad e inventario PII.
- **Assets/tema**: `assets/css/social.css`, `assets/js/social.js`, plantilla `templates/social/traveler-profile.php`, tema 2.0.62.
- **Tests**: nueva `tests/suite_community.php` (50+ aserciones) incluida en `tests/run.sh`.

## [1.39.33] — 2026-12-27

### Rendimiento
- JavaScript compression on nginx: `.js` files are served as
  `application/x-javascript`, which was missing from `gzip_types`, so every JS
  file went uncompressed. Added it to the LocalWP config and the reference
  `infra/nginx/nginx.conf.hbs` (`public.js` 38 KB → 8,8 KB, `jquery.min.js`
  87 KB → 30,6 KB, `main.js` 22 KB → 5,5 KB).
- Login background video: removed `autoplay` from the HTML and set
  `preload="none"`. `login.js` still calls `play()` on desktop, but mobile no
  longer downloads the 12 MB MP4 (measured 20,8 MB median → 0,7 MB total page
  transfer, only the poster).
- Blog hero video: same pattern (`preload="none"`, no `autoplay`; `main.js`
  plays it on desktop only and respects reduced motion/Save-Data). Mobile gets
  the poster (measured video bytes 1,1 MB → 23 KB).
- Tour detail mobile CLS (0,18–0,36): `.tap-acc-sidebar` is now printed
  before `.tap-acc-main` and the desktop grid places main on column 1/sidebar
  on column 2. Measured CLS 0,000 (was 0,181–0,358).
- Destinations list uses the `thumbnail` size for the 48px list cards instead
  of `medium_large`/`medium` (measured image bytes 2,22 MB → 192 KB; page
  transfer 2,73 MB → 450 KB).
- `TAP_Perf_Budget` no longer writes the `tap_public_perf` option on every
  public page view (measured ~6 ms/request); public snapshots are opt-in via
  `TAP_PERF_PUBLIC` or the `tap_perf_record_public` filter.
- Local hero video pool trimmed to the 3,1 MB and 1,0 MB clips (the 11,6 MB
  and 13,8 MB files were dropped from rotation).

### Seguridad
- Public registration now has a honeypot field + per-IP throttle
  (5 registrations/hour via `registration_errors` → 6th attempt blocked) in
  `TAP_Login_Guard::limit_registration()`; theme register template renders the
  hidden `tap_hp_register` field.

### Tests
- `suite_login_ui`, `suite_tour_ops`, `suite_performance`,
  `suite_map_services` and `suite_security_hardening` cover the new behavior
  (non-autoplay videos, sidebar DOM order, opt-in perf snapshots, thumbnail
  payloads, registration throttle/honeypot and gzip mime type).

## [1.39.32] — 2026-12-26

### Comunidad de viajeros (Fase 1: perfil público + seguir)
- **Perfil público opcional** en `/viajero/{slug}/` (`templates/social/traveler-profile.php`):
  avatar, nombre, `@slug`, bio, ciudad, nivel de fidelidad, insignias de
  reseñas, seguidores, agencias seguidas, viajeros seguidos y reseñas aprobadas.
  Privado por defecto; el correo nunca se expone.
- **`TAP_Social_Profiles`** (`includes/class-social-profiles.php`): normalización y
  validación de slug (3-40, minúsculas/números/guiones, reservados, único),
  activar/desactivar, datos públicos, `template_include`, título del documento,
  y endpoints REST públicos `GET /tap/v1/users/{slug}`,
  `GET /tap/v1/users/{id}/followers` y `GET /tap/v1/users/{id}/following`.
- **`TAP_Follows`** (`includes/class-follows.php`) + tabla `wp_tap_follows`
  (`follower_id`, `target_type` `user|agency`, `target_id`, clave única):
  seguir/dejar de seguir idempotente, no auto-seguirse, no seguir perfiles
  privados, solo agencias publicadas/aprobadas, contadores cacheados con
  invalidación, botón y contador reutilizables, y REST
  `POST/DELETE /tap/v1/users/{id}/follow` y
  `POST/DELETE /tap/v1/agencies/{id}/follow`.
- **Panel `/mi-cuenta/`**: tarjeta "Perfil público" dentro de Mi perfil
  (activar, slug, ciudad, bio, enlace "Ver mi perfil") y sección "Siguiendo"
  en el resumen con agencias/viajeros seguidos y contador de seguidores.
  Botón "Seguir"/"Siguiendo" y contador en el perfil de agencia
  (`[tap_agency_profile]`).
- **AJAX**: `tap_social_profile_save` y `tap_follow_toggle` con
  `check_ajax_referer('tap_social_nonce')`, límite `social_follow` (60/min),
  sanitización y validación de destinos.
- **Privacidad**: `tap_follows` y los metadatos `tap_public_*` incluidos en
  `TAP_Privacy::export_personal_data()` / `erase_personal_data()` y en
  `TAP_PII_Inventory`.
- **Assets**: `assets/css/social.css` y `assets/js/social.js` con localización
  `tapSocial`; estilos claro/oscuro y responsive.
- **Tests**: nueva suite `tests/suite_social.php` (incluida en `tests/run.sh`)
  con 50+ aserciones: privacidad por defecto, validación de slug, reglas de
  follow, REST (público, anónimo, autenticado), render del panel, template,
  assets y export/borrado de privacidad.

## [1.39.31] — 2026-12-26

### Experiencia del viajero (`/mi-cuenta/`)
- Fixed the mobile navigation of the client dashboard: on ≤1024px every
  section except "Resumen" was hidden by CSS, but the "Más" sheet was only
  rendered for the grouped agency nav, so travellers could not reach Mis
  reservas, Mis viajes, Favoritos, Mis reseñas, Puntos y referidos,
  Mis contratos, Mi perfil or logout on mobile. The More button and sheet
  now render for the flat client nav too, include "Cerrar sesión", and close
  when tapping outside.
- Sidebar readability: inactive labels used `--tap-neutral-400` (#4b5563) on
  the dark rail (2.36:1 on #0f172a, 1.94:1 on #1e293b); they now use #cbd5e1
  (12.02:1 on #0f172a, 9.85:1 on #1e293b). Dark mode no longer flips the
  sidebar to a light gradient (theme tokens invert `--tap-neutral-900`), the
  header role text is readable and the mobile gradient mask that dimmed the
  "Más" button is removed on mobile.
- The "Más" button color is explicit (#e2e8f0, was #334155 in dark mode).
- Overview "Explora experiencias" now shows active, non-test listings with a
  featured image instead of hidden fixtures.
- Consistent page headers (`.tap-dash-header-text`) across bookings, trips,
  favorites, reviews, profile and loyalty; the loyalty and contracts sections
  get their own page header. Contracts use the shared empty state, and the
  reviews empty state gets an "Explorar tours" CTA.
- The WordPress admin toolbar is hidden for travellers/subscribers (it was
  only hidden for agency roles).
- Lightbox markup no longer ships an empty `src=""`, which made every page
  request itself again as an image.
- New strings added to the es_ES/en_US catalogs and compiled.
- Tests: `suite_dashboard_ui` covers the mobile More sheet, sidebar contrast
  rules, dark mode, header consistency, overview fixture filtering, contracts
  empty state and the lightbox fix.

## [1.39.30] — 2026-12-26

### Security
- Invoice PDFs no longer live in the public uploads tree
  (`wp-content/uploads/YYYY/MM/factura-TAP-....pdf`): they are stored in
  `wp-content/uploads/tap-private/invoices/YYYY/MM/` and streamed only by the
  authenticated handlers (admin `maybe_download_pdf()` and agency
  `agency_pdf()`, both with capability/ownership checks, nonce and `realpath`
  containment). `pdf_url` now stores a private reference
  (`tap-private/invoices/...`), never a URL. The existing public PDFs are
  moved by `TAP_Invoices::migrate_public_pdfs()` (runs automatically in
  bounded batches via `init`, deletes the public copy and rewrites the row).
- Private uploads directory (`tap-private`, used by KYC and invoices) is
  denied at the web server (`location ^~ /wp-content/uploads/tap-private/ {
  deny all; }` in `infra/nginx/site.conf.hbs` and the LocalWP config); the
  `.htaccess` alone did nothing under nginx.
- Reference nginx also denies `xmlrpc.php`, `readme.html`, `license.txt` and
  `wp-config-sample.php`.
- REST responses now carry the same security headers as HTML
  (`X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, CSP) by hooking
  `TAP_Security_Headers::send()` to `rest_api_init`.
- Removed the core users sitemap provider (`/wp-sitemap-users-1.xml`), which
  listed every author login publicly.
- The admin PDF download button now streams the file instead of redirecting
  to a public URL.

### Tests
- `suite_invoices`: asserts private storage, no public URL/leak, admin
  download streaming and the public-to-private migration.
- `suite_features`: asserts `pdf_url` is a private reference and never HTTP.
- `suite_security_hardening`: asserts the REST headers hook, users sitemap
  removal and the nginx private-uploads/xmlrpc denies in the reference config.

## [1.39.29] — 2026-12-26

### Tours
- Fixed the booking total drifting from the final charge: extras and the
  private-tour upgrade were never sent to `tap_calculate_booking_total` nor
  triggered a re-quote, so the "Total" kept ignoring them. The quote request
  now includes the checked extras and both options refresh the total in place.
- Removed the inert duplicate "Servicios extra" accordion (the copy outside the
  booking form did nothing) and styled the real extras selector (`.tap-extras-selector`
  / `.tap-extra-item`): it had no CSS at all and rendered as cramped inline text
  on tours with add-ons. The widget order is now logical: extras and private
  upgrade before insurance, total after them, consent before submit.
- Replaced the remaining inline styles in the booking widget and tour map with
  CSS classes; the "requires waiver" hint is readable in dark mode.
- Removed the duplicated mobile booking CTA in the hero (the fixed bottom bar
  already shows the same price and button).
- Gallery accessibility: thumbnails are a `role="group"` of toggle buttons
  instead of a fake `tablist`, and the lightbox traps Tab focus while open.
- Tour archive: the sort + view toggle no longer wraps onto a second line on
  desktop (`flex: none; flex-wrap: nowrap` above 900px).
- Mobile booking form: the coupon "Aplicar" button is no longer stretched to
  full width (the `.tap-bw-form .tap-btn { width: 100% }` rule crushed the
  coupon input to ~30px); the coupon input now keeps its space.
- Tests: `suite_tour_ops` asserts a single extras selector, the button group,
  the extras styles and the re-quote wiring.

## [1.39.28] — 2026-12-24

### Tours
- The tour availability calendar no longer reloads the page when changing
  months: `TAP_Tour_Availability::calendar_month()` renders a month and the
  new `tap_tour_calendar` AJAX endpoint + `assets/js/tour-calendar.js` swap
  the grid, update the URL with `history.replaceState` and keep day selection
  working (delegated events). The inline day script was removed.
- Calendar/availability markup moved from `single-tap_tour.php` to the shared
  `TAP_Tour_Availability::calendar_month()` (the theme template was still
  calling the old inline renderer).
- Tour page polish: eco badges rendered as pills (were glued together),
  privacy consent checkbox text no longer squeezes into columns, required
  fields only turn red after user interaction (`:user-invalid` instead of
  `:invalid`), sticky booking widget scrolls internally when taller than the
  viewport.
- Regenerated the `tap-cover-*.jpg` placeholder covers with wrapped, fitted
  titles (`tools/regenerate-covers.php`); long titles were clipped.
- Tests: `suite_tour_ops` covers `calendar_month()` and the AJAX endpoint.
- Faster tour page: the map Leaflet bundle (~180 KB JS + CSS) is now loaded
  only when the meeting-point map becomes visible (it used to load eagerly on
  every tour), and the tour booking, quote, mobile CTA and reviews scripts
  moved from inline `<script>` blocks to `tour-detail.js` and
  `service-reviews.js` (cacheable; tour HTML 116 KB → 96 KB).
- Modern tour detail UI: rounded hero with pill meta, accent bars on section
  titles, fact chips, check-mark highlights, timeline itinerary cards,
  inclusion cards, restyled booking widget header, insurance plans as cards
  (they were forced uppercase by the generic widget label rule), SVG heart
  favourite button, consistent dark mode and mobile paddings.
- Tour hero gallery actually works now: the thumbnails and counter/arrows
  were inert (no JS ever bound them). Thumbs switch the main image, arrows
  cycle, a counter shows the position and clicking the image (or the zoom
  button) opens a lightbox with keyboard support; tours with a single image
  show no controls.
- Insurance selector markup no longer uses inline styles.
- Theme version 2.0.59.

## [1.39.27] — 2026-12-22

### Admin
- Secret fields (PayPal/Onvo/webhook/VAPID) show a "Configurada / No
  configurada" pill: they always render empty by design, which looked like
  the form was not saving.
- Decimal inputs across the admin accept comma decimals ("12,5" → "12.5"),
  including the discounts screen; the discounts sanitizer accepts commas too.
- Analytics: the monthly revenue bar chart rendered empty (percentage bar
  heights inside an auto-height column); the chart CSS moved to admin.css.
- Admin stat cards (Analytics, Promotions) had no styles, gluing value and
  label together; they now render as proper cards.
- Promotions: the status column shows translated labels instead of raw
  machine values ("pending" → "Pendiente de pago").
- Invoices: translated status labels (Emitida, Anulada, Reembolsada…) in the
  list, the filter and the detail view; the agency view no longer reuses the
  booking labels. `TAP_Labels::invoice_status()` is covered by tests.
- Invoices: "Ver" now opens a dedicated detail view (it used to render below
  the 50-row list, so it looked like nothing happened) with a back link; the
  booking links to its admin page or shows "(reserva eliminada)" using the
  stored snapshot.
- Status vocabularies centralized in `TAP_Labels::status()` and applied to
  subscriptions, affiliates (affiliate/conversion/payout), vehicles, drivers
  and trips: machine values like `in_transit` render as "En ruta".

### Automations
- `tap_admin_alerts_hook` was scheduled daily but had no handler: it now
  sends a daily admin digest (one email per 20h, only when something is
  pending) with open disputes, pending payouts, agencies to approve, reviews
  to moderate, financial issues and pending refunds. Recipient and on/off
  switch live in Settings → Automations.
- `TAP_Dashboard::attention_items()` is the single source for the dashboard
  panel and the digest.
- Daily reconciliation now safely auto-repairs one provable case: a completed
  payout whose paid bookings still say "owed" are flipped to "paid" (recorded
  in the immutable ledger, disable with the `tap_money_auto_repair` option).
  Ambiguous inconsistencies are still only reported.
- System health panel on the dashboard (cron backlog, email failures in 7
  days, reconciliation freshness, stuck outbox events); warnings are also
  included in the daily admin digest.
- Agency quality score (0-100) recomputed daily: rating (40), reliability
  from agency cancellations (30) and responsiveness for stale requests (30).
  Stored per agency and shown as a colored badge in the Agencies table;
  covered by `suite_agency_quality`.
- The platform submenu is grouped by workflow (operations, money, setup,
  catalog) by reordering only: slugs, capabilities and URLs are untouched.
- "Quick controls" panel on the dashboard: run the money reconciliation,
  process the event queue, recompute agency quality and flush the catalog
  cache on demand, each behind a per-action nonce and `manage_options`.

## [1.39.26] — 2026-12-22

### Admin
- Settings screen: the active tab survives saves/refreshes (URL hash +
  sessionStorage), decimal values typed with a comma ("12,5") are accepted,
  percentage/amount fields show their unit, and empty numeric options show
  their real default.
- Sanitizers: Onvo app fee clamped to 0–100, payment hold minimum enforced,
  volume tiers / booking fee accept comma decimals.

## [1.39.25] — 2026-12-18

### Security
- Login guard: the IP bucket is now scoped per username, so a shared
  Cloudflare edge address can no longer lock every visitor out; the global
  per-username lockout (survives IP rotation) is unchanged.
- Login errors are always rewritten to a neutral message (no username
  enumeration), even with the branded screen disabled.
- Lost password: neutral errors (no account-existence leak) and a
  per-identifier throttle (5 requests / 15 min) against reset-email abuse.
- Security headers (HSTS/CSP/etc.) are now also sent on `wp-login.php`
  (`login_init`; `send_headers` never fires there).
- Rate limit: `too_many()` accepts an optional non-IP-scoped key for
  account-scoped budgets.

### UI
- Login: full light/dark mode (pre-paint), theme toggle synced with the site
  preference, dark-safe form/notices/tooltips, 16px mobile inputs,
  safe-area/dvh layout, caps-lock hint, password visibility styling and
  form flow reordered (fields → remember → submit → links).
- Accommodation archive redesigned: hero + quick search, filter card,
  active-filter chips, responsive toolbar, refined cards (valid stretched
  link, favourites outside the anchor) and dark mode.
- New accessible date-range picker (calendar popover, 2 months on desktop,
  bottom sheet on mobile, native inputs as no-JS fallback), polished with
  larger touch targets, range band, arrival/departure footer, arrow-key
  navigation and a mobile drag handle; fixed the popover closing after the
  first date was picked.
- Tour archive redesigned with the same shared listing components (no
  inline styles/scripts, labelled filters, map/list/grid views, chips).
- Shared listing component renamed to `tap-listing-*`; contrast fixes:
  AA text token (`--tap-primary-text`) and AA primary button backgrounds;
  header search input labelled; duplicate `main-content` id removed.

- Help center: 48 public articles (21 viajeros, 15 agencias, 12 FAQ)
  synced from `tools/help-center-content.php`. Installation/setup and
  admin/developer articles were retired (moved to draft by the sync,
  reversible): that material lives in `docs/`. Empty categories are hidden. `docs/USER_GUIDE.md` and
  `docs/AGENCY_GUIDE.md` updated (Onvo/SINPE payments, payouts, disputes,
  referrals, push, onboarding).

### Performance
- Accommodation archive render: 82 → 29 SQL queries (~65% less), ~139 ms
  → ~55-88 ms. Bulk rooms/amenities/ratings, one-query rating stats and no
  live Nominatim geocoding on listings.

## [1.39.24] — 2026-12-17

### Security / hardening (audit priority 3)
- CSP default policy adds `frame-ancestors 'self'` and `form-action 'self'`;
  shipped defaults migrate automatically (`POLICY_VERSION` 3). Custom
  policies are left untouched.
- Launch Check now flags report-only/permissive CSP, disabled HSTS on HTTPS
  and missing real cron (`DISABLE_WP_CRON`).
- Inline asset extraction: theme fonts CSS externalized (was 23 KB inline in
  `header.php`), service-worker cleanup and scroll-to-top moved to `main.js`;
  language/currency selectors, lead form, support search and push subscribe
  moved to `public.js` (no inline scripts/`onchange` there).
- Docs: accurate header/Cloudflare/HostGator HSTS + cron runbook in
  `docs/SEGURIDAD-HEADERS.md` and `docs/PRODUCTION_CHECKLIST.md`.
- Audit priority-1/2 fixes shipped in commits `dfc48e4` and `90dff56`
  (visibility, itinerary, media/legal auth, public pricing, forum, ARCO,
  login lockout, SSRF pinning, webhook amount validation).

## [1.39.0] — 2026-11-30

### Performance
- Public-page profiler (queries, wall time, peak memory) persisted as a bounded
  ring; measured home page before/after: 81 → 31 queries, 1.19 s → 0.24 s.
- One-shot seeds/migrations collapsed behind one versioned flag instead of
  running option checks on every init.
- Landing config cached in memory for the 60+ per-request reads, invalidated on save.
- Post meta primed in bulk for landing card loops (experiences, spots, agencies, posts).
- Approved agency ids resolved in one query for the agency teaser.
- Legal/affiliate stylesheets only enqueued on pages that render those components.

### Added tests
- Extended `suite_performance.php`; 97 suites green.

### Note
- Test-data cleanup remains opt-in and was not executed (needs explicit approval).

## [1.38.2] — 2026-11-30

### Added
- FUNCTIONAL `suite_booking_browser.php`: reproduces exactly the POST a browser
  sends from `[tap_booking_form]` (quote via AJAX, then booking with
  form.serialize() fields: tour_date, tour_slot, slot_id, hidden dates, nonce
  and consent). Verifies total matches the quote and guest data is stored.
- No functional errors found in the browser-style booking path.

### Note
- During this review the local MySQL service was found stopped and was
  restarted; the site and all suites then responded normally.

## [1.38.1] — 2026-11-28

### Added
- FUNCTIONAL `suite_traveler_journey.php`: full simulated traveler on a real
  tour (agency setup, quote, booking via AJAX, legal acceptance, PayPal order
  and capture via AJAX handlers, voucher, cancellation with refund and cleanup).
- Verifies the charged total matches the quote and that a mandatory extra is
  included; no functional errors were found in the end-to-end path.

## [1.38.0] — 2026-11-28

### Changed (agency/tour quality)
- Removed price senior/student, deposit and cutoff fields from the agency
  wizard and metaboxes: they were stored but never used in pricing or payment.
- Capacity is now coherent: overbooking is configurable from the wizard, the
  legacy count applies it, and a slot cannot shrink below its booked seats.
- Wizard progress now has 5 real steps (including Publish) with matching labels;
  the publish preview shows child price, capacity and extras.
- Mandatory extras are enforced server-side in quote and checkout, and shown
  as checked/disabled in the selector.

### Added
- FUNCTIONAL `suite_tour_quality.php`; full suite green.

## [1.37.0] — 2026-11-28

### Changed (request policy)
- Pending `request` bookings no longer hold room inventory, matching the
  existing tour behaviour. Accepting a request re-counts room availability
  under the same per-room lock used at creation, so two simultaneous accepts
  cannot oversell.

### Added
- Read-only endpoint inventory: declares nonce/capability/ownership for every
  sensitive AJAX endpoint, flags undeclared handlers and is wired to the Launch Check.
- Launch Check now surfaces whether orphan cleanup is enabled and how many
  orphan invoices exist, without changing any data.
- FUNCTIONAL `suite_request_policy.php`; 94/94 suites green.

## [1.36.0] — 2026-11-28

### Fixed (algorithm audit)
- Cancellations now release the tour slot only after winning the CAS claim,
  preventing double release on concurrent requests.
- A failed `book_slot()` no longer releases capacity it never took.
- Status writes use compare-and-swap, so stale state changes cannot overwrite
  newer ones.
- The v1.7.0 money backfill now runs after the columns it writes exist.
- Dispute resolution moves the commission through the guarded state machine;
  clawback is applied only after the transition succeeds.
- Displayed discount amounts are scaled to the capped saving.

### Added
- FUNCTIONAL `suite_algorithm_fixes.php`; 93/93 suites green.

## [1.35.0] — 2026-11-27

### Added (UX/performance, phase 4)
- Dashboard performance budget: queries, time and peak memory measured on panel
  requests, with warnings surfaced in the Launch Check.
- Booking actions now update the row optimistically with a toast instead of
  forcing a full page reload; team removal removes the row in place.

### Added tests
- Extended `suite_dashboard_ui.php`; 92/92 suites green.

## [1.34.0] — 2026-11-27

### Added (security and privacy, phase 3)
- KYC identity documents encrypted at rest with AES-256-CBC and a random IV,
  keyed from WordPress salts; bounded migration for legacy files and seamless
  decryption when an operator opens a document.
- IPs in consent logs and ARCO requests stored as salted hashes instead of raw
  addresses, with bounded migration; `ip` columns widened to hold the hash.
- Read-only personal-data inventory with purpose and retention, verified
  against the database and available under the privacy menu.
- FUNCTIONAL `suite_security_privacy.php`; 92/92 suites green.

## [1.33.0] — 2026-11-27

### Added (journey coverage, phase 2)
- Read-only B2B/B2C journey audit: verifies that every linked page exists, is
  published, contains its shortcode (or a resolvable theme template) and that
  the shortcode is registered. Results are included in the Launch Check.
- FUNCTIONAL `suite_journey_audit.php`; 91/91 suites green.

## [1.32.0] — 2026-11-27

### Added (money core, phase 1 complete)
- Centralised guarded state machine (`TAP_Money_State`): every payment and
  commission transition uses compare-and-swap, rejects illegal transitions and
  is idempotent when the state is unchanged.
- Durable event outbox (`tap_event_outbox`) with dedupe keys, bounded retries
  and hourly dispatcher; money-invariant and overpayment events are persisted
  before dispatch and recorded in the audit log.
- Schema, cron schedule, uninstall hook and extended functional tests.

### Added tests
- State transitions, outbox dedupe/dispatch and cron wiring in
  `suite_money_ledger.php`; 90/90 suites green.

## [1.31.0] — 2026-11-27

### Added (money core, phase 1)
- Append-only `tap_money_ledger`: every payment, refund, overpayment, commission
  adjustment and payout writes an immutable audit row with the booking's money
  state at event time.
- Daily `tap_money_reconcile_hook` that verifies financial invariants and
  publishes violations to the financial exceptions page.
- Invariants checked: paid below total, refund above collected, settled
  commission without payout, booking in two pending payouts, refunded with balance.
- FUNCTIONAL `suite_money_ledger.php`; 90/90 suites green.

## [1.30.0] — 2026-11-27

### Added
- Real global search for the command palette: nonce-protected, role-scoped
  AJAX endpoint returning the caller's bookings and listings.
- Mobile table cards with `data-label` for agency operations and traveller bookings.

### Changed
- The traveller dashboard now uses the shared notification component and
  sidebar, removing its duplicate inline widget and script.

### Added tests
- Extended `suite_dashboard_ui.php`; 89/89 suites green.

## [1.29.0] — 2026-11-27

### Added (Agency Command Center)
- Grouped, collapsible agency navigation (Operación / Negocio / Cuenta) with a
  mobile "Más" sheet and remembered group state. Keys and URLs unchanged.
- Agency context bar with plan, approval status and a real notification centre
  (requests, unread chats, disputes, failed refunds, pending subscription).
- Overview redesigned as a command centre: "Requiere tu atención" panel with
  actionable items, quick actions and 7 compact KPIs instead of 11 flat cards.
- Global command palette on Ctrl/Cmd+K for sections, bookings and listings.

### Changed
- Dashboard colours migrated to design tokens (28 non-fallback hex remain) with
  dashboard-scoped dark-mode semantic tokens and full dark-mode component rules.

### Added tests
- Extended `suite_dashboard_ui.php`; 89/89 suites green.

## [1.28.1] — 2026-11-27

### Fixed
- PHPCS violation in the shared pagination helper (inline `else` PHP tag).

## [1.28.0] — 2026-11-27

### Changed (agency dashboard UI/UX)
- Every navigation entry has a distinct icon; the mobile strip keeps the
  active section in view and uses a snap/scroll layout.
- Keyboard focus is visible across the dashboard; bulk results are announced
  with `aria-live`.
- Native `alert`/`confirm`/`prompt` dialogs replaced by an accessible in-page
  modal with keyboard support (Escape/Enter) and a global toast helper.
- Operations and overview no longer use inline styles: shared utility classes,
  windowed pagination with ellipsis and a consistent illustrated empty state.
- Fixed a real markup bug: the chat row used `colspan=9` in a 10-column table.

### Added
- `TAP_Dashboard_UI` shared pagination/empty-state helpers.
- FUNCTIONAL `suite_dashboard_ui.php`; 89/89 suites green.

## [1.27.0] — 2026-11-26

### Changed (pending business decisions applied)
- Losing a dispute on a booking whose commission was already paid now returns
  that commission to the agency as a negative payout credit, recorded once per
  dispute with an audit entry.
- Partial refunds prorate the agency commission proportionally to the retained
  total. The original commission is preserved as evidence and redelivered
  webhook events cannot prorate it twice.

### Added
- Regression tests for clawback and commission proration in
  `suite_finance_safety.php`.

## [1.26.0] — 2026-11-26

### Fixed (financial safety audit, Fase A/C)
- PayPal refunds now use the booking currency, never the language-dependent
  display currency; idempotency keys include that currency.
- `mark_paid` refuses bookings with a partial online capture. New admin-only
  `settle_offline` operation records the receipt and the exact outstanding
  amount before certifying the rest as received.
- Agency and affiliate payout requests take a named MySQL lock and re-read the
  balance inside it. Completing a payout caps it to the balance that still
  exists; cancelling an affiliate payout releases its conversions again.
- Onvo amount mismatches are stored as reviewable exceptions instead of
  retrying the webhook forever. Subscription/promo captures verify the amount
  against the recorded order before activating a paid period.
- PayPal processor fee and net received are captured from the gateway
  breakdown. Checkout/SDK currency no longer follows `?lang=`.
- Refunds issue immutable credit notes on the original invoice, rendered in
  the invoice HTML.
- New read-only admin page "Excepciones financieras" surfaces overpayments,
  mismatches, failed refunds, old partial payments and stale payouts.

### Added
- FUNCTIONAL `suite_finance_safety.php` covering all of the above.

### Deferred decisions
- Dispute clawback of an already-paid commission and proration of commission
  after partial refunds keep their existing behaviour until explicitly decided.

## [1.25.0] — 2026-11-26

### Fixed (money ledger)
- PayPal refund webhooks now accumulate every partial refund instead of
  overwriting the previous one. A ledger of refund ids prevents both duplicate
  redeliveries and cancellation-side refunds from being applied twice.
- Booking-side refunds register their gateway id in the same ledger.
- Overpayments are recorded (`_tap_overpayment` + `tap_payment_overpaid`) instead
  of being silently absorbed, so the surplus can be returned manually.

### Added
- FUNCTIONAL `suite_refund_ledger.php` (two partial refunds, redelivery,
  cumulative close-out and overpayment detection).

## [1.24.1] — 2026-11-26

### Fixed (double-check pass)
- PayPal webhook verification forwards the exact raw bytes (no trimming), as
  the signature is computed over the original payload.
- Experience quotes use the same 50% child-price fallback as booking creation.
- A benign `already_paid` webhook replay (normal AJAX-first flow) no longer
  leaves a misleading capture-error note on a valid booking.
- `suite_map_services` seeds its own geolocated listing and is now independent
  of accumulated test data in long-lived development databases.

## [1.24.0] — 2026-11-26

### Fixed (high impact)
- PayPal webhook verification now sends the raw event as an object with a Bearer
  OAuth token; all webhooks were previously rejected (403) because the event was
  double-encoded and authenticated with Basic credentials.
- Malformed client dates no longer fatal in booking creation/pricing: strict
  parsing happens before `DateTime` and a shared nights helper is used.
- Quote and checkout share one money calculator (`TAP_Booking_Pricing::money_breakdown`);
  accommodation extras and private upgrades are charged exactly as displayed.
- Refund execution is idempotent (local claim + PayPal `PayPal-Request-Id`).
- Webhook captures record and surface `WP_Error` results instead of silently
  acknowledging a failed or partial capture.

### Added
- FUNCTIONAL `suite_price_parity.php` (quote == charge, dates, refund idempotency).
- PayPal suite asserts the exact verification payload and Bearer auth.

## [1.23.1] — 2026-11-26

### Fixed
- Malformed legal placeholder `PLATAFORMAPARA COMPLETAR` in the Spanish
  traveler and agency terms; canonical texts now seed cleanly as new versions.

## [1.22.0] — 2026-11-26

### Fixed (data integrity)
- Unique legal evidence with one-shot dedup; daily orphan reconciliation
  (explicit opt-in); cascading test-data cleanup; legacy `amount_paid` fallback.
- Uninstall enumerates every plugin table and clears all scheduled hooks.
- Removed the contradictory `room_date` key and the `ext-calendar` dependency.

## [1.21.0] — 2026-11-26

### Fixed (stability and money)
- `GET_LOCK` read with `get_var()`; PayPal capture failures propagated.
- Persistent booking idempotency with a UNIQUE key and race-safe replay.
- Webhook event idempotency, resolved-only acknowledgement and refund dedupe.
- Strict date validation; version advances only after successful migrations.
- Legacy money backfills; GDPR erasure cascades to child PII.

## [1.23.0] — 2026-11-26

### Changed (structure and presentability)
- Shared `TAP_Labels`, `TAP_Csv`, `TAP_Service_Types` and `TAP_Service_Types::label()`
  replace duplicated status maps, CSV escaping and service-type lists.
- Orphan pruning is now explicit (opt-in) so historical data is never deleted
  silently; the sandbox cleanup tool performs cascaded pruning.
- Verified badge requires reviewed KYC documents, not just a checkbox.
- Fixed four English leaks in the Spanish UI and localized the search aria label.
- Landing testimonial/gallery sections are styled; agency onboarding checklist
  items are clickable; test-data menu hidden in production.
- FUNCTIONAL `suite_structure.php`.

## [1.20.0] — 2026-11-25

### Added (admin operations)
- Disputes: text/agency filters, full case detail with commission at stake and
  translated resolution outcomes.
- ARCO: case detail with rights, timestamps, handler and note; real JSON data
  export (Ley 8968) with nonce, capability and audit trail; consent log search
  and pagination.
- Campaigns: real eligible-recipient count (consent/opt-out filtered), rendered
  preview and nonce-guarded test send to the operator.
- FUNCTIONAL `suite_admin_ops.php`.

## [1.19.0] — 2026-11-25

### Fixed (agency self-service)
- Tour extras are now full CRUD for the agency (add/edit/delete with price,
  per-person and required flags), guarded by listing ownership and nonce.
- Featured listing picker is paginated instead of stopping at 15.
- Mobile dashboard keeps compact labels under every nav icon.
- FUNCTIONAL `suite_extras_ui.php`.

## [1.18.0] — 2026-11-25

- Agency invoices panel with nonce-scoped PDF streaming.
- Agency reviews inbox with public reply flow guarded by ownership and nonce.
- FUNCTIONAL `suite_agency_documents.php`.

## [1.17.0] — 2026-11-25

### Added (agency operations)
- Operations calendar in the agency panel with month navigation, arrivals and
  departures, voucher links and today's highlight.
- `no_show` booking status and agency action for confirmed bookings from their
  check-in date onward, with audit entry and translated label.
- `no_show` included in stats and admin booking filters.
- FUNCTIONAL `suite_agency_calendar.php` (10 assertions).

## [1.16.0] — 2026-11-25

### Added (real KYC)
- `tap_kyc_documents`: private identity files (JPG/PNG/PDF, 5 MB max, hashed
  filenames, `.htaccess` deny, served only by nonce + capability).
- Agency panel uploads four document types and resubmits after rejection.
- Admin detail reviews each document (approve/reject with reason) with audit
  entries. A rejected document blocks agency approval.
- Rejection emails include the real reason and a panel link; agency banner
  shows it and offers resubmission.
- FUNCTIONAL `suite_kyc_documents.php` (22 assertions).

## [1.15.0] — 2026-11-25
- Admin user and role management: list/filter/search, change plugin roles,
  link/unlink an agency (capability + nonce guarded).

## [1.14.0] — 2026-11-25
- Booking drill-down in wp-admin: guest, money, internal notes, capture/refund
  IDs, line items and activity log. `TAP_Audit_Log::for_booking()`.

## [1.13.0] — 2026-11-25
- Accommodation wizard exposes SEO fields; onboarding availability counts
  agency-linked listings and room inventory.

## [1.12.1] — 2026-11-25
- Informed cancellation dialog (policy + estimated refund); travel insurance
  selectable on the real tour booking widget.

## [1.12.0] — 2026-11-25
- In-admin test-data cleanup with dry-run preview, nonce and WP_DEBUG guard.
- Language suites restore user meta so E2E no longer leaves the admin in English.

## [1.11.0] — 2026-11-25

### Added (agency money operations)
- Agency payout requests for net earnings: gross − platform fee − commission,
  with server-computed amounts, double-pay guard, ownership/nonce checks and
  an admin approval screen (`Travel Platform → Liquidaciones de agencias`).
- Agency finances panel now shows gross, fee, commission, net and available
  balance, request history and real time status.
- FUNCTIONAL `suite_agency_payouts.php` (10 assertions).

## [1.10.0] — 2026-11-25

### Fixed (traveler trust and price truth)
- "Verificada" badge only renders for agencies with `_tap_agency_verified=1`;
  hero claim softened to "Agencias revisadas".
- One price source: `TAP_API::display_price()` (cheapest room for
  accommodations) used by search cards, detail FAQ, REST and SEO JSON-LD.
- Child estimate factor synced with the server (70% tours / 50% experiences).
- Client-side duplicate "Total estimado" removed: only the server quote
  (fee, coupons, referral, extras, private upgrade) is shown.
- Voucher lines use travelers for non-stays and no longer double-count fee or
  insurance; cancellation copy now comes from `TAP_Refunds` (translated).
- Search no longer asks for dates/guests it ignores; cards show rating,
  verified badge and price unit. Legal error flags are visible at checkout.

### Added (ops and agency operations)
- Admin booking list shows payment status, amount paid, outstanding balance
  and failed-refund indicator.
- Launch Check callout on the admin dashboard.
- Platform-wide log viewer (`Registros`) for audit and email delivery history.
- Agency booking inbox shows guest name/email/phone and voucher link.
- Request-to-book can be rejected with a reason and a traveler notification.
- Agency analytics funnel scoped to the agency's own listings and views.
- Legal admin editor: visible HTML textarea, new-version publishing and a hard
  block on signing while placeholders remain.

## [1.9.0] — 2026-11-25

### Added (agency management)
- Full agency detail screen (`wp-admin → Travel Platform → Agencies → Gestionar`):
  KYC, contact, owner and team, commission, listings, paid bookings, payouts,
  legal acceptance status and per-agency audit trail.
- Search and filters by status, verification and active state with result count.
- Edit agency data and KYC, assign/create the owner by email, add/remove staff
  by email, restore trashed agencies.
- All agency actions are nonce-guarded, capability-checked and written to the
  audit log; commission mutation moved from GET to admin-post POST.
- Fixed registry/payout queries that used non-existent columns.
- FUNCTIONAL `suite_agency_management.php` (25 assertions).

## [1.8.1] — 2026-11-25

### Fixed (loyalty panel)
- Agency admins saw the referral/affiliate box twice on
  `/mi-cuenta/?seccion=loyalty`: `agency_personal_loyalty()` rendered
  `[tap_referral_dashboard]` in addition to the copy already inside
  `render_loyalty_panel()`. Removed the duplicate.
- Removed the extra "Invita y gana" heading in the client panel: the shortcode
  already renders its own hero heading.

## [1.8.0] — 2026-11-25

### Added (Ronda D — portal de afiliados)
- Self-service affiliate portal at `[tap_affiliate_portal]` and the "Afiliado"
  tab in `/mi-cuenta/`, shown only to users linked to an affiliate.
- Metrics (clicks, conversions, available, paid), tracking links, conversion
  table, payout history and a payout request form.
- Server-computed payouts from released commissions only: normalized
  `tap_affiliate_payouts` / `tap_affiliate_payout_items` tables, no double
  requests, ownership and nonce checks, admin notify on request.
- Admin settlement section in `Travel Platform → Afiliados` to mark requests
  paid/cancelled with a reference note.
- Affiliate↔user mapping by `user_id` or email; fixed status vocabulary
  (`suspended` instead of `blocked`).
- Dedicated `affiliate.css`.

### Added (tests)
- FUNCTIONAL `suite_affiliate_portal.php` (19 assertions: mapping, stats,
  payout lifecycle, double-pay guard, ownership, rendering and navigation).

## [1.7.2] — 2026-11-24

### Fixed (checkout UX)
- The legal acceptance block no longer dumps four full contracts as an
  unstyled wall of text. It renders as a compact card with collapsible,
  scrollable documents, version/date labels, one consent checkbox per document
  and a clear signer field.
- Dedicated `legal.css`, enqueued on public pages.
- Acceptance handler now requires every current document to be checked, not a
  single global checkbox.

## [1.7.1] — 2026-11-24

### Legal package
- Full contracts in Spanish and English, canonically stored in
  `travel-agency-platform/legal/` (single source of truth):
  traveler terms, agency agreement, cancellation/refund policy and privacy notice.
- Clauses grounded in Costa Rican law: Ley 7472 (consumer + 8-day withdrawal),
  Ley 8454 (electronic consent), Ley 8968/PRODHAB (ARCO), Ley 10946 (e-commerce,
  in force 24/06/2027), Civil Code and tax invoicing.
- `TAP_Legal::seed_defaults()` now publishes a new immutable version whenever the
  canonical file hash changes, invalidating prior acceptances.
- `docs/LEGAL_NOTICE.md` rewritten with lawyer checklist, legal markers to fill
  and outstanding items; `docs/legal/README.md` points to the canonical files.

## [1.7.0] — 2026-11-24

### Money model (contractual)
- The platform fee is now paid by the AGENCY and is never added to the
  traveler's total. Traveler pays service + insurance only.
- Commission is charged on the net service subtotal (discounts applied; no
  platform fee, no insurance premium).
- Insurance premium is frozen on the booking; policy issue reuses that exact
  amount instead of recalculating from an already-inclusive total.
- PayPal partial refunds persist to `refund_amount`/`amount_paid`; agency net
  also excludes insurance; voucher/invoice show truthful lines.
- New booking columns: `commission_base`, `insurance_premium`, `price_breakdown`.
- Currency is always derived from the service on every creation path.

### Digital contracts
- `tap_legal_documents`: versioned, immutable HTML docs with SHA-256.
- `tap_legal_acceptances`: signer name, document version + hash, hashed IP/UA,
  timestamp and emailed receipt. New document version requires re-acceptance.
- Traveler terms gate both payment handlers; agency agreement gates plans.
- `[tap_my_contracts]`, `[tap_legal_doc]`, "Mis contratos" panel and admin
  document manager. Accepted versions frozen into the invoice snapshot.
- Default ES/EN texts for traveler terms, agency agreement, cancellation and
  privacy. **They require legal review before publication** (see
  `docs/LEGAL_NOTICE.md`).

### Added
- FUNCTIONAL `suite_legal.php` (21 assertions) and money-model assertions in
  `suite_booking_money.php`.

## [1.6.22] — 2026-11-24

### Fixed (general bug scan — 4 waves)
**Functional / money**
- Booking forms: JS selectors now match the emitted `_N` ids (forms were
  unusable in the browser); labels/ids suffixed; total uses the configured
  currency symbol.
- Insurance premium is quoted in the live total, not only charged at the end.
- Voucher "Guardar nota" sends the correct nonce and has a `.catch()`.
- Agency employees can operate their own agency's bookings (bulk parity).
- Partial payments are refundable; the refund retry cron covers them.
- Onvo success records `amount_paid` via `record_paid_capture()` (one hook fire).
- Capture currency is validated against the booking currency, not the site's.
- Invoice numbering is collision-safe (numeric order + insert retry); PDFs write
  to one stable path and old copies are removed; invoice lines reconcile
  (subtotal = total − platform fee).

**Privacy / security**
- Shared itineraries no longer expose voter emails/names.
- REST booking endpoints return a client-safe whitelist (no internal notes or
  commission data); `per_page` clamped; currency/service validated on create.
- Waiver signing verifies booking ownership; guests use the verified token/email.
- Guest pay token is bound to the visitor, not global per booking code.
- `[tap_service_detail]` honours agency approval like search/REST.
- Marketing campaigns require consent, honour one-click unsubscribe, and use the
  shared sender (privacy footer + log). New `tap_email_optouts` table.
- `shuttle/join` requires a real paid booking; seats derived from it.
- Q&A forms send a valid nonce on service pages; HTML email content-type check
  uses `method_exists()` correctly.
- Legacy invoices get their billing snapshot backfilled while the booking exists.

**Data / infrastructure**
- Single money basis (`money_where`) across reports; revenue net of refunds.
- Schema drift fixed (guest_name width, room_id/service_date/service_slot indexes).
- Destructive commission backfills are one-shot (guarded marker).
- Payout↔booking links normalized into an indexed table (backfilled from CSV).
- Deactivate clears every scheduled hook; webhook idempotency uses a bounded
  `tap_processed_events` table instead of per-event transients.

**UX**
- Support search, transport CTA and agencies fallback point to real pages.
- Agency profile prices use canonical meta keys; voucher guards null dates.
- Nav `map`/`flag` icons added; duplicate `main-content` id removed.

### Added
- FUNCTIONAL `suite_scan_fixes.php` (47 assertions across the four waves).

## [1.6.21] — 2026-11-24

### Fixed (invoices + PDF)
- Invoices are now self-contained: issue() freezes booking, agency, client,
  service, dates, amounts and currency in a JSON snapshot. Deleting a booking
  or listing no longer empties an invoice.
- Invoice detail view rebuilt: billing details, service detail, line items,
  subtotal, highlighted total, currency from the invoice (not the site), and
  an explicit notice when the original booking data is unavailable (invoice
  969 and the other legacy test rows).
- Styled dependency-free PDF: brand band, bold headings, rules, two-column
  detail rows, amount table and footer (Helvetica + WinAnsiEncoding).
- Print button now prints only the invoice: dedicated CSS hides wp-admin chrome.
- The list's PDF button regenerates the current layout on every click, so old
  minimal PDFs are never served again.
- Settings subpages with hyphenated slugs now get the plugin admin CSS.

### Added
- FUNCTIONAL `suite_invoices.php` (snapshot survival, HTML/PDF completeness,
  styling, currency and print isolation).

## [1.6.20] — 2026-11-24

### Fixed (full admin control)
- All admin tables are now paginated (commissions, payouts, disputes,
  subscriptions, promotions, waitlist, shuttle, insurance, vehicles, trips,
  campaigns) — no hidden 50/100/200-row caps.
- Invoices: search by number/booking, status filter and clear link; pager keeps
  filters via `add_query_arg()`.
- Transport admin shows every vehicle/trip instead of hiding them behind an
  agency-zero scope.
- Campaign scheduling handler is reachable from the list; duplicate landing
  menu method removed.
- Remaining admin headings translated ("Listado de destacados", "Constructor
  de página de inicio", "Verificación de lanzamiento", "Comisiones").

### Added
- Extend `suite_admin_screens.php` with search, pagination and translation
  assertions.

## [1.6.19] — 2026-11-23

### Fixed (deep admin audit)
- Invoices: paginated (50/page) instead of showing only 100 of 932; PDF-less
  rows offer a nonce-guarded "Generar PDF" action; print button no longer
  stripped by KSES; numbering ordered by invoice number.
- Launch Check now appears in the admin menu (it registered before its parent).
- Dashboard "Agencias" KPI no longer raises an undefined-key warning.
- Entire admin is now Spanish (the locale filter was excluding wp-admin).
- Analytics CSV export moved to admin_init so headers are sent in time.
- Reviews from deleted users remain visible (LEFT JOIN) and the page has its
  own capability check.
- Per-booking commission settlement modal has a working trigger and uses the
  configured currency.
- Plugin CSS also loads on hyphenated settings subpages.

### Added
- FUNCTIONAL `suite_admin_screens.php` covering the admin screens.

## [1.6.18] — 2026-11-23

### Added (traveler flow)
- Required waivers are rendered on checkout and actually enforced: both
  PayPal and Onvo payment handlers reject unsigned bookings.
- Configured SINPE Móvil and bank-transfer methods are now offered at checkout
  with their real instructions, instead of leaving the traveler with no option.

### Added (tests)
- Extend `suite_booking_money.php` with waiver and offline-payment assertions.

## [1.6.17] — 2026-11-23

### Changed (search and traveler UX)
- Search results are no longer hard-capped at 140: the full matching set is
  counted, sorted and paginated with real page links.
- Archive search boxes now filter the shortcode grid; archive listings honour
  the `is_active` flag.
- Autocomplete suggestions respect agency approval.
- Hold timer uses the configured `tap_payment_hold_minutes` and an explicit
  timezone instead of a fixed 30 minutes in browser-local time.
- Accessibility: unique autocomplete listbox ids and accessible names on
  carousel links.

### Added
- Extend `suite_discovery.php` with archive-search and wiring assertions.

## [1.6.16] — 2026-11-23

### Fixed (money-critical, traveler flow)
- Onvo: session/intent now recorded at checkout creation and the webhook
  resolves bookings via intent metadata; successful card/SINPE charges can no
  longer leave a booking unpaid.
- Onvo reconciliation compares against the amount actually charged, so partial
  payments and retries confirm correctly.
- Tour slot prices are passed through to booking creation; the charged total
  now matches the displayed price.
- Coupon discount uses one shared capped calculator in quote and creation.
- PayPal SDK initialises in the booking's currency, not the display currency.
- Booking forms have unique IDs per instance and render guest contact fields;
  every form on a listing page now submits correctly.
- Travel insurance premium is charged and the policy issued with the booking.
- Voucher line items no longer double-count the booking fee.

### Fixed (discovery)
- Public REST agency directory includes legacy approved agencies without the
  ACTIVE_META row (17 of 21 were hidden).
- Map cache purges on approval/rejection; Leaflet CSS loads before the
  shortcode renders; featured cards honour promotion expiry.

### Added
- FUNCTIONAL `suite_booking_money.php` and `suite_discovery.php`.

## [1.6.15] — 2026-11-23

### Fixed (admin settings and UI)
- `tap_unpaid_alert_days` now has a form field; it was being wiped to 0 on
  every settings save.
- Email-campaign admin-post callbacks pointed at a nonexistent class; they now
  use `TAP_Email_Campaigns`.
- Waiver form now targets `admin-post.php`; signups are actually recorded.
- Newsletter forms now have a real handler with nonce and honeypot, and show a
  confirmation message.
- `options.php` save capability aligned with the custom page capability.
- All five settings pages now print `settings_errors()` feedback.
- Secrets (PayPal, Onvo, VAPID) are no longer echoed into the form; an empty
  value keeps the stored secret.
- Affiliate code/status and scheduled campaigns are saved correctly.
- Failed-payout reason field wired; dispute errors render as errors.
- Admin CSS: removed broken heredoc leftovers and global WordPress selectors;
  scoped to TAP components with design tokens and real WP dark-mode support.

### Added
- FUNCTIONAL `suite_settings.php` (30+ assertions) covering option coverage,
  round-trips, capability filters, secret handling and the fixed submit paths.

## Seguridad de entorno — 2026-11-23

Sin cambio de versión (solo documentación y tests):

- `docs/INSTALLATION.md` y `SECURITY.md` documentan las versiones parcheadas
  de PHP por rama (8.2.35 / 8.3.36 / 8.4.27 / 8.5.12) frente a
  CVE-2026-109618 y CVE-2026-109619.
- `suite_security.php` verifica funcionalmente el guard de versiones.
- Launch Check incluye el PHP vulnerable como bloqueador de publicación.
- El entorno local se cambió a PHP-FPM 8.5.12 (parcheado); el aviso del admin
  desaparece y `TAP_Requirements::is_php_patched()` devuelve `true`.

## [1.6.14] — 2026-11-23

### Added
- Invoice PDFs generated without external dependencies (`TAP_Simple_PDF`):
  `issue()` stores `pdf_url` and the admin invoices table offers a download
  link. No new Composer dependency.

### Added (tests)
- PDF structure and invoice `pdf_url` assertions in `suite_features.php`.

## [1.6.13] — 2026-11-23

### Added
- `llms.txt` endpoint (`/llms.txt`, HTTP 200) with the site identity, main
  public pages and published services for AI crawlers.
- Configurable daily admin alert (`tap_unpaid_alert_days`, default 3) for
  bookings still unpaid past the threshold.
- "Group" pricing rule type (minimum travelers) wired into the booking quote.

### Changed (tests)
- Converted the security suite's behavioral guards (msgid stability, booking
  and CSP rate limits, referral unique index) from source-string checks to
  real functional assertions.
- FUNCTIONAL `suite_features.php` for the three new features.

## [1.6.12] — 2026-11-22

### Changed (listing management, third pass)
- Agency uploader can now pick images from the agency media library, edit alt
  text, reorder by dragging and delete files — with ownership checks on every
  write (new AJAX actions: library/update/delete).
- Listing field validation is shared: wp-admin now rejects the same invalid
  prices and coordinates the agency editor rejects, with an admin notice.
- `tap_experience` is now registered in the taxonomy object types and has the
  agency column in wp-admin.

### Added
- FUNCTIONAL `suite_media.php` covering library listing, ownership, alt text,
  deletion, the shared validator and the uploader wiring.

## [1.6.11] — 2026-11-22

### Changed (listing management, second pass)
- Admin list tables now have bulk "Publicar seleccionados" / "Despublicar
  seleccionados" actions with a confirmation notice.
- Admin save no longer allows changing listing ownership without
  `tap_manage_agencies`; existing ownership is preserved.
- Tour wizard validates the hidden destination picker, so a tour cannot be
  published without a destination (and become undiscoverable).
- Schedule generator reports the real slot total and the UI shows
  "Mostrando X de N" when the list is truncated.
- Admin reviews list paginates (50 per page) instead of silently stopping at 100.

### Added
- Functional assertions in `suite_listings.php` for the bulk actions, reviews
  pagination and the data-integrity guards.

## [1.6.10] — 2026-11-22

### Changed (listing management)
- wp-admin publish/unpublish now syncs the per-type `_is_active` flag the
  public archive filters on; publishing no longer hides the listing.
- Dashboard "active services" count now uses every service type (including
  equipment) and the active flag, with the cache cleared on status changes.
- Publish/unpublish messages name the actual service type (Tour, Barco, etc.).
- New generic-editor listings explain that publishing happens after saving.
- Draft/pending listings use a preview link for "Ver" instead of a dead URL.
- Accommodation progress no longer counts an optional calendar step as pending.
- Admin tour wizard exposes all 58 registered fields via a catch-all panel.
- Admin agency column resolves titles from one cached query (no N+1).
- Agency listing index is paginated (24 per page) instead of capped at 50.
- Agency uploader keeps Media Library ids and pasted URLs together; the server
  merges both gallery sources instead of dropping one.
- Publish button saves the current wizard step before toggling, and the
  unsaved-changes guard is now a real `beforeunload` prompt.
- Agency registry notice reflects the daily/cron sync.

### Added
- FUNCTIONAL `suite_listings.php` covering all of the above.

## Tests (Ronda B) — 2026-11-22

Sin cambios de código en producción; solo cobertura funcional nueva:

- `suite_privacy.php`: exporter/eraser callbacks, export with all four data
  groups, erase with anonymized bookings and deleted transient PII.
- `suite_i18n.php`: both `.mo` catalogs load, 4.200+ entries, zero empty
  translations, high-traffic msgids and plural forms.
- `suite_coupons.php`: coupon CRUD, percent/fixed math, max uses, expiry,
  minimum amount, uppercase codes and discount-tier CSV round-trip.
- `suite_rest.php`: auth gate and favorites helpers for anonymous/owned data.
- `suite_emails.php`: table-driven verification of 10 additional notification
  hooks (approvals, onboarding, subscriptions, promos, refunds).
- `suite_agency_panel.php`: converted the 90% source-string guards into real
  renders of finances/disputes/onboarding/signup; only redirect targets remain
  as source guards.

## [Tema 2.0.53] — 2026-11-22

### Changed (login UX)
- Credential errors now show a friendly Spanish message with a direct
  password-reset link instead of the terse core text.
- Added contextual links inside the login form: agency signup and help center
  (only when those pages exist).
- Username field is focused on load and the submit button shows an
  "Ingresando…" loading state with double-submit protection.
- Improved keyboard focus visibility and CTA styling on the branded login.

### Added
- FUNCTIONAL `suite_login_ui.php` covering the login filters, CTA rendering,
  branding classes and the JS/CSS enhancements.

## [1.6.9] — 2026-11-22

### Fixed (features)
- `[tap_help_article]` was registered with a callback that did not exist: the
  shortcode now renders an article by `id` or `slug`, honours hidden support
  categories and shows a translated empty state.

### Security
- CSV exports neutralize formula-leading cells (`=`, `+`, `@`, `-` + text) to
  prevent spreadsheet injection.

### Added (tests)
- FUNCTIONAL `suite_money_security.php`: Onvo webhook HMAC (valid/tampered/
  stale/wrong secret/missing parts), PayPal verification FAILURE path, active
  gateway resolution, capture idempotency (no double spend), CSV injection,
  and promo/subscription expiry via the cron entry points, plus cancellation
  policy, paid-amount math and booking-ownership guards.

## [1.6.8] — 2026-11-22

### Changed (admin language and mobile)
- Agency back-office JS messages are now Spanish (`Error de red`, `Listo`).
- Admin review/moderation delete confirmations are translated.
- "Booking fees" and "Features" table headers and all UI `N/A` fallbacks are
  now translated (the REST payload keeps `N/A` as data).
- Pricing dialog has a 640px breakpoint: no fixed 420px minimum, adapted day
  cells and stacked date fields.
- Onboarding tooltip is clamped to the viewport and docks to the bottom on
  small screens.

### Added
- Functional assertions for the Spanish strings and mobile CSS in
  `suite_performance.php`.

## [1.6.7] — 2026-11-22

### Changed (admin performance)
- Agencies admin page no longer performs 11 writes on a plain GET: the full
  registry reconciliation moved to a daily cron and still runs after mutations.
- Chart.js is registered once in the footer; the agency finances/overview
  panels no longer inject duplicate raw `<script src>` tags or run their
  initializers before the library exists.
- Email log now has a configurable retention window (default 60 days) with a
  batched daily cleanup and a `sent_at` index.
- Map transients are purged on cache invalidation and daily, instead of being
  stranded on every version bump. Fixed the no-op prefix delete in uninstall.
- Cohort retention uses one grouped query instead of up to 31.
- Rating stats are primed in one query before the itinerary sort/render, the
  rating-sorted search, the favorites grid and the map (previous worst case
  was thousands of queries on a cold cache).
- Agency overview uses one grouped posts query + one meta query instead of 14
  `get_posts(-1)` calls and a per-listing meta loop.

### Added
- FUNCTIONAL `suite_performance.php` covering the GET-write regression,
  Chart.js footer registration, log retention, transient purge, cohort shape
  and rating priming.

## [1.6.6] — 2026-11-22

### Added
- FUNCTIONAL regression suite `suite_admin_audit.php`: real function calls, DB
  rows and rendered HTML cover paid+active money basis, public REST privacy,
  employee promo gate, SSRF-safe sideload, booking-detail link, dead-code
  removal and the finance empty state.

### Changed (pre-launch admin audit, blocks 1-3)
- SECURITY: paid promotions now require the agency admin via the same
  `plan_contractor()` gate used for plan purchases; employees can no longer
  create or pay a promo.
- SECURITY: removed the agency `commission` field from the public
  `GET /tap/v1/agencies` REST response.
- SECURITY: agency image sideload now uses an IP-pinned, no-redirect fetcher
  (`TAP_ICal_Import::fetch_binary()`) that blocks DNS-rebind SSRF.
- SECURITY: `ajax_agency_booking()` now checks capability plus booking ownership
  explicitly; `update_booking_status()` uses the canonical agency-role helpers.
- Fixed the availability-calendar booking links: they pointed to an
  unregistered `admin.php?page=tap-booking-detail` page; they now link to the
  real front-end `/booking-detail/?code=` destination.
- Removed dead payout code (`TAP_Payouts::request/statuses/sources`,
  `payout_method_label`, `payout_requested`) and the unused
  `tap_upload_review_image` AJAX action.
- Agency Finances now shows an "Estado de liquidaciones" section with a helpful
  empty state instead of three zeroed cards with no explanation.
- Unified every agency-panel money figure to ONE basis: `agency_id`,
  `payment_status = 'paid'` and `status NOT IN ('cancelled','refunded')`.
  This covers `TAP_Booking_Stats::get_booking_stats()`, both dashboard charts,
  `TAP_Analytics::agency_stats()` and the agencies dashboard aggregate. Status
  counters still include all states.
- CI now also runs on pushes/PRs to `master` (the repository default branch),
  so the default branch gets green checks instead of stale failing runs.
- Made the volume-incentive E2E test deterministic by using a throwaway agency
  instead of a shared one whose pre-existing paid bookings could skew tiers.

## [1.6.5] — 2026-11-21

### Changed (quality)
- Replaced source-string assertions with FUNCTIONAL E2E tests: options.php
  group save round-trip (saving Privacy no longer wipes Settings) and both
  accepted nonces with real wp_create_nonce round-trips (including rejection
  of another user's nonce).
- Launch Check also reports when no payment gateway is ready.
- SECURITY.md supported version updated to 1.6.x; SEO plan banners corrected
  (Yoast guard already implemented; only llms.txt remains).

## [1.6.4] — 2026-11-21

### Fixed (admin settings)
- CRITICAL: Privacy page no longer wipes all plugin settings on save. It had
  shared the `tap_settings` options group, so core options.php nulled every
  option absent from the privacy form (commission, volume tiers, gateways…).
  It now uses its own `tap_privacy_group`.
- Removed orphan `tap_payment_methods` registration (never rendered/read).
- Public AJAX actions (currency, Q&A submit/answer, push subscribe) now accept
  both public `tap_nonce` and dashboard `tap_front_dash_nonce`; they were
  failing silently on public pages due to a nonce mismatch.
- Removed stale JS posting to the deleted agency payout endpoint.
- Unified `tap_auto_payment_reminders` default to '0' in UI and cron.
- Settings checkboxes now have hidden value="0" fallbacks.
- `tools/ajax-nonce-check.php` now follows delegated nonce helpers instead of
  just detecting any nonce call in the handler body.

## [1.6.3] — 2026-11-21

### Added
- Volume incentive tiers are now configurable in `Travel Platform → Ajustes → General`: thresholds (11/31 bookings), discounts (1/2 points) and minimum-rate floor (50% of base). No code edits needed to tune the incentive. Existing installs keep the current behavior via option defaults.

## [1.6.2] — 2026-11-20

### Changed (comisiones)
- Volume tiers are now a sustainable incentive: agencies with 11-30 paid
  bookings/month pay 1 point LESS commission, and 31+ pay 2 points LESS (was
  the opposite). A floor of 50% of the negotiated base protects the platform
  margin (e.g. base 15% -> 14% / 13%, never below 7.5%).
- Added tier regression tests in suite_bookings.php.

## [1.6.1] — 2026-11-20

### Changed (finanzas de agencia)
- `commission_amount` se presenta correctamente como la comisión que la agencia paga a la plataforma (no como su ingreso).
- Finanzas muestra la comisión como información + nota de que las transferencias se coordinan con el administrador; se eliminó el formulario e historial de "Solicitar liquidación" del panel de agencia.
- El "Neto para ti" del Resumen sigue siendo la cifra de ingreso de la agencia.

### Removed
- AJAX `tap_dash_agency_payout` y su JS asociado (el backend de liquidaciones sigue disponible solo para el administrador).

## [1.6.0] — 2026-11-20

### Fixed (panel de agencias)
- Failed payout state now shows the payout request form instead of a dead-end notice.
- Onboarding tour: posts the correct `tapDash` nonce and targets the real "Nuevo" link; it no longer reappears on every load.
- Session expiry redirects to `wp_login_url()` instead of the nonexistent `/login/`.
- Signup copy shows the configured commission (was hardcoded 10% while the install uses 15%).
- Raw payout methods (`bank_transfer`, …) and audit codes (`booking_confirmed`, …) now render as human labels.
- The Finanzas "En disputa" metric is actionable: new `Disputas` section in nav/routing.
- Dual-role agency users (admin + employee) are treated as admins consistently in nav and section guards.

### Added
- `tests/suite_agency_panel.php` (60 E2E suites total) covering all of the above.

### Deferred (needs a business decision, documented in financial-logic-analysis.md)
- Commission sign convention (platform cut vs agency receivable) and cross-section number reconciliation.

## [1.5.99 / Theme 2.0.52] — 2026-11-20

### Fixed (viajero)
- Reservas canceladas/reembolsadas ya no muestran botones de pago; muestran CTA para buscar otras experiencias.
- El servidor now expira el hold de pago (is_payable) en lugar de depender solo del JS.
- `referral_code` se envía en la creación de reserva (antes el descuento mostrado no se aplicaba).
- Voucher: mensajes claros con formulario reutilizable para código/correo equivocados; titular de invitado correcto (no "N/A").
- QR de terceros desactivado por defecto (filtro `tap_voucher_show_external_qr`); código copiable localmente.
- Aviso honesto cuando la búsqueda recibe fechas/huéspedes (se confirman con la agencia).
- La reseña del email de review incluye `tap_review_id` y se asocia al booking correcto.

### Added (lanzamiento)
- `TAP_Launch_Check`: página admin que detecta URLs localhost, email dev, falta de HTTPS/SMTP, entorno local.
- Redes sociales del footer configurables desde el Customizer (sin enlaces `href="#"`).
- Analytics opcional de Plausible (sin cookies) configurable en Customizer.
- Email de rechazo de agencia con texto correcto y `mailto:soporte@visitnuevoarenal.com`.

## [1.5.98] — 2026-11-19

### Fixed
- **Yoast coexistence**: `TAP_SEO` detects `WPSEO_VERSION` and suppresses duplicate meta/canonical/OG/title/robots output; service/spot/help JSON-LD now emits on its own hook so structured data is never lost.
- **FAQ schema** only emitted when the visible FAQ accordion is actually rendered (builder section + theme toggle).
- **Rating batch query** scoped with `WHERE ... IN (...)` (no full scan) while keeping one query and per-request zero cache.
- **Payment reminder cursors**: the fast (10-min) job uses `pay_fast`, avoiding clobbering the legacy daily cursor; the sent-log stays shared to prevent duplicate emails.
- **Mail sender**: default From is now `soporte@visitnuevoarenal.com` (no more `.local`); optional SMTP via `TAP_SMTP_*` constants.

### Added
- 59 E2E suites (reactivated `suite_agency_team`) plus coverage for presets, section visibility, image credits and spot/help SEO.

## [1.5.97 / Theme 2.0.52] — 2026-11-19

### Added
- **Destinations map conversion**: booking/quote CTAs, itinerary "add", shareable URL state, copy-link button, diacritic-insensitive search synced to markers, mobile bottom sheet and dark-mode fixes.
- **Verified destination content**: 31 spots with SINAC/UNESCO-corrected data, official-source links and stable fee text; `tap_help` articles included.
- **Creative Commons imagery**: 31/31 spots with locally hosted CC0/PD/CC BY(-SA) photos, TASL attribution on each ficha/map modal and a `/creditos-imagenes` page.
- **Low-code Landing Builder**: existing settings now actually drive the home page; editable copy for all sections + FAQ; presets, JSON import/export and per-section audience/device visibility.
- **Security**: XML-RPC disabled, user enumeration blocked, anti-spam guards on chat/Q&A/itinerary, SSRF/IDOR/XSS fixes (P1/P2/P3), env-guarded production constants.

### Changed
- **Typography**: self-hosted Inter for headings, Plus Jakarta Sans body; the Customizer typography controls now work (priority + escaping fixed) and all offered fonts are bundled locally.
- **Performance**: hero video defers via IntersectionObserver (never on mobile/Save-Data), 28 queries/request removed, ratings batched (12→1), `srcset` on all cards, bounded post fetches.
- **SEO**: `TouristAttraction` schema for spots and `Article` for help pages, false hreflang tags removed, single `Sitemap:` line in robots.txt.
- **Booking recovery**: dedicated 10-min reminder hook within the payment hold, resume link with guest email.
- **nginx hardening**: `server_tokens off`, 64 MB body limit, PHP rate limiting, 30-day immutable assets (reference templates in `infra/nginx/`).

### Fixed
- Support email typo (`travelagencypatform.com` → `soporte@visitnuevoarenal.com`), transaction mail error logging and sender domain.
- Test fixtures no longer render on the home page; dead landing-builder renderer left untouched but documented.

## [Theme 2.0.30] — 2026-11-09

### Fixed
- **Mobile drawer**: prevented flexbox from shrinking the search field, language row and nav items, so the search bar keeps its 52px height, the close button stays fully visible and the drawer scrolls instead of clipping controls.

## [Theme 2.0.29] — 2026-11-09

### Changed
- **Mobile public redesign**: full-screen navigation drawer with integrated service search, language switcher and labeled actions; compact header, hero and search grid; responsive landing cards, destination chips, page headers, post layout, booking forms, agency profile and itinerary wizard.
- **Search results**: collapsible filters with active-filter count and container padding on mobile; results page content is now wrapped in the theme container.
- **Mobile detail pages**: the accommodation title/meta now precedes the booking widget, and the tour page keeps its sticky booking bar without the install prompt overlapping it.
- **PWA install prompt**: dismissal is remembered in `localStorage`; the bar is hidden while the mobile menu is open and on pages with a sticky booking bar.
- **Dark mode**: the theme toggle shows the correct sun/moon icon and the mobile drawer inherits dark surfaces.
- Theme version bumped to `2.0.29` for asset cache-busting.

---

## [1.5.65] — 2026-11-09

### Fixed
- **Fonts**: `public.css` (plugin) had an `@import` of Google Fonts (Inter + Playfair Display) at the top, which was loading competing fonts on every page and overriding the self-hosted Fraunces + Plus Jakarta Sans. Removed the import. Now only the self-hosted fonts are used.

---

## [1.5.63] — 2026-11-08

### Fixed
- **Dark mode (comprehensive)**: converted 74 hardcoded `#fff` backgrounds in public.css to `var(--tap-surface)`, replaced hardcoded dark text colors with adaptive vars, fixed `--tap-surface-muted` override, fixed archive.php search input and blog comment form. All public components now adapt to dark mode.

---

## [1.5.62] — 2026-11-08

### Changed
- **Itinerary builder (`/armar-mi-viaje/`)**: upgraded from 3-step to 5-step wizard with educational tips per step (interests, destinations, dates, budget/types, travelers). Added date pickers and traveler count. All components fully themed for dark mode.

---

## [1.5.59] — 2026-11-08

### Changed
- **Itinerary builder (`/armar-mi-viaje/`)**: redesigned from 3-step wizard to a 2-column layout (filters + results, cart sidebar). Added toast feedback on add/remove, persisted cart in localStorage, full dark-mode support for all itinerary components.

### Fixed
- Itinerary components had hardcoded `#fff` backgrounds causing invisible text in dark mode.

---

## [1.5.58] — 2026-11-08

### Fixed
- **Landing dark mode**: cards, search filters, inputs and surfaces in `public.css` stayed white with light text, making text invisible in dark mode. They now adapt to `--tap-surface` / `--tap-surface-2`.
- **Landing hero dark mode**: wave separator fill now matches the stats section background, eliminating the visible seam.
- **FAQ dark mode**: FAQ items and links now adapt to dark surfaces.

---

## [1.5.57] — 2026-11-08

### Fixed
- **Landing hero search form** pointed to `/resultados-de-busqueda/` (404); it now targets the canonical `/search-results/` page.
- **Search results filter form** used the full (messy) current URL as its action, duplicating query params on every submit; it now posts to a clean `/search-results/` URL and preserves the active filters.
- **Landing hero search autocomplete** was clipped by the hero's `overflow: hidden`, so suggestions appeared behind the hero and were cut off; the hero now allows the dropdown to overflow.
- **Landing Page Builder order and toggles** were ignored by the front-end: `front-page.php` only honoured `enabled`. All 16 sections are now buffered and printed in builder order, and each toggle controls only its own section.
- **Destinations** was nested under the "Datos de Costa Rica" toggle and **blog pillars** under the "Blog" toggle; both are now independent sections.
- **Interests chips** were controlled by the legacy `categories` type; the section now uses `interests`.

### Changed
- Landing config **v3 migration** canonicalizes section order, aliases `categories` → `interests`, preserves `enabled`/`settings`, adds missing sections and drops types the landing cannot render (`newsletter`, `video`, `text`, `gallery`).
- `promoted` (tours destacados), `referrals` and `agencies_cta` are now first-class builder section types.
- Saving the builder deduplicates section types and keeps a single copy of each.
- Plugin version bumped to `1.5.57` (header + `TAP_VERSION` + README).

---

## [1.5.56] — 2026-11-08

### Added
- **Login brute-force guard** (`TAP_Login_Guard`): per-username (5) and per-IP (20) failed-attempt limits over 15 minutes, with automatic reset on successful login.
- **Referral anti-fraud**: browser fingerprint stored on referral clicks/bookings; three different invitees booking from the same fingerprint within 24h flags the rows as suspicious (never auto-rejects).
- **Manual referral approval**: configurable point threshold (`tap_referral_manual_threshold`, default 500) and a “Pendientes de revisión” queue in Referidos – Reportes with approve/reject actions.
- **CSP monitoring**: daily counter (`tap_csp_report_stats`) and rate limit on the unauthenticated `/tap/v1/csp-report` endpoint (60/min per IP).

### Changed
- iCal import resolves the feed host once and pins the validated IP with `CURLOPT_RESOLVE`, closing the DNS-rebinding (SSRF TOCTOU) window.
- CSP default policy adds `manifest-src 'self'`; existing installs are migrated automatically.
- CSP report endpoint validates `Content-Type` and answers `415` for unexpected payloads.

### Fixed
- Booking admin calendar view ignored `?view=calendar` and was unreachable.
- Referral agency approval read `get_post_meta()` with a string `$single` argument.
- Dead/unreachable branches in tour availability, voucher lookup and destination page creation (PHPStan level 5).

---

## [Unreleased] — 2026-11-05

### Added
- **Referidos B2C**: programa completo (código, descuento, puntos, niveles, QR, dashboard, reportes, anti-fraude, leaderboard).
- **Push notifications**: suscripción, eventos (booking, pago, chat), recordatorio 24h, preferencias granulares.
- **Email templates**: editor CRUD en admin con variables y log.
- **Afiliados externos**: piloto con tablas, CRUD admin, tracking, comisiones.
- **Analytics**: cohortes de retención, UTM tracking, dashboard financiero con gráficos y proyección.
- **Admin**: acciones masivas, vista de calendario, notas internas, exportación PDF, alertas automáticas, tabs en settings.
- **Onboarding**: checklist persistente, email drip (día 1, 3, 7), tour guiado interactivo.
- **UX**: calendario interactivo, widget mobile sticky, microinteracciones, empty states, nav moderno.
- **Monetización**: comisiones escalonadas, featured listings (badge + ordenamiento + carrusel home), upsells (extras + privado).
- **Seguridad**: headers HSTS/CSP configurables, report-uri, rate limiting, anti-fraude.
- **Internacionalización**: Polylang integrado, moneda por idioma, hreflang, selector de idioma.
- **Favoritos compartibles**: lista compartible via URL.
- **Itinerario**: rediseño moderno (hero, timeline, cards, copiar enlace).
- **Landing page**: secciones de referidos y agencias, CTA en hero.
- **PWA**: manifest, service worker, offline fallback, install prompt.

### Changed
- Tour wizard: refactor URL-based con navegación client-side.
- Ficha de tour: rediseño profesional (hero, galería, breadcrumb).
- Admin settings: unificado en tabs.
- Booking list: vista de calendario + acciones masivas.

### Fixed
- SQL operator-precedence en `book_slot()`.
- `upload_review_image` sin validación MIME/tamaño.
- Submenu de Travel Platform (Email templates y Afiliados eran primeros).
- Nav bar roto por Polylang (restaurado).
- `get_agency_commission` con tiered bonuses.
- `subscribe()` devolvía ID stale.
- 5 suites E2E pre-existentes (equipment, payments, permissions, seo, tour_catalog).

### Security
- Headers de seguridad (HSTS, CSP, nosniff, frame-options, referrer-policy).
- Rate limiting en booking, search, referral clicks.
- Anti-self-referral (usuario y guest email).
- Idempotencia en referral conversions (unique key).
- Cookie segura (HttpOnly, Secure, SameSite).
- Upload validation (MIME real, tamaño, ownership).
- CSP report-uri + endpoint de reportes.

## [Unreleased] — 2026-10-28

### Added

- **Panel admin "Herramientas de mercado"** (`tap-market`): waitlist filtrable, grupos de shuttle, importador iCal con protección SSRF, y tabla de pólizas de seguro emitidas.
- **Moderación unificada**: la cola ahora incluye reseñas, leads, posts del foro y preguntas Q&A, con acciones approve/block/delete para todos los tipos.
- **Editor de Destinos optimizado**: de 2.3 MB a 159 KB de HTML (datalist compartido), soporta ~120 términos sin degradación.
- **Documentación de headers de seguridad** (`docs/SEGURIDAD-HEADERS.md`): Apache, Nginx y Cloudflare.
- **Plan de mejoras de seguridad** (`docs/PLAN-MEJORAS-SEGURIDAD.md`): 5 fases, todas completadas.

### Changed

- **`error_log` de PayPal y email** ahora registra solo código + hash del mensaje, sin texto completo (evita fuga de tokens/datos).
- **Reserva sobre noche bloqueada** devuelve `dates_blocked` en lugar de `dates_full` (mayor claridad para el cliente).
- **Cache estático** en `spot_for_term()` se invalida al vincular/desvincular un destino.

### Security

- **SSRF guard** en importación iCal: solo hosts públicos (http/https), bloqueo de IPs privadas/reservadas y localhost, sin seguir redirects.
- **Rate limiting** por IP en `/shuttle/join`, `/itinerary/vote` y `/itinerary/comment` (transients, 10-20 req/min).
- **Headers de seguridad** documentados para configuración a nivel de servidor.

### Fixed

- Warning `foreach` sobre `null` en `am_cleanup_temp` (suite_agency_manage).
- `foreach` defensivo sobre `get_results` en dashboard-settings, dashboard-money e installer.

---

## [1.5.52] — 2026-10-27

Destinations are now one page: an educational ficha that also lists the services published there.

### Added

- **Unified destination ficha.** Each destination (`tap_spot`) is linked 1:1 to the `tap_location` term that represents its place. The ficha shows the services published in that location — grouped by type, with a count and a "Ver todos" link — plus its educational profile and nearby destinations. The link is stored on both sides (`_tap_spot_location` + `tap_spot_id` term meta) so lookups are cheap in both directions.
- **"Ubicación" box** on the ficha editor: the same 5-level cascade used by listings, so a destination and its services speak the same language. Unlinking is stored explicitly (`0`) and the automatic sync respects it.
- **`?destino=<slug>` archive filter** for every service type (accommodations, tours, transport, car rentals, boats, packages, equipment) with a removable chip in the archive header, so "Ver todos" from a ficha lands on a destination-scoped list instead of a second destination page.
- 13 seeded fichas were linked automatically by exact slug (la-fortuna, samara, manuel-antonio, tortuguero, poás…). The remaining protected areas have no town term and keep their ficha without services.

### Changed

- **Location term pages with a ficha now 301 to it.** A destination has one canonical URL: the ficha carries both the educational profile and the services, so `/destination/{slug}/` no longer competes with `/destino/{slug}/`. Terms without a ficha keep serving their archive untouched.
- **Sitemap** excludes the redirecting term URLs so it never advertises a 301.
- **Primary menu**: the item mislabelled "Destinos" that pointed to the itinerary builder is now "Armá tu viaje", and the destination links point at the fichas directly.

### Fixed

- The site menu had two entries called "Destinos" pointing to different pages (the map and the itinerary builder).

---

## [1.5.51] — 2026-10-26

Performance, autoloading and data-integrity cleanup.

### Added

- **Composer classmap autoloading.** The 70 hand-maintained `require_once` lines in the bootstrap are gone; every class in `includes/` is discovered from `vendor/composer/autoload_classmap.php`. A clear admin notice replaces the previous silent fatal when the autoloader is missing.

### Changed

- **Destination seeding no longer queries the database on every request.** `seed_types()` and `sync_extra_spots()` short-circuit on an autoloaded signature of the seed set (one `get_option()` and zero queries once the data exists). Adding a new spot to `seed_extra_spots()` still triggers exactly one sync. `ensure_page()` reads the page once instead of four times and only touches the menu when the page had to be resolved or created. Measured on the landing page: **180 → 124 queries per request**.
- **Blocked-date checks read the real source.** `get_room_availability()` counted `tap_availability`, a legacy table nothing writes to, so blocked nights were invisible to the pre-booking check. It now reads `tap_daily_pricing`, the table the per-room calendar actually writes.
- **`GET /tap/v1/availability/{type}/{id}`** read the same dead table and always returned an empty list. It now aggregates the per-room calendar for accommodations (`date`, `rooms`, `blocked_rooms`, `available`, `price`, `min_stay`); tours and the other types keep returning `[]` because their capacity is date-dependent and validated at booking time.
- **`tools/includes-check.php`** understands both loader strategies and fails when a class file is newer than the generated classmap, so a forgotten `composer dump-autoload` is caught before deploy.

### Removed

- **Legacy `tap_availability` table.** No longer created. The migration drops it when it holds no rows and leaves it untouched (data preserved) when it does.
- Dead `leaflet-src.js` (440 KB) and a stray empty `post_title` file at the repository root.

### Docs

- `README.md` version/schema corrected to `1.5.51`; `composer.json` PHP requirement aligned with the plugin header (`>=8.2.35`).

---



Landing hero: a video pool that rotates on every page load.

### Added

- **Hero video pool (theme 2.0.4).** Appearance → Hero Landing (Pexels) now has a "Hero pool" section. "Añadir al grupo" on any search result appends that video and its poster to the rotation, and "Quitar" takes it out; the landing picks one entry at random on every render. When the pool is empty it keeps using the single hero video/poster theme mods, so existing sites are unaffected.
- Entries whose local Media Library file was deleted drop out of the rotation automatically, while remote Pexels links (sideload disabled) stay in it. The picker lives in `tap_pexels_pool_pick()` so the template and the tests share the same rules.
- English catalog entries for the new admin strings; the en_US catalog was recompiled (a duplicate `Quitar` entry from the manual block was dropped).

### Changed

- The pool add endpoint reports the sideload fallback ("no se pudo descargar…") together with the success message, matching the single-video flow.
- The remove endpoint rejects a missing or non-numeric index instead of treating it as `0` (which used to remove the first video).
- Theme version bumped to `2.0.4` (asset cache-busting). Plugin version bumped to `1.5.50` (header + `TAP_VERSION`).

### Tests

- `suite_hero_pool`: pool normalization, entries dropped when their local file is gone, remote links preserved, random coverage of every entry, and the AJAX hooks.

---

## [1.5.49] — 2026-10-22

Landing page: an editorial destinations section and friendlier interactions.

### Added

- **Pexels hardening & quota cache (theme 2.0.2).** Review hardening of the Pexels integration:
  - The admin search UI escapes every API-provided value (`alt`, image and page URLs, MP4 links) before interpolating them into `innerHTML` — third-party markup can no longer break out of an attribute in an administrator session.
  - The photo sideload endpoint only accepts `*.pexels.com` URLs: it took a client-supplied URL and would otherwise double as a server-side download proxy.
  - Search responses (`videos/search`, `v1/search`) are cached for 15 minutes, so repeated admin searches stop burning Pexels quota (200 requests/hour). Errors are never cached.
- **Media URLs render host-agnostic (theme 2.0.3).** Theme mods captured the absolute URL of the moment the media was saved, so a Local session restart (new host port, e.g. `localhost:10015` → `10012`) silently broke the hero and login videos while the files sat untouched in `uploads/`. A `tap_media_url()` helper now renders same-host URLs (port ignored) as root-relative paths — hero video/poster, login video/poster and the login logo all go through it, and the Pexels sideload stores root-relative URLs from now on. The four saved theme mods were migrated to relative paths.
- Theme version bumped to `2.0.1` → `2.0.2` → `2.0.3` for asset cache-busting.

- **Destinations section on the front page.** A new teaser between the Costa Rica facts strip and the interests chips shows up to six published destinations (`tap_spot`, fixtures filtered out, those with a featured image first): photo, destination type badge, title and region, each linking to its educational page. The section degrades gracefully when there are no spots or no images (gradient placeholder with the destination's initial).
- **"Explorar el mapa de destinos"** call to action linking to `/destinos/`, surfacing the interactive map on the landing.
- **Animated stat counters.** The landing stats strip now counts up from zero to its server-rendered value with an ease-out ramp when the section becomes visible. Reduced-motion users and environments without IntersectionObserver keep the static number.
- **English catalog entries** (curated, survived by the rescue pass in `tools/i18n.sh`) for the four new section strings.

### Changed

- **The hero parallax no longer runs on the landing page** (its decorative grid would slide out from under the fixed SVG wave, and it scrolled on every event); it is now throttled through `requestAnimationFrame` and only for heroes with a background layer.
- Landing images get `decoding="async"` alongside `loading="lazy"`.
- Theme version bumped to `2.0.1` (asset cache-busting). Plugin version bumped to `1.5.49` (header + `TAP_VERSION`).

---

## [1.5.48] — 2026-10-21

PHP security requirement: the plugin refuses to run on a vulnerable PHP core.

### Added

- **`TAP_Requirements`.** The plugin now checks the running interpreter against the critical remote code execution advisories published on 2026-10-21 for the PHP core: `CVE-2026-109618` (RCE via OOM corruption) and `CVE-2026-109619` (RCE via stale global state), both with a demonstrated unauthenticated exploit against PHP-FPM.
- **A per-branch check instead of a single minimum.** The requirement is resolved against the patched release of the branch in use — 8.2.35, 8.3.36, 8.4.27 and 8.5.12 — because 8.3.30 satisfies "≥ 8.2.35" yet is still vulnerable. A release on a branch newer than 8.5 already carries the fix.
- **Admin notice on a vulnerable host.** The platform keeps working (the flaw is in the core, not in the plugin) but the administration screens show which patched release the hosting must install.
- **Activation is blocked** on an affected interpreter, the point where the hosting can still be changed without touching production.

### Changed

- The plugin header now requires `PHP 8.2.35`, and the README documents the advisory, the table of patched releases and the reason the requirement is per branch.
- Plugin version bumped to `1.5.48` (header + `TAP_VERSION`).

### Tests

- `suite_requirements`: the patched and vulnerable releases of every branch, the branches without a published fix, the requirement reported per branch and the plugin header.

---

## [1.5.47] — 2026-10-21

Sixteen new destinations, three new place types, and a complete editorial profile for every destination on the map.

### Added

- **Sixteen new destinations.** Monteverde (Reserva Biológica del Bosque Nuboso), La Fortuna y sus Termas, Montezuma y Santa Teresa, Nuevo Arenal y el Lago Arenal, Río Celeste y los Tenideros, Lomas Barbudal, Cabo Blanco, Cabo Papagayo, Cerro de la Muerte, Península de Nicoya, Braulio Carrillo, Tapantial, Juan Santamaría, Sámara, Santa Rosa and Puerto Jiménez. Each one ships with coordinates, an editorial body, a practical sheet (schedule, fee, area, year) and the full educational profile.
- **Three new destination types.** *Termas* (hot springs), *Pueblo Turístico* (tourist town) and *Mirador* (viewpoint), so towns, springs and viewpoints can be classified honestly instead of being forced into a park category. The types are now seeded on every install, not only on a fresh one.
- **Complete editorial bodies.** The fifteen destinations seeded in the previous release had no article text at all — only bullet lists. Every destination now has a short introduction, an accessibility note and a link to its official website.
- **Installation on existing sites.** `sync_extra_spots()` inserts the new destinations on installs that were seeded before they existed. It is idempotent and never overwrites what an editor has already written.

### Changed

- The back-fill of the destination profile is now versioned, so the new fields (accessibility note, official website, editorial body) reach destinations that were created before them.
- Plugin version bumped to `1.5.47` (header + `TAP_VERSION`).

### Tests

- `suite_spot_content`: the new types, the extra destinations, the completeness of every published destination (profile, lists, body and a valid website), the absence of overlapping map positions and the non-destructive behaviour of the back-fill.

---

## [1.5.46] — 2026-10-21

Dual-layer map: educational destinations and bookable services in one view, with a richer destination profile.

### Added

- **Services layer on the Destinations map.** Published accommodations, tours, transports, car rentals, boats, packages and equipment are now placed on the same Leaflet map as the protected destinations. A layer switch (`Todo` / `Destinos` / `Servicios`) toggles the two marker groups, and the side panel switches between the two lists with live counts.
- **Service type filters.** The service layer has its own filter chips (one per service type, with counts) that filter both the list and the markers.
- **Service markers and cards.** Every service shows its type, location and price on the map popup and in the panel list; the detail panel adds the average rating and a link to the service page.
- **Destination centroid resolution.** Services that carry no coordinates are placed on the centroid of their destination term. The centroids are computed from the listings that do have valid coordinates and fall back to a curated map of Costa Rican destinations, walking up the location hierarchy (`Río Celeste` → `Guatuso` → `Alajuela` → `Costa Rica`) when needed.
- **Coordinate validation.** A position outside Costa Rica's bounding box is treated as corrupt: the listing is relocated to its destination centroid and flagged `approx` in the detail panel instead of landing in the ocean.
- **Extended educational profile.** Eight new destination fields — region, ecosystem, elevation, best season, biodiversity, recommended activities, visitor tips and conservation status — with their own metabox inputs, shown on the map detail panel and on each destination's page.
- **Enriched seed content.** The fifteen seeded destinations now carry their region, ecosystem, elevation, best season, biodiversity, activities, tips and conservation notes.

### Changed

- The map intro and the panel copy now describe the two layers instead of a single educational map.
- The destination page gained a "Perfil del destino" card, a biodiversity grid, an activities list, a visitor-tips list and a highlighted conservation note.
- Plugin version bumped to `1.5.46` (header + `TAP_VERSION`).

### Fixed

- The service price is rendered with a plain currency symbol, so it no longer leaks a HTML entity (`&cent;`) into the map's JSON payload.
- The back-fill of the extended profile never overwrites a field an editor has already filled in.

### Tests

- `suite_map_services`: the services data provider (payload shape, Costa Rica bounds, draft exclusion), the coordinate fallback for out-of-bounds listings, the dual-layer shortcode markup, the extended destination fields and the idempotent back-fill.

---

## [1.5.45] — 2026-10-21

Interactive educational destinations map.

### Added

- **Editable destination spots (`tap_spot` CPT).** A new "Destinos" admin post type hosts each protected place — national park, biological reserve, wildlife refuge, volcano, protected beach, archaeological site… — with a rich description, featured image and its own canonical page at `/destino/{slug}/`.
- **Destination types taxonomy (`tap_spot_type`).** Seeded with eight categories (parque nacional, reserva biológica, refugio de vida silvestre, volcán, playa protegida, sitio arqueológico, zona protectora, monumento natural), fully manageable from wp-admin.
- **Educational fields.** Latitude, longitude, province, "datos de interés" (one bullet per line), schedule, fee, area, year established, accessibility and official website — each shown on the place's page and used by the map.
- **`[tap_destinations_map]` shortcode.** A Leaflet + OpenStreetMap map (no API key) with marker clustering, type filter chips with live counts, a linked list of places and an educational detail panel that opens from both the markers and the list.
- **`/destinos/` landing page.** Created once by the plugin and linked into the primary menu; its body holds the shortcode so the intro copy stays editable from the normal editor.
- **Seed content.** Fifteen real Costa Rican places (Volcán Arenal, Tortuguero, Manuel Antonio, Corcovado, Rincón de la Vieja, Poás, Irazú, Chirripó, Cahuita, Marino Ballena, Guayabo, Tenorio, Palo Verde, Isla del Coco, Gandoca-Manzanillo) with approximate coordinates and factual notes. Idempotent, and never overwrites an admin's edits on re-runs.

### Changed

- Plugin version bumped to `1.5.45` (header + `TAP_VERSION`); the map assets load only on the destinations page and each spot's page.

### Tests

- `suite_spots`: CPT/taxonomy registration, idempotent seed, map-data payload (coordinate filtering + type filter), shortcode markup, the editable meta pipeline (multiline interest + coordinate validation) and the page/menu wiring.

---

## [1.5.44] — 2026-10-21

Agency directory polish.

### Changed

- **Cards get a real cover.** The newest published service photo is used as the card cover (lazy-loaded, subtle zoom on hover) with the agency logo overlapping it; agencies without photos get one of five deterministic gradients, so no card looks empty.
- **Location chips and sorting.** Cities are now one-tap chips instead of a dropdown, and the toolbar adds a sort selector: name (A-Z) or most published services first.
- **Richer cards.** The approved-review average is shown with a star and review count, and the service families offered appear as icon pills with their counts.
- **Typography and spacing pass** on the hero, toolbar and cards (tighter heading scale, aligned meta lines, calmer borders).
- **Compact pagination and smarter empty state.** Previous/next arrows with fewer page numbers, and when a filter returns nothing the empty panel suggests the available locations.

### Tests

- `suite_bugs`: location chips, covers, service-type pills, review average and "most services first" ordering (5 assertions fail without the changes).

---

## [1.5.43] — 2026-10-21

Agency directory redesign (`/agency/`).

### Changed

- **The public agency directory is now a real landing page.** The `[tap_agencies]` shortcode renders inside `.tap-container` (the grid used to run edge-to-edge) with an intro, a "list your agency" call to action, a server-side search box and location filter, a matching-count line, pagination and a closing sign-up block.
- **Cards carry the data travelers need**: logo (or the agency initial), verified badge, city/country, a three-line excerpt and the number of published services, with the whole card linking to the profile.
- **Accessibility and responsive behaviour**: labelled search controls (visually hidden labels), 44px targets, visible focus rings, `aria` labels on pagination, single-column layout on small screens, lazy thumbnails.
- **Empty state**: a clear "no agencies found" panel with a way back to the full directory.

### Fixed

- **Legacy agencies no longer disappear from the directory.** The listing required `_tap_agency_is_active != 0`; agencies approved before that meta existed (treated as active everywhere else) were silently excluded. The check now accepts a missing meta as active.

### Tests

- `suite_bugs`: a legacy agency without the active meta is listed, the toolbar/cards/join CTA render, name and location filters return exactly one match, and the empty state appears.

---

## [1.5.42] — 2026-10-21

Follow-up review of the agency audit: money edge cases and checkout hygiene.

### Fixed

- **Abandoned PayPal checkouts no longer lock featured slots or listings.** A `pending` promo created before PayPal answered had no cleanup path, so it counted against the plan forever and blocked new requests for the same listing. `occupied_promos_count()` now counts only `active` promos still in date plus unpaid `pending` ones from a 2-hour checkout window, and `request()` drops stale unpaid pending rows for that listing instead of duplicating or blocking them. Paid rows are never touched.
- **The bulk commission settle re-checks pending payouts under the per-agency lock.** The `NOT EXISTS` guard ran before `GET_LOCK`, so an agency payout request could insert its pending row in between and both sides would pay the same booking. Candidate ids are now re-selected inside the lock, and zero-commission bookings are skipped.
- **A failed ledger insert never marks commissions paid.** Both the bulk and the single settle release the lock and leave the commission `owed` when `$wpdb->insert()` fails, with a clear notice instead of a silent double state.
- **Partial payments are refunded, capped at what was captured.** Cancelling a `partial` booking used to skip the refund; it now refunds up to `amount_paid` (and a `paid` booking is capped the same way), so the gateway is never asked to reverse money it never took. The policy percentage is still stored for auditing.
- **A stray `room_id` on a tour/package is ignored.** It no longer takes a room lock or runs the accommodation availability gate for a non-accommodation booking.
- **The paid-cancellation path records the real actor.** Legacy AJAX cancellations now store `admin`/`agency`/`system` in `cancelled_by` instead of always `system`.
- **Service-page leads are matched in the right namespace.** The form's row id is no longer re-resolved through the agency-post namespace, which could match an unrelated agency that happened to share the numeric id.
- **Settings warns when PayPal still has sample credentials.** The PayPal section shows a notice when the keys are empty or the installer's `test-client`/`test-secret`, instead of letting checkout fail with an opaque gateway error.

### Tests

- `suite_promotions`: fresh pending blocks a slot, a 3-hour-old pending row frees it, and a stale pending request for the same listing is replaced without duplicating.
- `suite_refunds`: a partial capture is refunded down to zero and capped at the amount paid.
- `suite_bugs`: real `WP_Query` assertion for the inactive-accommodation search rule, a guard that the bulk settle re-checks pending payouts after locking, and the PayPal placeholder detector.

---

## [1.5.41] — 2026-10-21

Agency-logic audit: bookings, promotions, moderation, leads and payouts.

### Security

- **Agency staff can no longer cancel a paid booking.** Cancelling triggers a real gateway refund, which only platform managers may authorise; `TAP_Booking::agency_booking_action()` now refuses it with `paid_cancel`, matching the legacy AJAX endpoint, and `cancelled_by` records the real actor (`admin`/`agency`/`system`).
- **The client chat endpoint refuses agency members.** An agency member could pass the ownership check on their own bookings and post as the traveler — the guest UI rendered it as the guest's own bubble and `mark_read()` cleared the agency's unread badge. Agency staff must use `tap_dash_chat_send`.
- **Authenticated booking creation is rate-limited per account** (20/hour). Only guests were throttled before, so a registered account could flood an agency with unlimited bookings.

### Fixed

- **A room from another property can no longer be booked.** `TAP_Booking::create()` validates that `room_id` is a room of the requested accommodation (`room_mismatch`), instead of taking that room's inventory lock cross-tenant.
- **Accepting request-to-book requests can no longer oversell a tour.** `tour_slots()` excludes `request`, so capacity is re-counted under a per-tour `GET_LOCK` when a request becomes `pending`/`confirmed` (`tour_full`, `booking_busy`).
- **Promotion slots are enforced at request and activation time.** `request()` now counts active promos plus pending ones from the current checkout window against the plan's featured slots, and replaces a stale unpaid request for the same listing instead of blocking it forever, so a closed PayPal prompt never locks a slot; `activate()` re-checks them (the agency may have queued several or been downgraded meanwhile); if no slot is free the captured payment is recorded and the promo stays pending for an administrator (`slots_full`).
- **Blocking a review now unpublishes it.** The moderation `block` action cleared `mod_status` but left `is_approved = 1`, so every public query and the star average kept showing the "blocked" review.
- **Service-page leads reach their own agency.** The listing stores the agency POST id while the form posts the `tap_agencies` row id; `service_belongs_to()` compared them raw and rejected every service-page lead. Both sides are now compared in the row namespace.
- **Keyword search hides inactive accommodations.** `/?s=` now applies the same `_tap_acc_is_active` rule as the archive, via a `NOT EXISTS` arm so tours and other post types are unaffected.
- **Admin commission settlements are recorded as completed.** A pending admin payout whose Cancel/Fail was clicked released commissions back to `owed` while the money was already gone, allowing a second payout. The row is now written `completed` with `paid_at`, the bulk settle skips zero-commission bookings, both the bulk and the single settle take the per-agency payout lock (so they cannot interleave with an agency request), and a failed ledger insert never marks commissions paid.
- **Payment reminders skip unpaid request-mode bookings**, which are not payable until the agency accepts them.

### Tests

- New regression coverage in `suite_bugs` and `suite_request_to_book`; 17 assertions fail without these fixes.

---

## [1.5.40] — 2026-10-18

The free tier is no longer offered for sale.

### Fixed

- **The Gratis card on `/planes/` no longer renders a "Seleccionar plan" button.** Both subscription endpoints reject a plan with `price_monthly <= 0`, so an agency already on a paid plan was shown a button that could only ever return "The selected plan is not available." The card now renders no purchase action; paid plans the agency is not on keep theirs.

---

## [1.5.39] — 2026-10-18

Agency plan checkout no longer deadlocks or runs ahead of approval.

### Fixed

- **A pending plan request no longer blocks every later attempt.** `TAP_Subscriptions::subscribe()` used to reject any agency that already had a `pending` row, while `TAP_PayPal::create_order_generic()` inserted that row *before* calling PayPal — so a failed token request, a network error or a buyer who abandoned checkout locked the agency out of **both** the manual and the PayPal paths until an administrator deleted the row by hand. The draft is now reused when the plan is unchanged and superseded (`status = 'cancelled'`) when the buyer picks a different plan.
- **`/planes/` only offers payment to approved agencies.** The backend already rejected unapproved agencies, but the cards still rendered a paying button and routed the buyer into a dead end; unapproved agencies now see "Tu agencia está en revisión" instead of `data-plan-id` buttons.
- **`/mi-cuenta/` shows the approval banner.** The standalone `[tap_agency_panel]` shortcode had it, the agency dashboard did not — a brand new agency logged in with no indication of why nothing worked. Pending and rejected agencies now get the same notice on every dashboard section (administrators are exempt, matching the panel).
- **Agency employees can no longer contract plans.** `tap_agency_employee` resolved to the parent agency through `current_agency_for()`, so anyone on the team could spend the agency's money; `agency_subscribe` and `subscribe_paypal` now require `TAP_Roles::can_manage_agency_panel()` before doing anything else.
- **`current_subscription()` resolves ties deterministically.** `ORDER BY created_at DESC` left the superseded row and the replacement with identical timestamps and no defined winner; it now falls back to `id DESC`.
- **PayPal connection failures show a buyer-facing message.** Token and order-creation errors surfaced raw cURL/HTTP internals to the agency admin; the details are logged server-side and the response now says what to do. Explicit PayPal responses (declines, already-captured orders) keep their own wording.

### Tests

- **E2E coverage for the whole plan flow:** approval banner on the dashboard, employee gate on both subscription endpoints, `/planes/` gating by approval state, PayPal retry after a failed create-order, and the pending-draft reuse/supersede rules (one pending row per agency, never two).
- **The suite can no longer strand placeholder PayPal credentials.** `test-client` / `test-secret` were written inline and restored inline, so a suite that died mid-run left a working site permanently unable to reach PayPal — the current site was in exactly that state. Each swap is now backed up and restored from a shutdown function.

---

Idempotency key wired to every public booking entry point.

### Fixed

- **`[tap_booking_form]` shortcode now sends an idempotency key.** The form posts its whole serialized payload, so a double click or network retry created two bookings; it now renders a per-render `idempotency_key` field like the theme templates.
- **REST `POST /tap/v1/booking` documents and sanitises `idempotency_key`.** Replays with the same key (scoped to the caller) return the original booking instead of a duplicate.

---

## [1.5.37] — 2026-10-17

Contact unlock requires actual payment.

### Security

- **Client contact is withheld until a booking is paid.** Both `TAP_Attribution::contact_unlocked()` and `booking_unlocked()` treated a `confirmed` status as proof of payment, but a booking can be confirmed without money (auto-confirm option, request-to-book approvals) — leaking the traveler's full name, email and phone to the agency for free. Both now require `payment_status = 'paid'` in addition to `status = 'confirmed'`.

---

## [1.5.36] — 2026-10-17

Listing limit re-evaluated at publish time.

### Fixed

- **Publishing enforces the plan's listing limit.** The limit was only checked when a listing was *created* (`save_listing_data`), so an agency that downgraded its plan — or parked drafts while within the limit — could publish past its current plan's cap. `TAP_Ajax_Listing::set_listing_published()` now counts the agency's live listings (`TAP_Subscriptions::active_listing_count()`) and returns `tap_listing_limit` when activating one would exceed the limit (already-active listings and unlimited plans are exempt).

---

## [1.5.35] — 2026-10-17

Subscription plan fallback and renewal time accounting.

### Fixed

- **`default_plan()` never returns a paid plan.** When no free plan existed, it fell back to the cheapest plan in the table — so an agency without an active subscription inherited a paid plan's `commission_rate` and `listing_limit` for free. It now returns the built-in free tier instead.
- **Renewals keep the remaining paid days.** A renewal is a fresh `pending` subscription row (see `subscribe()`), so its own `paid_until` is null. `mark_paid()` started the new period from today, discarding whatever remained on the agency's still-active subscription. It now extends from the latest remaining `paid_until` (this row or another active one).

---

## [1.5.34] — 2026-10-17

Promotion capture ownership.

### Fixed

- **`capture_promo_paypal` verifies the caller's agency.** The handler activated a promotion from any PayPal order id it was handed, without checking that the order belonged to the caller — unlike `capture_subscription_paypal`, which already enforced this. A foreign logged-in user holding another agency's promotion order id could activate that agency's feature. It now resolves the promo's owning agency (`TAP_Promotions::agency_for_promo()`) and rejects any caller that is not that agency.

---

## [1.5.33] — 2026-10-17

Booking creation idempotency and advisory-lock safety.

### Fixed

- **`GET_LOCK` failure no longer proceeds unsynchronized.** `TAP_Booking::create()` ignored the result of `GET_LOCK`; on timeout/error it ran the availability check + insert without the lock — the exact race the lock guards. It now releases any held locks and returns a retryable `booking_busy` error instead.
- **Double-submitted bookings are idempotent.** `create()` accepts an optional `idempotency_key` from the caller (both front-end booking forms now send a per-render UUID). The key is scoped to the caller (user id or guest email) and memoised for 10 minutes, so a replayed submit returns the booking created the first time instead of creating a duplicate.

### Changed

- The accommodation and single-service booking forms send `idempotency_key`.

---

## [1.5.32] — 2026-10-17

Room occupancy limits and minimum stay are enforced when booking.

### Fixed

- **Over-occupancy room bookings are rejected.** `TAP_Booking::create()` never validated the room's occupancy limits, so a client could post more guests than `_tap_room_max_occupancy` / `_tap_room_max_adults` / `_tap_room_max_children` allowed (the limits were only used to filter the display list). `create()` now returns `max_occupancy` when adults, children or the combined party exceed the room's limits (0/empty meta stays unlimited, matching the display filter).
- **Bookings shorter than the room's minimum stay are rejected.** The per-date minimum stay (`tap_daily_pricing.min_stay`, surfaced via `TAP_Pricing::get_max_min_stay_for_range()`) was advisory only; `create()` now returns `min_stay` when the requested nights are below the range minimum.

---

## [1.5.31] — 2026-10-17

Blocked calendar dates are enforced at booking time.

### Fixed

- **A range containing a blocked night can no longer be booked.** Blocked nights live in `tap_daily_pricing.is_blocked` (the per-date room calendar), but `TAP_Booking::create()` only checked `tap_room` overlap against `tap_availability` (never written), so blocked dates were booked anyway. `create()` now consults `TAP_Pricing::get_prices_for_range()` and rejects the booking with `dates_blocked` when any night in the range is blocked (or unpriced).
- **Blocked ranges are no longer quoted at the flat base rate.** `TAP_Booking_Pricing::calculate_price()` used to fall through to the plain per-night rate whenever `TAP_Pricing::calculate_total()` returned `false` (a blocked date), effectively pricing unavailable nights. It now returns `0` for an unpriceable accommodation range instead of masking the block.

---

## [1.5.30] — 2026-10-17

Booking input validation (reservation integrity).

### Fixed

- **Guest counts are validated in `TAP_Booking::create()`.** `adults` and `children` are client-supplied; a zero/negative party size produced a negative price and commission (a package tour with `adults=-2` earned negative money) and, for tours, offset the booked `SUM(adults + children)` to oversell. `create()` now rejects any booking with fewer than one adult or a negative child count (`invalid_guests`) before pricing. This is the single authoritative path for both the AJAX and REST booking endpoints.

---

## [1.5.29] — 2026-10-17

Money integrity fixes in the payouts / refunds flow (all three were confirmed by tests).

### Fixed

- **Admin payouts no longer settle to $0.** `TAP_Payouts::complete()` re-derived the amount from the `owed` bookings, but admin-source payouts already flip their bookings to `paid` at creation, so the eligible set was empty and the amount was overwritten to `0.00`. `complete()` now branches on `source`: only agency-source requests (bookings kept `owed` until transfer) reconcile their amount; admin-source payouts keep their authoritative amount and booking set.
- **Partial PayPal refunds no longer void the whole commission.** `TAP_Payment::handle_capture_refunded()` treated any refund as a full refund. It now compares the refunded amount against the booking's paid total: a shortfall records the refund id (`_tap_refund_amount`) and fires `tap_payment_partially_refunded`, leaving `payment_status` and the earned commission untouched; only a full refund flips the booking to `refunded` and voids the commission.
- **Auto-refunds are no longer refunded twice.** `TAP_Booking::auto_refund_capture()` wrote a non-empty `_tap_refund_error` on success, so the nightly `retry_pending_refunds()` cron picked the row up again and reversed the same capture a second time. Success now mirrors `TAP_Refunds::execute_refund()`: it clears `_tap_refund_error` and drops `_tap_refund_pending`.

---

## [1.5.28] — 2026-10-17

Seed the service categories so the itinerary wizard's first step is not empty.

### Added

- **11 service categories seeded into `tap_service_cat`** (`seed_service_categories()`, idempotent and guarded by the `tap_service_cat_seeded` option, run from `TAP_Taxonomies::seed()`): Tours guiados, Alojamiento, Transporte y traslados, Alquiler de vehículos, Náutico, Paquetes, Aventura, Naturaleza, Bienestar & Spa, Gastronomía, Traslados aeropuerto. This taxonomy is the "categories" step of `[tap_itinerary_builder]`, which previously rendered with no options.

---

## [1.5.27] — 2026-10-17

Admin screen to manage the destination hierarchy.

### Added

- **Destinations management page** (Travel Platform → Destinations, `manage_options`): shows the full país → provincia → cantón → distrito → lugar tree in one place, with a parent select and an order field per term, plus an "add destination" form. Replaces hunting through each post type's separate term UI to correct the hierarchy. Saving re-derives `tap_dest_level` from the term's new depth so the tree stays coherent with the picker, and blocks a term from becoming its own ancestor (cycle). Both actions are protected by a nonce and a capability check (`admin-post.php`).

---

## [1.5.26] — 2026-10-17

The destination cascading picker actually cascades now.

### Fixed

- **The picker rendered only one dropdown ("País") on a fresh form.** `render_picker()` stopped at the first empty level and the script only toggled visibility on already-rendered options, so on a new search/listing you could never reach provincia → cantón → distrito. The picker now renders all five levels and the script rebuilds the next level's options from the parent→children map whenever a level changes (resetting deeper levels to their placeholder), so the hidden field always carries the deepest selected term.

### Changed

- Selects carry a `data-placeholder` attribute so the cascade can restore the "— Nivel —" option when a parent changes.

---

## [1.5.25] — 2026-10-17

Destination taxonomy (`tap_location`) hygiene: coherent país → provincia → cantón → distrito hierarchy.

### Fixed

- **Two orphan tourist places hung directly under the country** (`Lago Arenal`, `Nuevo Arenal`), so the cascade listed them as if they were provinces. `TAP_Destinations::normalize()` now reparents them under their canton (`San Carlos`, `Alajuela` and `Tilarán`, `Guanacaste` respectively).
- **`tap_dest_level` did not match a term's real depth**: the seed labelled the tourist places `4` (lugar) while they sit at depth 3 (distrito), and manually created terms carried no level at all. Levels are now normalized to mirror depth (`país = 0 … distrito = 3`) and a missing `tap_dest_order` is backfilled, so the picker labels the cascade correctly.

### Changed

- **Seed places are now created at level 3 (distrito)** instead of 4, matching the hierarchy the picker renders (país → provincia → cantón → distrito). Real distritos remain fully editable and addable from the admin.
- A term created through WordPress's own term UI now gets `tap_dest_level` / `tap_dest_order` backfilled automatically (`created_term` hook), so new destinations stay consistent no matter how they are added.

### Tooling

- `normalize()` is idempotent and guarded by the `tap_dest_norm` option, so it runs once per plugin version instead of on every page load; it is invoked from both `TAP_Installer::migrate()` and `TAP_Taxonomies::seed()`.

---

## [1.5.24] — 2026-10-16

Commission integrity reconciliation.

### Fixed

- **A `commission_status = 'paid'` row could survive on a booking that was never paid.** `TAP_Payouts` only settles bookings that are both `owed` and `payment_status = 'paid'`, so a `paid` commission on an unpaid (nor refunded) booking is impossible — it can only come from legacy/seed data. The existing migration normalized `owed`+unpaid and cancelled/refunded commissions but deliberately skipped `paid` rows, leaving them stuck in the settled totals. `TAP_Installer::migrate()` now returns such commissions to `waiting` (the state an unpaid booking belongs in). Refunded payments are left untouched (money collected and returned; no-clawback is deliberate).

### Tooling

- `suite_commissions` gained a reconciliation guard: an impossible `paid`+unpaid row is normalized to `waiting` by `migrate()`, while a legitimately settled `paid`+`paid` row is left untouched.

---

## [1.5.23] — 2026-10-16

Production-readiness pass: uninstaller now removes plugin user meta, and the plugin declares its WordPress/PHP baseline.

### Fixed

- **Uninstaller left plugin user meta behind**: `tap_favorites`, `_tap_agency_id` (agency↔staff link) and `tap_lang` were written to users but never cleaned on delete. `uninstall.php` now deletes them for every user, so deleting the plugin leaves no trace.

### Changed

- **Plugin headers**: added `Requires at least: 6.4` and `Requires PHP: 8.1` to match the project's declared baseline (`.phpcs.xml.dist`).
- **README** version/schema cells synced to the current release.

---

## [1.5.22] — 2026-10-16

Date boundary consistency. Every check that compares a stored business date (booking `check_in`/`check_out`) or "today" against the clock now uses the site's local date instead of UTC, so the day boundary is correct in any site timezone.

### Fixed

- **Business-date comparisons used `gmdate()` (UTC)** in the booking lifecycle, front panels and refund policy while the rest of the plugin runs on WordPress time; they now use `current_time()`. Affected: past-date rejection on create, client/agency cancellation, the auto-complete cron (`class-booking.php`), `can_cancel_booking()`, the agency/client dashboards (`class-front-dash.php`, `class-shortcode-booking.php`), the room-delete future-bookings guard (`class-ajax-listing.php`) and the refund `days_before` policy calculation (`class-refunds.php`). The automations sent-log prune cutoff (`class-automations.php`) now matches the `current_time()` stamps it compares against.

---

## [1.5.21] — 2026-10-16

Reporting single-source and booking-clock consistency. The commission definition now lives in exactly one place, and booking timestamps no longer depend on the database server's timezone.

### Fixed

- **Commission drift is now structurally impossible**: the committed-commission predicate (`commission_status <> 'void'` over active bookings) lives in one place — `TAP_Booking_Stats::commission_case()` and `net_expr()` — used by the Dashboard, Reports, Analytics and the CSV export, instead of diverging inline copies.
- **`create()` relied on the MySQL server default for `created_at`**, so bookings were stamped in the database server's timezone rather than WordPress'. Bookings are now stamped with `current_time('mysql')`, matching every other timestamp in the plugin (seeding, cancellations, reminders).
- **`cancel_stale_bookings()` compared `created_at` against `gmdate()` (UTC)**, disagreeing with WordPress local time; it now uses the same `current_time('timestamp')` basis as the rest of the plugin, so the stale window is exact in any site timezone.

### Tooling

- `suite_reports` gained anti-regression guards: the helper SQL must key on `commission_status <> 'void'` and never on `payment_status`, plus a dashboard-vs-stats congruence check. `suite_booking_flow` asserts `create()` stamps `created_at` on the WordPress clock.

## [1.5.20] — 2026-10-16

Unified committed-commission base across all reporting views.

### Fixed

- Reports/Analytics/export now count committed commission over active bookings (`status NOT IN ('cancelled','refunded')` **and** `commission_status <> 'void'`), matching the Dashboard, so `revenue − fees − commission = net` holds in every view. The previous `payment_status = 'paid'` gate silently zeroed whole reports on a site where no booking had settled.
- Idempotent migration: cancelled/refunded bookings still marked `waiting`/`owed`/`disputed` are flipped to `commission_status = 'void'` (settled `paid` rows untouched).
- `net` is now NULL-safe (`COALESCE(booking_fee, 0)`).

### Security

- `reports_page` and `analytics_page` now require the `tap_view_reports` capability.

## [1.5.19] — 2026-10-16

### Fixed

- Cancelled/refunded bookings no longer contribute commission in the stats, dashboard totals and Reports/Analytics (`commission_status = 'void'` is excluded); added the `(commission_status, payment_status)` index.

---

## [1.5.18] — 2026-10-13

Agency-panel recovery and monetization pass. The front-end booking flow broken by the nonce hardening was repaired, two tandas of panel fixes landed, and two revenue paths that had been left dead (agency highlight purchase, traveler self-registration) were brought back to life on the new panel. Internal quality: duplicated permission predicates unified, N+1 title queries primed, chat gained keyboard support.

### Fixed

- **Frontend bookings were broken by the nonce hardening** (`00271ab`): the booking form posted a nonce the handler no longer accepted. Restored the correct nonce end to end.
- **Panel Tanda 1** (`cf4a464`): agency wizard, chat, registration and calendar fixes on the legacy panel seams that still served production pages.
- **Header "Regístrate" was a dead button** (`30e6984`): it pointed at `wp-login.php?action=register` while `users_can_register` was off. The header now links to `/register/`, which became a hub offering both audiences: a native traveler registration form (new users land as `tap_client` via the existing hook) and the existing agency form.
- **Double-cancel race on cancellations** (`f8e208b`): `apply_cancellation` now claims the transition with an atomic conditional `UPDATE`, writes `_tap_refund_pending` before touching the gateway and clears it on success; a second cancel is rejected instead of double-refunding.

### Added

- **Highlight (destacado) purchase on the new panel** (`3d918df`): new "Destacados" section (`bo-promos`, agency-admin only) listing the agency's published listings with plan slots, monthly price and 1/3/6/12/24-month selection. Both inherited paths work: PayPal payment when configured, or an admin-confirm request otherwise. The three promo AJAX endpoints now validate the panel's `tap_front_dash_nonce`.
- **Full employee ↔ agency mapping with an "Equipo" section** (`04c7773`): `TAP_Booking::get_agency_for_user` falls back to the `_tap_agency_id` user meta; `team_add`/`team_remove` cores plus nonce-guarded AJAX endpoints; employees operate bookings of their own agency (hard-block removed, `mark_paid` stays admin-only); multi-role users get the canonical agency role in nav and routing.
- **Plan-limit pre-check in the listing wizard** (`f8e208b`): non-admin agencies at their listing limit see the upgrade note instead of the wizard; admins bypass.
- **Registration as traveler** (see Fixed above): `/register/` renders both forms; `users_can_register` enabled on the live site.

### Changed

- **Draft-on-create for accommodations only** (`f8e208b`): new `tap_accommodation` listings start as `draft` (the legacy editor has no publish control); other types keep publish-on-create; non-publishers get `pending`.
- **Agency nav slimmed for employees**: Resumen / Operaciones / Listados only; Finanzas, Destacados and Equipo are agency-admin sections. Employees see action buttons on their own agency's bookings.
- **Dirty-form guard on the agency wizard** (`f8e208b`): `beforeunload` fires only when the form was actually modified; all navigations go through a `navigate()` helper that clears the flag.
- **Permission predicates unified** (this release): `TAP_Roles::is_agency_admin`, `is_agency_employee` and `can_manage_agency_panel` replace the inlined role checks repeated across `TAP_Front_Dash`, `TAP_Front_Dash_Client` and `TAP_Ajax_Dash`.
- **Dashboard N+1 title lookups primed** (this release): booking, leads and favorites loops prime post caches (`TAP_Front_Dash::prime_titles`) so `get_the_title()`/`get_post()` no longer queries per row.
- **Chat keyboard support** (this release): opening a thread focuses the message input; Escape closes the visible thread and returns focus to its toggle button.

### Tooling

- **PHPStan raised to level 3** (`982b184`); dead code removed from `class-listing-editor.php` (`615ce95`).
- New test suites: `suite_agency_team` (employee mapping, 17 assertions) and promo-panel render coverage inside `suite_promotions`.

---

## [1.5.17] — 2026-10-12

Structural pass. Seven god classes were split along seams chosen from their actual `self::` dependency graphs, one latent installer bug was fixed, and three order-dependent test failures were repaired. No public API changed and no user-visible behaviour moved.

### Fixed

- **The unique index on `booking_code` was recreated on every migration.** The guard in `TAP_Installer::migrate` queried `SHOW INDEX … WHERE Not_unique = 0`, but the column MySQL and MariaDB actually return is `Non_unique`. The query failed every time, `$bc_unique` came back `null`, and the `if` ran `DROP INDEX` + `ADD UNIQUE KEY` on each run while logging a database error. With the correct column name the existing index is detected and the `ALTER` only fires when it is genuinely needed.

### Changed

- **`TAP_Front_Dash_Client`** — the client dashboard (overview, bookings, favorites, reviews) split out of `TAP_Front_Dash`. `render_sidebar` and `render_nav_icon` stay behind because both dashboards share them; they widen from `private` to `public` with an `@internal` note.
- **`TAP_Booking_Pricing`** — price calculation and room availability split out of `TAP_Booking`.
- **`TAP_Acc_Wizard_Room_Form`** — the per-room editor form, the bed-type label map and the image uploader split out of `TAP_Acc_Wizard`.
- **`TAP_Acc_Wizard_Steps`** — the five step renderers, the progress bar and the label/lookup helpers they share.
- **`TAP_Emails_Send`** — message composition and delivery split out of `TAP_Emails`. The dependency graph there is a strict DAG (`on_*` → `send_*` → helpers) with no back edges, so the split follows that layer line exactly. Helpers used only inside the new class stay `private`.
- **`TAP_Ajax_Listing`** and **`TAP_Listing_Access`** — the listing and room write handlers split out of `TAP_Ajax`. The three ownership guards move to their own class because `TAP_Agency_Media` needs them and the listing handlers need `TAP_Agency_Media`; putting the guards below both removes what would otherwise have been a cycle.
- **`TAP_Shortcode_Agency_Panel`** — the 701-line agency panel split out of `TAP_Shortcode_Account`.

**3770 lines** moved out of oversized files, each extracted verbatim and checked for byte-identity against the previous commit before anything else was touched.

### Not split, deliberately

`TAP_Booking` stays whole at 1160 lines. Its internal graph is dense — `update_status` is called from five methods and `apply_cancellation` from four — and it models a single cohesive domain. The one clean cut available (pricing) was taken in 1.5.15; the rest would have been fragmentation rather than structure.

### Tests

Three failures that depended on suite execution order rather than on regressions:

- **`suite_promotions`** asserted that a featured listing appeared at index 0 of a *secondary* `WP_Query`. `TAP_Archive_Query::featured_sort_clauses` deliberately returns early unless the query is the main one, so the assertion only passed when creation order happened to line up. It now exercises the clause builder directly.
- **`suite_leads`** required the whole `tap_leads` table to be empty after deleting only its own namespace. The check is now scoped to that namespace.
- **`suite_bugs`**, **`suite_security`**, **`suite_back_office`**, **`suite_dashboard`** and **`suite_refunds`** read plugin source to assert escaping and SQL invariants. Those reads were extended to cover the files the code was split into, so future refactors move the assertions with the code instead of failing them.

### Verification

- PHPStan level 1 clean; `includes-check`, `ajax-nonce-check` 35/35 and `i18n-check` (1825/1825, 0 untranslated in both locales) green.
- Full E2E battery **46/46 suites, 0 failures**, run twice consecutively to confirm the order-dependence is gone; 0 fatals and 0 database errors.
- PHPCS: **703 → 523**.

## [1.5.16] — 2026-10-12

Closing pass over the static-analysis report. The translator-comment backlog is gone, four strings that never reached the translation layer are fixed, and the naming/style debt is cleared. PHPCS drops from 703 to 521 and what remains is false positives already audited and deliberately left. No public API changed.

### Fixed

- **Traducciones que no llegaban a ejecutarse.** Cuatro patrones rompían la i18n sin dar ningún error visible:
  - `class-dashboard-settings` construía el msgid concatenando la fecha (`'Subscription marked as paid until ' . $result`), así que el msgid nunca coincidía con ninguna entrada del catálogo y el aviso se mostraba siempre en inglés. Ahora usa `sprintf` con `%s`, y las dos entradas nuevas se añaden traducidas a `es_ES` y `en_US`.
  - `class-dashboard-money` envolvía `get_error_message()` en `__()`. Los mensajes de `WP_Error` ya vienen traducidos; el `__()` exterior los buscaba en el catálogo como si fueran literales.
  - `class-front-dash` doblaba la traducción de *"Todas"* (`esc_html__(__())`) y además pasaba por `__()` un slug dinámico (`ucfirst($fk)`), que no puede estar en ningún catálogo.
  - `class-shortcode-search` traducía los nombres de términos de taxonomía (`__($t->name)`). Son datos que introduce el administrador, no cadenas del catálogo.
- **Sanitización de `label`** en las celdas de precio en bloque de `TAP_Pricing`: iba por `(string)` a secas. Los demás campos ya iban casteados a `int`/`float`.
- **`IN ()` endurecido** en `class-dashboard-money.php`: la lista de IDs de agencia pasa por `array_map('intval', …)`.
- **Ocho `esc_attr()`** en contexto de atributo.
- **`wp_redirect` → `wp_safe_redirect`** en el redirect legacy del dashboard.
- **41 `in_array` con comparación estricta**, previa revisión de cada lista para confirmar que ninguna mezcla enteros con cadenas.
- **13 `json_encode` → `wp_json_encode`**.
- **Dos parámetros muertos eliminados**: `TAP_Dashboard::paginate::$page_slug` y `TAP_Emails::money::$currency`.

### Added

- **`/* translators: */` en los 132 sitios que faltaban.** Los textos traducibles llevaban huecos `%s`/`%d` sin decir al traductor qué significa cada uno, lo que obliga a adivinar el orden. 137 comentarios quedaban en contexto de plantilla HTML y no podían salirse de `<?php ?>` porque se habrían impreso en la página; esos van en la misma línea justo antes de la función i18n, que es el segundo formato que acepta WPCS. La colocación se verificó con `token_get_all` de PHP: 137 dentro, 0 fuera.
- **`tests/suite_security.php`** (46ª suite): ningún suite anterior cubría escaping ni nonces de formulario.

### Changed

- **Naming**: 25 variables locales en camelCase pasan a snake_case (`$staleRaw`, `$bestScore`, `$tourTypes`, `$parentName`, `$priceKey`, `$mainEntity`). Se dejaron `$bc_col->Type` y `$idx->Key_name`, que son propiedades que devuelve MySQL. `TAP_Payouts::_transition()` pasa a `transition()`.
- **Estilo**: se separan 9 asignaciones encadenadas y 3 asignaciones dentro de condición, que ocultan el efecto secundario detrás de un `if` o de un `return`.
- **Docblocks**: 6 comentarios de documento sin resumen o con resumen en minúscula.
- **`.phpcs.xml.dist`** excluye tres convenciones deliberadas —placeholders sin renumerar, nombres de fichero `class-*.php`, `meta_query`— con su justificación escrita en el propio fichero.

### Audit

Se revisaron y **rechazaron** como falsos positivos los hallazgos que más peso tenían, incluidos los grupos que faltaban por auditar. **No hay inyección SQL activa**: los 198 hallazgos de `PreparedSQL` se agruparon por variable (25 en total) y las cinco sospechosas se verificaron una a una. Los 12 `UnfinishedPrepare` y los 2 `ReplacementsWrongNumber` son el sniff sin ver los placeholders dentro de la variable interpolada; el `array_merge` alinea argumentos y el código es correcto. Los 96 `OutputNotEscaped` son renderers internos que devuelven HTML ya escapado o funciones de WordPress. Los 92 `NonceVerification` se verifican vía `TAP_Dashboard::post_verified`/`post_nonce_ok`, que el sniff no resuelve. Los 26 `UnusedFunctionParameter` son firmas de callbacks de WordPress (shortcodes, `save_post`, `do_action`): quitarlos rompería los ganchos. Los 8 `GlobalVariablesOverride` son el patrón guardar/restaurar de `$GLOBALS['post']`. El `error_log` es el hook `wp_mail_failed` de diagnóstico, los tres `NonEnqueuedScript` son el SDK de PayPal con parámetros de query, y `TAP()` es el accessor público del plugin. Se dejaron sin tocar los 16 `date()` y los 7 `current_time('timestamp')`, porque cambiarlos es semántica de zona horaria y puede desplazar un día en las automatizaciones.

Las 5 `NonSingularStringLiteralText` restantes son las respuestas del chatbot y los chips de preguntas frecuentes, que sí están en el catálogo como entradas curadas —`tools/i18n.sh` lo documenta y las rescata del `msgmerge`.

### Verification

- PHPStan nivel 1 sin errores; `includes-check`, `ajax-nonce-check` 35/35 e `i18n-check` (1825/1825, 0 sin traducir en `es_ES` y `en_US`) en verde.
- Batería E2E **46/46 suites, 0 fallos**, ejecutada tras cada tanda.
- PHPCS: **703 → 521** hallazgos en 41 → 31 ficheros.

## [1.5.15] — 2026-10-12

Static-analysis pass over the whole plugin: the report goes from 1044 to 703 findings, the SQL and escaping audits close, and the invariants they established are locked in a new test suite. No public API changed and no user-visible feature was added.

### Added

- **`tests/suite_security.php`** (46ª suite, registrada en `run.sh`): ningún suite anterior cubría escaping ni nonces de formulario. Fija los invariantes que la auditoría estableció —clave canónica de agencia (D4), pistas de cancelación resolviendo todas las políticas (D13), helpers de nonce compartidos, IDs enteros en los `IN ()`, los 8 sitios de `esc_attr` corregidos y msgids sin renumerar placeholders— para que cualquier refactor que los suelte falle la batería en lugar de llegar a producción.

### Fixed

- **Sanitización de `label`**: las celdas de precio en bloque de `TAP_Pricing` pasaban `label` por `(string)` a secas; ahora `sanitize_text_field`. El resto de campos ya iban casteados a `int`/`float`, y las listas de escalones se parsean a `(int)`/`(float)`.
- **`IN ()` endurecido**: la lista de IDs de agencia de `class-dashboard-money.php` se construía con `implode` sobre valores de la BD; ahora `array_map('intval', …)`.
- **Ocho `esc_attr()`** en contexto de atributo donde una variable se emitía a secas dentro de `class=` o `value=` (`shortcode-account` ×2, `dashboard-content`, `dashboard-money` ×3, `acc-wizard` ×2).
- **`wp_redirect` → `wp_safe_redirect`** en el redirect legacy del dashboard. El destino es `home_url('/mi-cuenta/')`, ya presente en la lista de hosts permitidos; el cambio endurece el código si la URL dejara de ser fija.
- **41 `in_array` con comparación estricta**. Se revisaron las listas antes de convertirlas: todas son literales de cadena (estados, tipos de servicio, hooks de admin, nombres de columna de `SHOW COLUMNS`) o arrays de roles, y las agujas son cadenas o `null`. Ningún caso mezcla enteros con cadenas, que es donde la estricta rompería algo.
- **13 `json_encode` → `wp_json_encode`**: misma salida para entrada válida, pero aplica los filtros `json_encode_pre` y degrada mejor si la codificación falla.
- **Dos parámetros muertos eliminados**: `TAP_Dashboard::paginate` recibía `$page_slug` en 4 call sites sin usarlo, y `TAP_Emails::money` tenía `$currency` con valor por defecto que ningún caller pasaba.

### Changed

- **`.phpcs.xml.dist` excluye tres convenciones deliberadas** —placeholders sin renumerar, nombres de fichero `class-*.php`, `meta_query`— con su justificación escrita en el propio fichero. El informe deja de mezclar deuda con decisiones ya tomadas: 1044 → 760.
- **`phpcbf` aplicado** a 376 errores de formato, excluyendo la categoría `WordPress.WP.I18n` porque su autofix reescribe `%d` a un placeholder numerado, cambia el msgid y rompe todas las traducciones.

### Audit

Se revisaron y **rechazaron** como falsos positivos los hallazgos que más peso tenían. **No hay inyección SQL activa**: los 198 hallazgos de `PreparedSQL` se agruparon por variable (25 en total) y las cinco sospechosas se verificaron una a una —`$lock` ya iba casteado a `int` en su propia función, `$payment_orders` y `$key`/`$col` del instalador son nombre de tabla y array literal. Los dos `ReplacementsWrongNumber` son el sniff sin ver los placeholders dentro de la variable interpolada; el `array_merge` alinea argumentos y el código es correcto. Los 96 `OutputNotEscaped` son renderers internos que devuelven HTML ya escapado o funciones de WordPress, salvo los 8 corregidos arriba. Los 92 `NonceVerification` se verifican vía `TAP_Dashboard::post_verified`/`post_nonce_ok`, que el sniff no resuelve. Los 26 `UnusedFunctionParameter` restantes son firmas de callbacks de WordPress (shortcodes, `save_post`, `do_action`): quitarlos rompería los ganchos. Los 8 `GlobalVariablesOverride` son el patrón guardar/restaurar de `$GLOBALS['post']` al renderizar otros posts dentro de shortcodes. Se dejaron sin tocar los 16 `date()` y los 7 `current_time('timestamp')`: cambiarlos es semántica de zona horaria y puede desplazar un día en las automatizaciones.

### Verification

- PHPStan nivel 1 sin errores; `includes-check`, `ajax-nonce-check` 35/35 e `i18n-check` (1823/1823, 0 sin traducir en `es_ES` y `en_US`) en verde.
- Batería E2E **46/46 suites, 0 fallos**, ejecutada tras cada lote.
- PHPCS: **1044 → 703** hallazgos en 56 → 41 ficheros.

## [1.5.14] — 2026-10-11

Structural quality pass: eight focused classes extracted from the god classes, two real bugs fixed, and the static guards extended. No public API changed and no user-visible feature was added.

### Fixed

- **Propiedad de agencia (D4)**: `TAP_Post_Types` expone `prefixes()`, `agency_meta_key()` y `agency_meta_keys()` como fuente canónica. Los 6 sitios que derivaban `_tap_agency_id` de forma independiente —y divergían entre sí— ahora las usan. *Cambio de comportamiento deliberado*: los listados de equipo (`tap_equipment`) pasan a contar para los límites del plan, a aparecer en los paneles de agencia y en las estadísticas de admin, y a limpiarse al borrar la agencia. SQL del listado con `IN` ahora vía `$wpdb->prepare`.
- **Pistas de cancelación (D13)**: `TAP_Acc_Wizard::acc_cancellation_hint` devolvía la clave inexistente `nonrefund` y una pista en blanco para `strict`. Ahora usa `non_refundable` y *"50% de reembolso hasta 7 días antes de la llegada."*.
- **`ajax-nonce-check` ignoraba comentarios**: `tap_method_body()` trataba toda comilla como apertura de cadena sin saltarse `//` ni `/* */`. Un apóstrofo dentro de un comentario (`PayPal's`) abría una cadena fantasma, desbalanceaba el conteo de llaves y reportaba como *sin cuerpo* un handler existente, **dejándolo sin auditar**. El bucle ahora salta comentarios antes de mirar comillas; cobertura 27/27 → **35/35**.

### Added

- **Ocho clases extraídas** de los god classes, con sus cuerpos movidos *verbatim* y cableadas en el cargador: `TAP_Archive_Query` (144), `TAP_Booking_Stats` (91), `TAP_Acc_Wizard` (1498, desde `class-listing-editor.php`), `TAP_Agency_Media` (256), `TAP_Guest_Checkout` (33), `TAP_Ajax_Dash` (217), `TAP_Refunds` (159), `TAP_Ajax_Commerce` (342).
- **`TAP_Dashboard::post_nonce_ok()` / `post_verified()`**: los 9 manejadores POST del back-office redeclaraban el mismo prologo de verificación de nonce.
- **`i18n-check` valida traducciones**: la guarda solo comprobaba que los msgids existieran; una cadena presente pero sin traducir pasaba inadvertida. Ahora une las líneas de continuación (`msgstr ""` seguido de `"..."`) antes de decidirlo, y omite las entradas plurales.

### Changed

- **Tamaños**: `class-listing-editor.php` 2018 → 538 (−73 %), `class-ajax.php` 2075 → 1052 (−52 %), `class-booking.php` 1649 → 1412, `class-front-dash.php` 1316 → 1115.
- **`commissions_page`** separa el POST (95 líneas, siempre termina en `redirect`+`exit`) del render (292). La firma pública no cambia. `plans`/`subscriptions`/`promotions_page` no se parten: no redirigen tras el POST, emiten el aviso en línea y siguen al marcado.
- **Cotización de habitación**: `TAP_Pricing::get_quote` se pedía dos veces con argumentos idénticos en `TAP_Ajax_Public::quote_price`; ahora se pide una sola vez y el resultado alimenta el total y el desglose.
- **CABecera del plugin** `Version:` corrige el 1.5.7 heredado; todo el código usa `TAP_VERSION`, que es quien gobierna el esquema.

Se revisaron y **rechazaron** tres duplicaciones propuestas tras auditarlas, porque unificarlas habría cambiado comportamiento: los cálculos de noches difieren en su valor por defecto (0, 1 y sin guarda), las dos `csv_cell` tienen contratos distintos (`implode` necesita comillas, `fputcsv` ya cotiza) y los agregados de comisiones son de agencia frente a plataforma.

### Verification

- PHPStan nivel 1 sin errores; `includes-check`, `ajax-nonce-check` 35/35 e `i18n-check` (1823/1823, 0 sin traducir en `es_ES` y `en_US`) en verde.
- Batería E2E **45/45 suites, 0 fallos**, ejecutada tras cada lote.
- Los métodos extraídos se contrastaron contra su revisión previa en git: 8 de 9 idénticos byte a byte, y el noveno solo cambió `private`→`public`. Sin código muerto entre las clases nuevas.

## [1.5.13] — 2026-10-10

### Added

- **`Makefile`**: targets reproducibles `install`, `analyse`, `lint`, `lint-fix`, `audit-security`, `test`, `i18n`, `i18n-check`, `ajax-nonce-check`, `includes-check` y `check` (puerta local completa).
- **Guardias estáticas** (PHP puro, sin dependencias; se ejecutan en CI y fallan el build):
  - `tools/i18n-check.php` — un string traducido usado en PHP debe existir en los catálogos (hoy 1823/1823).
  - `tools/ajax-nonce-check.php` — todo handler `wp_ajax_*` debe verificar un nonce (hoy 27/27).
  - `tools/includes-check.php` — todo fichero de `includes/` debe estar cableado en el cargador (hoy 46/46), para que un fichero de clase nuevo no acabe en fatal en runtime.
- **`tools/phpcs-security.xml`** versionado y target `make audit-security`: informe PHPCS solo de seguridad/DB, sin las reglas de formato.

### Changed

- **`TAP_Ajax_Public`**: se extraen los 5 handlers AJAX de solo lectura (`search_services`, `calculate_booking_total`, `get_public_pricing`, `search_suggestions`, `get_rooms`) a `includes/class-ajax-public.php`. `TAP_Ajax` baja de 2075 a 1773 líneas y queda con los handlers que escriben, más fáciles de auditar. Cuerpos movidos verbatim y los 10 `add_action` redirigidos.
- **Escapado**: 24 `_e()` → `esc_html_e()` y 3 `echo __(literal)` → `esc_html__()` en renderers (`class-discounts.php`, `class-metaboxes.php`, `class-shortcode-account.php`); el resto de salidas marcadas por WPCS ya estaban escapadas.
- **README**: sección *Development & QA* ampliada con los targets de make y las guardias.

### Verification

- PHPStan nivel 1 sin errores; PHPCS seguridad 1393 → 1171 errores.
- Batería E2E **45/45 suites, 0 fallos** tras el escapado y el refactor.
- Cada guardia nueva pasó su prueba negativa (simular el fallo y comprobar que la detecta).

## [1.5.12] — 2026-10-09

### Added

- **Toolchain de calidad**: `composer.json` con PHPStan 2 (nivel 1, stubs WordPress) y PHPCS-WPCS; `phpstan.neon.dist`, `.phpcs.xml.dist` (estándar WordPress acotado a corrección/seguridad/DB/i18n), `tools/lint.sh` y workflow de CI (`.github/workflows/ci.yml`, PHPStan bloqueante + PHPCS informativo).
- **`tools/i18n.sh`**: regenera el POT con `wp i18n make-pot` y refresca/compila los catálogos `es_ES`/`en_US`, rescatando las entradas curadas que `msgmerge` marca como obsoletas (strings del chatbot).

### Changed

- **Seguridad — CSRF**: `tap_search_services`, `tap_calculate_booking_total`, `tap_get_public_pricing`, `tap_search_suggestions` y `tap_get_rooms` verifican ahora el nonce; `tap_create_booking` pasa a `check_ajax_referer` y los callers JS envían el nonce que faltaba.
- **Seguridad — entrada**: `wp_unslash()` en las lecturas de `$_POST`/`$_GET` que se pasaban a `sanitize_*` (~105 llamadas), `(int) ($_POST[...])` → `intval()`, y saneo en la frontera de leads, planes, camas, itinerario, `tap_action` y `status` de redirección. Las verificaciones de nonce manuales envuelven el valor en `sanitize_text_field` + `wp_unslash`.
- **Chat**: el polling se pausa con la pestaña oculta (`visibilitychange`) y aplica backoff exponencial (15 s → 120 s) ante fallos de red, en el dashboard y en el voucher de la reserva.

### Fixed

- `TAP_Booking` inicializa `$booking_id` antes del bloque `try` (PHPStan nivel 1).
- Se verifica de nuevo la inyección SQL: las consultas dinámicas ya usaban placeholders `prepare()`/`intval`, y las salidas marcadas por WPCS son literales traducidos, no datos variables.

## [1.5.11] — 2026-10-08

### Added

- **Chat en vivo (auto-refresh)**: el hilo del huésped se refresca solo (nuevo endpoint `tap_chat_client_thread`, priv + nopriv) y la agencia obtiene un contador global de no leídos (`tap_dash_chat_unread` + badge rojo en la nav *Operaciones*, oculto a empleados). El polling (cada 15 s) solo reemplaza el hilo cuando cambia el número de mensajes.
- `TAP_Chat::unread_total_for_agency()` (total de mensajes del huésped sin leer en todas las reservas de la agencia) y `TAP_Chat::last_id()`.
- `suite_chat` cubre los nuevos endpoints y el total global por agencia.
- i18n: nueva cadena de conversación vacía en ambos catálogos.

### Changed

- `ajax_chat_thread` devuelve ahora `count` y `last_id` para el refresco selectivo.

## [1.5.10] — 2026-10-08

### Added

- **Emails de flujo**: `TAP_Emails::on_payout_failed` avisa a la agencia cuando una liquidación no llega a completarse (dispara en `tap_payout_failed` y anexa el motivo a la nota); `on_chat_message_sent` avisa a la contraparte del chat por reserva (huésped → agencia y agencia → huésped).
- **Analytics — embudo de reservas**: `TAP_Analytics::booking_funnel()` deriva 4 etapas de tablas existentes (vistas de listados → reservas creadas → confirmadas → pagadas) con conversión por paso y % del total, en la página de Analytics respetando el filtro de meses.
- `suite_analytics` cubre el render y la forma de los datos del embudo; `suite_emails` cubre ambos hooks de email.

### Changed

- `TAP_Payouts::fail()` lee la nota existente para anexarla en lugar de sobrescribirla.

### Fixed

- **i18n**: POT regenerado (1818 msgids) y catálogos en_US (2031) / es_ES (2073) puestos al día (el en_US estaba congelado en v1.5.5). Se conservan por unión los msgids que `make-pot` marca obsoletos (strings del chatbot vía `__($spec['reply'])`) para no romper traducciones en runtime.

## [1.5.9] — 2026-10-08

### Added

- **Mensajería huésped ↔ agencia por reserva** (`TAP_Chat` + tabla `tap_chat_messages`): sección "Mensajes con tu agencia" en el voucher (cliente o huésped verificado por email), y en el back-office de agencia un botón *Chat* con badge de no leídos + fila expandible en la tabla de reservas. AJAX `tap_chat_client_send` (nopriv con guard de propiedad) y `tap_dash_chat_thread`/`tap_dash_chat_send`.
- Lectura **por lado**: `mark_read` solo limpia lo escrito por el otro bando y `unread_for` cuenta los mensajes del bando contrario.
- `TAP_Booking::user_can_manage_booking()` como guard de propiedad reutilizable.
- `suite_chat` (validación, persistencia, orden, no-leídos cruzados, guardas de propiedad y render del voucher).

## [1.5.8] — 2026-10-08

### Added

- **Wizard B2B de alojamiento (5 pasos)** en el back-office de agencia: Información → Unidades → Precios y disponibilidad → Políticas → Publicar, con calendario de precios/disponibilidad (`agency-calendar.js`/`.css`) y carga de imágenes. `TAP_Pricing` refactorizado en núcleo compartido (`month_data`, `save_cell`, `can_manage_room`) con nuevos endpoints de agencia `tap_agency_get_pricing`/`tap_agency_save_pricing` (single o bulk).
- **Retry de pago por saldo restante**: nueva columna `amount_paid`; `record_paid_capture()` acumula lo abonado y completa al alcanzar el total; `create_order()` cobra solo el saldo pendiente y rechaza `already_paid` (protege contra recobrar el total).
- **Auto-cancel de `request` sin respuesta** y **motivo de rechazo**: nueva columna `cancel_reason`, persistida al cancelar/rechazar y mostrada al huésped y en el back-office; los emails de cancelación incluyen el motivo.
- **Landing / SEO (tema)**: hub de conocimiento, hero con vídeo (Pexels) y schema (`Organization`/`WebSite`/`FAQPage`/`BlogPosting`).

### Changed

- **Refactor — división de god-classes**: `TAP_Shortcodes` (4598 líneas) → `TAP_Listing_Editor`, `TAP_Shortcode_Search`, `TAP_Shortcode_Booking`, `TAP_Shortcode_Account` + core de helpers; `TAP_Dashboard` (2266 líneas) → `TAP_Dashboard_Bookings`, `TAP_Dashboard_Money`, `TAP_Dashboard_Content`, `TAP_Dashboard_Insights`, `TAP_Dashboard_Settings` + core.
- **Máquina de estados del dinero**: `completed` + pagada ya no puede pasar a `cancelled` (solo a `refunded`); `mark_paid` de admin cubre reservas `completed` atascadas en pago `pending`/`partial`/`failed` (idempotente).
- **i18n**: idioma fuente ES unificado en labels, cabeceras CSV y privacidad (`__()`).
- Rendimiento de roles: `TAP_Roles::setup` corre una sola vez por versión del catálogo.

### Fixed

- `ajax_get_pricing` exige `can_manage_room` (antes exponía precios/calendario de alojamientos ajenos solo con el nonce).
- Seeds `seed_tour_types`/`migrate_tour_difficulty` corren una vez (antes ~24 queries por request vía `init`).
- Índices + backfill idempotente (`tap_bookings(agency_id, created_at)`, `tap_reviews(...)`, `commission_payments(status)`); autocompletado con `LIKE 'prefijo%'`; `wp_count_posts` del dashboard cacheado 10 min; validación y `LIMIT` en REST.
- Emails que faltaban: cancelación (huésped + agencia), pago aprobado (agencia), payout solicitado (admin) y refund retry (admin).
- `add_meta_box` en front-end y rewrite rules del tema (`/accommodation/`, `/tour/`, `/destination/` devolvían 404).

## [1.5.7] — 2026-09-18

### Added

- **`uninstall.php`**: full cleanup on plugin deletion (drops all `tap_*` tables after schema checks, clears cron hooks, deletes `tap_%` options/transients, removes the plugin roles and capabilities, and deletes CPT posts/meta/term relationships unless `tap_uninstall_keep_content` is set).
- **GDPR (privacy) compliance for leads**: the lead form now requires explicit consent (`tap_privacy_consent`); `TAP_Leads::submit()` rejects missing consent with `lead_consent_required` and stores it via `TAP_Privacy::record_consent($email, 'lead')`. WordPress Privacy exporters/erasers now cover bookings, leads, consents and reviews (erasure anonymises guest data on user-linked bookings, deletes guest bookings, leads and consents).
- **Agency booking-code cancellation**: guests can cancel with their `booking_code` + email (high-entropy flow), with the legacy `booking_id` + email fallback for older bookings.
- **Idempotent payment ledger**: PayPal refunds/orders are recorded in `tap_payment_orders` (UPSERT by `paypal_order_id`), live refunded-status sync, and pending refunds are retried every day by cron.

### Changed

- **Performance (Lote D)**: paid analytics views are recorded deferred on `shutdown` (non-blocking `INSERT ... ON DUPLICATE KEY UPDATE`), `listing_views` is capped, calendar pricing is fetched in a single batch AJAX call (`tap_get_public_pricing` with `room_ids`, one meta pre-fetch) instead of one request per room, admin assets load on CPT edit screens too, and the `[tap_search_results]`, `[tap_featured_services]` and `[tap_agency_services]` shortcodes use a single indexed main query (active/featured/agency flags resolved with one `wp_postmeta` scan) instead of an N-way meta JOIN. Listing images render with `loading="lazy"`/`decoding="async"`.
- **Security (Lote B)**: stored-XSS sinks in the public search, autocomplete and map popups escape output client-side; agencies can only publish listings they can publish (otherwise `pending`); agency staff can no longer cancel/refund paid bookings (admin-only); verified reviews and the auto-complete of past bookings require `payment_status='paid'`; auto-confirm applies only outside `request` booking mode; role capabilities use the correct plural (`tap_agencies`); moderation admin actions require `manage_options`; CSV exports neutralise spreadsheet formula injection; the `_tap_tap_accommodation_agency_id` meta key typo is fixed to `_tap_acc_agency_id`.
- **Automations/emails**: `TAP_Emails::send()` returns the real result of `wp_mail`, reminder/pre-arrival/review/expiry emails propagate it, and the automation cron runs in bounded batches (100 per task) with cursors and 60-day log pruning.

### Fixed

- Version bumped to 1.5.7 (triggers idempotent schema migrations).

## [1.5.6] — 2026-09-16

### Fixed

- **Fresh-install DB broken**: `tap_bookings` was created without the `guest_name` column, yet the migration queued `ADD COLUMN guest_email ... AFTER guest_name` — every new install crashed with MySQL error 1054. `guest_name` is now in the base `CREATE TABLE` and a guarded `ALTER ... AFTER client_id` migrates existing installs first.
- **`mark_paid` restricted (office money integrity)**: agencies can no longer mark their own bookings as paid (previously any agency could flip `payment_status` and earn owed commission without real collection). The operation now requires `manage_options`, a `confirmed` booking and a non-refunded payment; it also runs as a single atomic conditional update and ignores already-paid bookings, so repeat submissions cannot re-fire `tap_payment_completed`.
- **PayPal capture double-charge (C1)**: `capture_paypal_order` now refuses to capture when the PayPal order maps to no booking (instead of charging and still answering "Payment completed successfully!"), and is idempotent: an already `paid` booking returns success without a second capture, and non-payable statuses (`refunded`, etc.) are rejected.
- **Webhook replay / commission re-earning (C2)**: booking captures now go through `TAP_Booking::record_paid_capture()`, a single atomic + idempotent path (conditional `UPDATE ... WHERE payment_status = prior`), used by both the AJAX capture and `handle_capture_completed`. A replayed capture event (same `capture_id`) or double click can no longer re-mark a booking paid or re-owe the agency commission.
- **Version bumped to 1.5.6.**

### Removed from 1.5.5 (claims that do not match the code)

- `_tap_processed` webhook marker, transactional cancellation/refund webhooks, `GET_LOCK` refund-vs-capture serialization, and the "3011 visible in back-office" alert are **not implemented**; those bullets were overclaims and have been corrected below.

## [1.5.5] — 2026-09-12

### Added

- **Fase 1 — Integridad del dinero (refunds reales + reconciliables):**
- **Gateway failure safeguard**: when the PayPal capture fails (via AJAX or REST), the booking is rolled back instead of blindly setting `payment_status = paid`; the payment row is removed or re-acquitted, and a new payment can be retried.
- **Offline (manual) refund**: refunds set by the admin now create a real ledger `refund` line whose amount is subtracted from net; `net_totals` moved to `payment_status = paid` only, so settlements can be recomputed precisely and are auditable.
- **Admin CSRF protection**: `suite_refunds` asserts `check_admin_referer` usage on the admin refund action (see 1.5.6 for the refund-vs-capture serialization that remains open).
  - **Books closed**: `_tap_payment_details` and `_tap_room_beds`/`_tap_room_amenities` now persist JSON with `JSON_UNESCAPED_UNICODE` — the previous `wp_json_encode` output was being stripped of its `\u` escapes by the DB layer, silently corrupting accents in Spanish amenities/beds/payment names (a real production data-integrity bug).
- **Fase 3 — Producto para agencias (front-editor completo):**
  - Front-end listing editor (shortcode managed by the agency panel) now lets agencies set the **featured image** and a **gallery** via URL (server-side `sideload()` into the media library with extension/type validation), and a **full room editor**: description, floor, amenities (comma separated, deduplicated/trimmed), bed builder (add/remove rows from `bed_types()`), thumbnail and gallery per room.
  - **Server-side price guard**: any number field whose key contains `price` (including legacy `price_per_night`) must be greater than 0 in `save_listing_data`, protecting catalog pricing.
  - **Employee hardening**: `tap_agency_employee` users are denied booking operations server-side (`agency_booking_action` returns `no_agency` unless `manage_options`), and the back-office operations table renders **read-only for employees** instead of dead buttons.
  - `agency_save_room` refactored into a testable core (`TAP_Ajax::save_room_data`) that returns an id or `WP_Error` (`no_title`, `invalid_room`, `invalid_price`, `save_failed`).
- **Tests (run.sh battery now 38 suites, all PASS):** new `suite_refunds` (34 asserts: gateway-failure rollback, offline refund, webhook idempotency, CSRF, `GET_LOCK`) and `suite_front_editor` (asserts the whole F3 stack: featured/gallery sideload, room save/scan/bed builder, amenities normalization, price guard, employee restrictions, read-only ops table).
- **i18n:** 12 new strings (room editor, price guard, employee read-only marker) added to both catalogs (es_ES identity / en_US translation); `.mo` recompiled (`msgfmt --check` OK).

## [Unreleased] — post-1.5.3 improvements

### Added

- **Fase 16b — Unificação del back-office de agencia en un solo panel (T9, v1.5.4):**
  - New professional **Resumen** section in `/mi-cuenta/` for agencies: agency header (name, verified badge, commission rate), plan summary (subscription status, listing capacity), 12-card stats grid (bookings, revenue, commission, net, owed/disputed/settled), listing counts by type, recent bookings, and a leads inbox with CSV export. Employees see a reduced overview (no finances/leads).
  - **Consolidation**: `/dashboard/` (the legacy `[tap_dashboard]` page "Panel de Agencia") now issues a **301 redirect to `/mi-cuenta/`**, and all plugin links (welcome/approval emails, agency-register AJAX redirect, chatbot, manage-listings login prompt, register shortcode) point to the unified back-office. `TAP_Shortcodes::agency_panel()` remains for backward compatibility only.
  - Tests: `suite_back_office` extended with overview assertions (stats grid, quick actions, employee gating, 301 hook, no legacy `/dashboard/` links). Full battery **36/36 suites PASS**.
  - Plugin version bumped to **1.5.4**.

- **Fase 16 — Agency back-office: operaciones + finanzas + liquidaciones (T9, v1.5.3):**
  - New `[tap_front_dash]` sections **Operaciones** (`bo-operations`) and **Finanzas** (`bo-finances`), rendered by `TAP_Front_Dash` for agency administrators; agency employees see only Resumen + Operaciones.
  - `TAP_Booking::agency_booking_action($booking_id, $action)` centralises agency-side operations: `confirm`, `complete`, `mark_paid` and `cancel`; the shared `apply_cancellation()` ensures policy-based penalties and commission voiding are identical for client and agency cancellations.
  - `TAP_Payouts::request($agency_id, $method, $note)` allows agency administrators to self-request a payout for all `owed` commissions; bookings stay `owed` until an admin calls `complete()`, which now also flips `commission_status` from `owed` → `paid` for every booking in the payout.
  - New `source` column on `tap_commission_payments` distinguishes settlements created by the admin (`source='admin'`) from those requested by the agency (`source='agency'`).
  - Front-office JS wiring in `dashboard.js` for `.tap-bo-api` action buttons (confirm/complete/mark_paid/cancel) and the `#tap-bo-payout` payout-request form; i18n labels included.
  - Tests: new `suite_back_office` (41 asserts) covers ownership isolation, confirm→complete flow, mark_paid commission hook, agency cancellation policy, payout request/complete/cancel lifecycle and the new front-office sections + wiring. Full battery **36/36 suites PASS**.
  - Plugin version bumped to **1.5.3**.

- **Fase 15 — Server-side price authority & input hardening (T8, v1.5.2):**
  - `TAP_Booking::create()` is now **authoritative for money**: `total_amount`, `booking_fee` and `client_id` are never trusted from client input. Totals are always recomputed from `calculate_price()` (catalogue price, dates, guests, room) plus the server-derived `get_booking_fee()`; the booking is always attributed via `get_current_user_id()` (or `client_id = 0` for guest checkout).
  - REST `POST /tap/v1/booking` no longer requires (or honours) a client-supplied `total_amount`, closing the vector that let any authenticated user store arbitrary/zero-priced bookings; `privacy_consent` remains mandatory.
  - The web AJAX flow was already safe (it re-derives prices server-side) and is unchanged.
  - Audit confirmed `TAP_Promotions` is a featured/boost engine (`get_price()` returns the featured price option) with no discount layer inside `calculate_price()` — no pricing rules to reconcile.
  - Tests: new `suite_price_authority` (17 asserts) proves forged `total_amount=0.01`, `booking_fee=999` and spoofed `client_id` are rejected/ignored both in `create()` and via REST; `suite_attribution` now simulates a logged-in client (faithful to the real flow), `suite_dashboard` seeds its own booking (removing reliance on ambient data), and `suite_rest`/`suite_guest_checkout` expectations were derived from server computation. Full battery **35/35 suites PASS**.
  - Plugin version bumped to **1.5.2**.

- **Fase 14 — Booking lifecycle & cancellations (T7, v1.5.1):**
  - **Cancellation policies with penalties**, resolved per service with a clear priority: listing metadata (`_tap_cancellation_policy`) → legacy accommodation metadata (`_tap_acc_cancellation`) → per-service-type setting → `flexible` default.
    - `flexible`: 100% refund if cancelling at least 24h before check-in.
    - `moderate`: 100% up to 5 days before, 50% between 2–5 days, 0% below 2 days.
    - `strict`: 50% up to 7 days before, 0% after.
    - `non_refundable`: 0% always.
  - New columns on `tap_bookings`: `refund_amount`, `refund_percent`, `cancellation_policy`, `refunded_at` (idempotent migration). Client cancellations now store the computed refund and only flip `payment_status` to `refunded` when money is actually returned.
  - **Booking status state machine** in `TAP_Booking::update_status()`: `request → pending/confirmed/cancelled`, `pending → confirmed/completed/cancelled/refunded`, `confirmed → completed/cancelled/refunded`, `completed → refunded/cancelled`; `cancelled`/`refunded` are terminal. Transitions are filterable via `tap_booking_status_transitions` and reject illegal moves with a `WP_Error`.
  - **Auto-complete after check-out**: `complete_past_bookings()` converts confirmed bookings whose `check_out` has passed to `completed`, riding the existing hourly `tap_maintenance_hook` and toggleable via the new `tap_booking_auto_complete` option.
  - **Commission lifecycle corrected**: bookings now earn commission only after payment (`tap_payment_completed` → `mark_commission_owed()`) and cancel/refund voids any still-owed commission (`void_commission()`), while never touching disputed or already-settled amounts. Agency settlement and self-service totals only count `payment_status='paid'` bookings that aren't cancelled/refunded.
  - Settings UI section "Cancellation policies" with a policy selector per service type + auto-complete toggle; cancellation emails include the applied policy/refund amount; `my_bookings` and the voucher page show the applied refund; the agency ledger shows `—` for voided commission.
  - New `suite_booking_lifecycle` (60+ asserts) covers policy resolution, refund tables, client-cancel penalties, state-machine guards, auto-complete, commission void/payable rules and settlement filtering. Full battery **34/34 suites PASS**.
  - i18n: ~45 new translatable strings in both catalogues (compiled to `.mo`); plugin version bumped to **1.5.1**.

- **Fase 13 — Role dashboards (T6, v1.5.0):**
  - New unified `/mi-cuenta/` hub (`[tap_front_dash]` shortcode) with role-based routing:
    - **Anonymous** users get a styled login card with signup CTA.
    - **Clients** (`tap_client`) get a full personal dashboard: overview (stat cards for total/upcoming/recent bookings and total spent), bookings list with per-status actions (details, pay, review, cancel), favorites grid, and reviews manager.
    - **Agencies** (`tap_agency_admin`/`tap_agency_employee`) get the existing agency panel wrapped in a color-coded sidebar (employees see a reduced nav).
    - **Administrators** are pointed to the WP admin panel.
  - New class `TAP_Front_Dash` (`includes/class-front-dash.php`) with pure-method rendering, `esc_html()`/`esc_url()` everywhere and a nonce on every AJAX mutation.
  - Dashboard assets: `assets/css/dashboard.css` (sidebar, stat cards, booking/favorite/review cards, empty states, status badges, 100% responsive) and `assets/js/dashboard.js` (AJAX cancel-booking, toggle-favorite, delete-review with confirmations).
  - AJAX endpoints with ownership checks: `tap_dash_cancel_booking`, `tap_dash_toggle_favorite`, `tap_dash_delete_review` — all via `check_ajax_referer` and scoped to the logged-in user's own rows.
  - `agency_panel()` made public so `TAP_Front_Dash` can reuse the existing management UI.
  - New `suite_dashboard` (35 asserts) validates role routing, per-role nav, client sections, asset registration, AJAX hooks and nonce wiring.
  - i18n: +45 translatable strings in both `es_ES` and `en_US` catalogues (dashboard sections, actions, JS confirmations), compiled to `.mo`.
  - Plugin version bumped to **1.5.0**.

- **Fase 12 — Base content & SEO (T5, v1.4.9):**
  - Seeded the production site with real content for Costa Rica's Lago Arenal region:
    - **Services:** 6 tours, 2 transports, 1 boat, 2 packages, 1 equipment — each with GD-generated cover images, approved-agency assignment, location terms, pricing and SEO descriptions.
    - **Accommodations:** 6 existing listings enriched with agency, price-per-night, SEO descriptions and thumbnails.
    - **Destinations:** Nuevo Arenal, Lago Arenal, La Fortuna and Río Celeste as child terms under their parent regions, each with GD-generated cover images.
    - **Blog:** 8 seed articles with categories (Destinos, Aventura, Consejos de viaje, Cultura y gastronomía) and GD cover images.
    - **Pages:** Cómo Funciona, Términos y Condiciones, Blog — all with SEO descriptions and GD covers.
    - **Menus:** Primary Menu (12 items including destination sub-menu) and Footer Menu rebuilt with real page links.
  - New theme templates:
    - `taxonomy-tap_location.php` — SEO-facing destination landing page with hero, breadcrumbs, `[tap_services location=…]` grid, child-destination cards and itinerary CTA.
    - `home.php` — blog index with post-card grid and pagination.
    - CSS blocks for `.tap-dest-*` and `.tap-blog-*` in theme `style.css`.
  - New `suite_content` (28 asserts) validates all seeded content, menus, reading options, i18n and WP 7.1 compatibility.
  - Full battery **32/32 suites PASS**; live smoke: home, tours, destinations, blog, individual tour/accommodation/agency detail pages all 200 / 0 PHP warnings.

### Fixed

- **Payout/settlement integrity (T7):** the admin settlement select and the agency commission totals over-counted — they only filtered by `commission_status='owed'`, so unpaid and cancelled/refunded bookings still showed as collectable commission. Both paths now require `payment_status='paid' AND status NOT IN ('cancelled','refunded')`.
- **WP 7.1 compat (`setup_postdata` global `$post` regression):** WordPress 7.1 changed `setup_postdata()` to no longer set the global `$post` variable. This broke all plugin shortcodes (`tap_services`, `tap_service_detail`, `tap_featured`) which relied on `the_title()`, `the_permalink()`, `the_post_thumbnail()` etc. reading the global. Fixed in `class-shortcodes.php` by explicitly setting `$GLOBALS['post'] = $post` after each `setup_postdata()` call and restoring the previous global after the loop — all three locations patched with backup/restore guards.
  - Symptom: destination pages showed the same service card 9 times; tour detail pages showed empty titles and broken links; blog index showed no posts.
  - Verified on WP 7.1 / PHP 8.3.6.
- **Dashboard review dates (T6):** the client reviews section previously called `get_comment_date()` with an object that wasn't a `WP_Comment`, producing a PHP warning. Reviews now render their date from the review table's own `created_at` column. Also made `TAP_Shortcodes::agency_panel()` public so the front dashboard can reuse the management panel.

- **Fase 11 — Internal automations (T4, v1.4.8):**
  - New `TAP_Automations` + `tap_auto_hook` daily WP-Cron task with four independently toggleable workflows, each with an option-backed sent-log so nothing is actioned twice:
    1. **Payment reminders** — guests with `pending`/`request` bookings that never got paid (window between `tap_payment_reminder_hours` and the stale-booking cutoff, which now safely tolerates an empty stored value).
    2. **Pre-arrival messages** — guests with confirmed bookings whose check-in starts within 48h (code + voucher link).
    3. **Post-stay review requests** — guests whose completed stay ended 2–14 days ago (review link via `?tap_review=`).
    4. **Expiry warnings** — agencies whose active plan subscription or featured listing ends within N days.
  - Wired the previously orphaned `TAP_Emails` notification hooks: `tap_payment_failed`, `tap_payment_refunded`, `tap_dispute_opened`, `tap_dispute_resolved`, `tap_payout_completed`, `tap_payout_cancelled` (agency notified of the payout outcome), `tap_subscription_requested`, `tap_promo_requested` (both admin), plus a contact-form auto-reply to the lead (`tap_auto_lead_ack`, on by default).
  - New platform settings section **Automations** (`register_setting` + settings page deltas) with the toggles and thresholds; cron is cleared on plugin deactivation.
  - i18n: 58 new strings compiled into both `.mo` catalogs (handlers + automation emails + settings labels).
  - QA: new `suite_automations` (17 asserts) added to the battery — full battery **31/31 suites / 773 asserts PASS** in `travel`; live home verified 200 / 0 PHP warnings.

- **Fase 10 — Mobile-first hardening (T2):**
  - Full responsive audit of every front-end surface (theme templates + plugin `public.css`/JS).
  - Data tables (My Bookings, agency Settlements, booking voucher) wrapped in `.tap-table-scroll` so they scroll horizontally instead of overflowing on phones.
  - Hero search bar no longer clips its controls between 481-700px (fields wrap and the button goes full-width); the mobile hero-height override was being silently defeated by a later `80vh` base rule — fixed.
  - Itinerary cards stack their media block on top and budget inputs fill the width on phones; accommodation gallery no longer forces a huge `380px` image min-height on mobile.
  - Reviews summary and review items wrap/stack on narrow screens; categories grid collapses to 2 columns between 481-600px.
  - Unified the `.tap-status-*` palette (pending/confirmed/paid/completed/cancelled/refunded/unpaid) to the design tokens used on booking cards, so the same status looks identical across the whole UI.
  - QA: full battery **30/30 suites / 756 asserts PASS**; live renders (home, wizard, voucher, my-bookings) verified with 0 PHP warnings.

- **Fase 9 — Landing (T1) + Itinerary Builder (T3):**
  - **T1 Landing:** new `front-page.php` — bilingual modern landing (hero+search with parallax `.tap-hero-bg` and `tap-hs-*` autosuggest), stats strip, "explore by interest" chips (real `tap_tour_type` terms), selected experiences (real content, E2E fixtures filtered, per-type price + rating), 3-step itinerary CTA, verified agencies, approved reviews, articles, agency CTA; `.tap-landing-*` scoped CSS in theme `style.css` (mobile-first, tokens, no JS needed for visibility); every section hides when its data is empty. CTA now links to the itinerary builder page (`/armar-mi-viaje/`).
  - **T3 Itinerary builder (v1.4.7):**
    - `TAP_Itinerary` + `[tap_itinerary_builder]` shortcode: interactive wizard 1) interests (`tap_tour_type`/`tap_service_cat`) → 2) destinations (`tap_location`, 2-level) → 3) budget range + service types → matching results.
    - Matching reuses canonical keys (`TAP_Promotions::keys_for_type` active flag, `TAP_API::get_price_key`), tax queries on established taxonomies, numeric price band, approved-agency exclusion, featured/rating/date ordering.
    - Progressive enhancement: JS (AJAX `tap_itinerary_search`, nonce-checked) uses localStorage for "Mi itinerario"; without JS a plain GET renders the same results server-side. Relaxed fallback (drops interests, keeps destination+price) when strict yields zero.
    - Shareable `?itin=<id,id>` view: saved itinerary summary with per-service CTAs, estimated total and print.
    - `assets/js/itinerary.js` + `.tap-itin-*` styles in `public.css`.
  - i18n: 36 new builder strings authored in both catalogs (+44 T1 landing strings earlier); `.po` de-duplicated, `.mo` recompiled.
  - QA: new `suite_itinerary` (31 asserts); full battery **30/30 suites / 756 asserts PASS** on travel; live ES/EN renders (wizard, no-JS GET empty-state and share view) verified with 0 PHP warnings.

- **Fase 8 — full i18n coverage + QA (v1.4.6)**:
  - Closed every translation gap across both catalogs: re-extracted all 1,349 runtime strings from the plugin (domain-matched), kept the ES→EN (`en_US.po`) and EN→ES (`es_ES.po`) catalogs fully translated — 492 brand-new bilingual strings authored (placeholders `%s`/`%1$s` and inline HTML preserved), plus 329 English-identity entries in `en_US` and 527 Spanish-identity entries in `es_ES`; every string in the plugin now exists in both catalogs (0 missing).
  - `.po` books rewritten with correct quote/backslash escaping and de-duplicated by unescaped `msgid` (first definition wins) so `msgfmt --check` compiles clean; both `.mo` recompiled and verified at runtime in ES and EN modes (`TAP_Localization::set_lang`).
  - Plugin header `Version: 1.4.6` synced with `TAP_VERSION`.
  - Full battery **29/29 suites / 725 asserts PASS** on travel.
  - **Hotfix:** `TAP_Privacy::ensure_privacy_page()` now guarantees a `WP_Rewrite` instance before `wp_insert_post()` — a fresh-install migration (which runs on `plugins_loaded`, before rewrites exist) used to die with `Call to a member function get_page_permastruct() on null`. Reproduced on ivanchodev (rollback to 1.4.5 + page deletion) and verified the migration recreates the privacy page; both installs green **29/29** (commit `9ab9008`).

- **Fase 7 — Ley 8968 personal-data protection (v1.4.6)**:
  - New `TAP_Privacy` (`includes/class-privacy.php`): public **Privacy Notice** page (`[tap_privacy]`, shortcode-rendered policy covering the 8 Ley 8968 sections: data controller, data collected, purpose/legal basis, retention, transfers, rights, cookies, notice updates) plus an **ARCO request form** (access, rectification, update, erasure, opposition, consent withdrawal) handled via `admin_post` with nonce and consent logging.
  - **Consent capture** enforced everywhere personal data is submitted: booking creation (AJAX + REST `tap/v1/booking`), agency registration and the theme templates all require the consent checkbox; each consent is recorded in `wp_tap_consents` (`tap_privacy_consent` param, `TAP_Leads`/booking payloads) and refusal blocks the operation with a translated message.
  - New `wp_tap_consents` + `wp_tap_privacy_requests` tables (installer/migrate, `tap_version` 1.4.6) and an admin **Privacidad** panel (`Travel Platform`, `tap_manage_settings`) with Pending/Handled request tabs, consent log and privacy contact email setting.
  - Emails (booking flow, agency lifecycle) now carry a privacy note + data-rights contact footer.
  - `suite_privacy` (44 assertions) covering consent gating, ARCO submission/marking, admin render, email footer and page auto-provision; battery **29/29 / 725 asserts**.

- **Fase 6 — payouts & disputes (v1.4.5)**:
  - Settlement lifecycle `pending → completed|cancelled` in `wp_tap_commissions` (`paid`/`paid_at` columns): cancelling a settlement returns the commissions to "por cobrar"; admin **Comisiones** panel gains settlement selection, confirm/cancel and CSV export.
  - **Traveler disputes** freezing the commission (`disputed`) from the booking voucher and resolved for/against the agency or withdrawn; new `wp_tap_disputes` table, admin **Disputas** panel and agency-facing "Disputas de tus reservas" section.
  - `suite_disputes` green; TAP_VERSION 1.4.5.

- **Fase 5 — verified reviews (v1.4.4)**:
  - Only guests with a confirmed/completed booking can review (`TAP_Reviews` eligible/latest/match server-side); reviews are stored `is_verified=1` and carry a **"Reseña verificada"** badge on the front-end and admin; `get_reviews` no longer leaks email or moderation fields.
  - Migration adds `is_verified` column; `suite_reviews_verified` green.

- **Fase 4 — Lote C: public support-chat widget, i18n and phase close**:
  - New `[tap_chatbot]` shortcode (`TAP_Shortcodes::chatbot`, bufferized return): self-contained collapsible `.tap-chat` block (role=dialog, `aria-hidden` panel, focus handling) with 5 translated quick-question chips, bilingual placeholder/send labels and a `tapI18n` bundle (`chatLabel`, `chatOpen`, `chatClose`, `chatPlaceholder`, `chatSend`, `chatIntro`, `chatThinking`, `chatError`).
  - `public.js` `Chat` module: toggle + caret state, keyboard-safe send, AJAX POST to `tap_chatbot_message` (nonce), DOM-safe message rendering (no user input through `innerHTML`), thinking/error states and graceful rate-limit handling; widget CSS in `public.css` matching the audit visual language.
  - 8 new catalog entries (EN→ES + ES→EN) validated through the `dictionaries.py` / `gen_mo.py` / `msgfmt --check` pipeline (0 missing / 0 duplicates) and shipped as `.po` + `.mo`.
  - `suite_chatbot` widget checks: shortcode registered, skeleton (role/labels), 5 chips, ES placeholder, ES/EN chip translation, unique DOM ids across two instances. Full battery **20/20** on travel and ivanchodev, migrations on `1.4.2` in both, 0 residue.
  - Docs closed: `USER_GUIDE` (Support chat), `DEVELOPER_GUIDE` (chatbot + moderation sections, 20-suite battery, `tap_chatbot_provider` hook), `FASE4_PLAN` marked complete.

- **Fase 4 — Lote B: automatic content-moderation engine**:
  - New `TAP_Moderation` engine (`includes/class-moderation.php`): deterministic `assess($text, $kind)` scoring every piece of visitor content as `ok` / `review` / `block` — abuse vocabulary (ES/EN, accent-insensitive), privacy leaks (email/phone in reviews), spam keywords and URL bursts, and gibberish detection; no external services, reason codes stored for the admin queue.
  - **Review pipeline** (`tap/v1/review`): abusive/PII/spam/3+-link reviews are rejected with a translated `400` (`review_blocked`); single-link reviews are stored `mod_status=review` and still hidden from public reads; clean reviews land `ok`. Response message switches to "pending moderation" when flagged.
  - **Lead pipeline** (`TAP_Leads::submit`): spam leads are rejected (`lead_blocked`, nothing stored); link-bearing/PII-carrying leads are stored `mod_status=review`; clean leads `ok`.
  - New `mod_status` / `mod_reason` columns on `wp_tap_reviews` and `wp_tap_leads` (added via `TAP_Installer::migrate()`; `tap_version` 1.4.2, fresh-install `CREATE TABLE` updated).
  - New admin **Moderation** page (`Travel Platform → Moderación`, `manage_options`): queue of flagged reviews + leads with kind, reason label (translated ES/EN), approve / manual-block / delete actions (nonce-verified `handle_admin_actions` on `admin_init`).
  - 9 new catalog entries (blocked/PII/spam/links/gibberish/manual reason labels, public moderation messages, menu name) via `gen_mo.py` + `msgfmt --check`, shipped as `.po` + `.mo`.
  - New `suite_moderation` (33 assertions): assess rule matrix ES/EN, REST blocked/accepted/held states + queue surfacing + admin page render + lead submission filtering + migration columns + inert-action guard. Both installs green on **20/20** suites, migrations applied (`1.4.2`) and 0 residue.

- **Fase 4 — Lote A: support chatbot engine (IA/chatbot, back-end core)**:
  - New `TAP_Chatbot` rules engine (`includes/class-chatbot.php`): deterministic, multilingual intent detection (ES/EN) via accent-insensitive normalization + weighted pattern scoring. Intents: greeting, booking, search, checkout/voucher, payment, cancel, agency, favorites, contact, availability, pricing, recommend (top published services) and fallback.
  - Replies are English msgids translated through the plugin domain (Spanish descriptions); every answer returns the reply plus actionable links (search, my bookings, voucher, dashboard, login) and 5 quick-question chips in the active language.
  - New AJAX endpoint `tap_chatbot_message` (guest + logged-in) with public nonce `tap_nonce`, per-IP rate limit (12 msgs / 10 min via transient), empty-message guard and Spanish/English error messages.
  - New `wp_tap_chat_events` table (aggregate intent/lang/date only, no PII); installed on activation/version bump (`tap_version` 1.4.1) in `TAP_Installer` (dbDelta + `migrate()` fallback).
  - 28 new catalog entries (bot replies, link labels, quick questions, limit/placeholder messages) committed to `es_ES`/`en_US` `.po` + `.mo` (built with `msgfmt --check`).
  - New `suite_chatbot` (28 assertions): intent mapping ES/EN, ES/EN translation round-trip, deterministic output, accent normalization, recommend resolves live published titles, rate-limit window, chat-event logging (fallback skipped), AJAX handler + migration table presence. Both installs green on **19/19** suites, `tap_chat_events` migrated on both, 0 residue.

- **UI/UX audit batch 6 — responsive polish & full-audit sign-off**:
  - `[tap_search]` box: search fields stretch full width on ≤768px (were previously right-aligned in column mode); submit button full width on mobile.
  - Tables: `.tap-table-scroll` gets iOS momentum scrolling; cells compact + `white-space: nowrap` on ≤480px so wide booking/dashboard tables scroll cleanly.
  - Agency public profile: header stacks (logo above info) at ≤640px; archive sidebar filters collapse to a single column on tablets.
  - Hero autocomplete suggestions clamp height on short/small screens; availability calendar gains horizontal overflow protection.
  - Verified end-to-end: ES homepage and search-results render only translated strings; `?lang=en` renders English and sets the `tap_lang` cookie. Audit lots 1–6 complete with both installs green (battery 18/18) and 0 residue.

- **UI/UX audit batch 5 — visible i18n & technical a11y**:
  - **Theme strings now translate** (139 msgids across 20 theme templates): theme textdomain migrated to `travel-agency-platform`; 133 new catalog entries added (ES→EN and EN→ES) so ES mode shows Spanish and EN mode (`?lang=en`) shows English for hero, search, results, 404, booking widget, filters and type labels.
  - **Front-end JS strings externalized** via a new `tapI18n` global (localized on the `tap-public` handle): favorites toasts, review list/form messages, placeholder counts (`reseña`/`reseñas`), booking-capacity messages, and lightbox ARIA labels. Theme inline scripts (`service-reviews.php`, `single-service.php`) consume `window.tapI18n` instead of hardcoded ES.
  - **A11y técnicas**:
    - Reduced-motion support: `prefers-reduced-motion` CSS override (`.tap-section`, `.tap-category-card`, gallery images) + JS guard in `main.js` disables reveal animation, staggered category entrance and hero parallax.
    - Mobile drawer: toggle now declares `aria-controls="main-nav"`; opening moves focus to the first nav link, closing restores focus to the toggle.
    - Lightbox: `role="dialog"`, `aria-modal`, ARIA labels, focus moves to the close button on open, restores to the trigger on close, and Tab cycles within the overlay.
    - `[tap_search]` shortcode: unique `for`/`id` label association (`tap-sf-*`) for destination, check-in, check-out and guests fields.
    - New entries produced with `msgfmt --check`; catalogs re-shipped as both `.po` and `.mo` for `es_ES` and `en_US`.

- **UI/UX audit batch 4 (P1) — generic single-service page**:
  - Header block (`.tap-svc-header`): badge + h1 rows baseline aligned, agency link emphasized.
  - Specs grid (`.tap-acc-facts`/`.tap-acc-fact`): responsive auto-fit cards with micro uppercase labels.
  - Legacy detail shortcode meta row (`.tap-meta-grid`/`.tap-meta-item`, `.tap-detail-price`).
  - Review star selector spacing (`.tap-review-stars`).
  - Content-partial cards: `.tap-price` (primary, bold) and `.tap-duration` (micro uppercase) paragraphs for tour/transport/boat/car/package listings.
  - Fixed single-image gallery layout on generic service pages: `.tap-acc-gallery` with a lone `<img>` (tours, transport, boats…) no longer leaves an empty thumb column; image stretches full width via `:has(> img:only-of-type)`.

- **UI/UX audit batch 3 (P1) — forms, leads, voucher & booking summary**:
  - **Booking widget**: `.tap-form-group` labels/margins, `.tap-total-display` moved out of inline styles into a themed rule; total row reads as a strong summary line.
  - **Lead forms** (`[tap_lead_form]`): card wrapper (`.tap-lead-form-wrap`) with styled labels and full-width inputs/textarea with focus ring, matching the rest of the theme.
  - **Voucher guest-payment panel** (`.tap-voucher-lookup`) styled as a card; voucher totals table right-aligns `.tap-voucher-total-label` rows.
  - **Favorites login callout**: generic `.tap-box` + `.tap-box-warn` styles.
  - **Promo/PayPal actions**: `.tap-promo-paypal-form` flex layout + `.tap-promo-btn` nowrap; plan paypal/subscribe buttons already rode on `.tap-btn` but now have spacing context.
  - **Booking summary rows**: `.tap-bw-total-row` modifiers for price (strong) and fee (subtle) rows, covering both server-rendered and JS-rendered lines.

- **UI/UX audit batch 2 (P0) — agencies, customer dashboard & data tables**:
  - **Agency directory** (`[tap_agencies]`): cards now render in a responsive auto-fill grid with the designed circular-logo card (hover lift/shadow); `<img>` is rounded via CSS, no markup churn.
  - **Agency profile** (`[tap_agency_details]`): styled header (logo circle, h1, verified badge, location), contact info card, `.tap-content` typography and the "Our Services" mini list (`.tap-agency-services` / `.tap-service-mini`).
  - **Customer dashboard**: `.tap-dashboard`/`.tap-dashboard-links` card layout.
  - **Data tables** (my bookings + agency dashboards): shared `.tap-table`/`.tap-agency-table` styling with uppercase micro-headers, striped-ish hover rows.
  - **Public status pills**: generic `.tap-status` base + pending/confirmed/completed/cancelled/refunded/paid/unpaid variants (previously only existed in admin CSS), so booking status reads correctly on the public "my bookings" list.

- **UI/UX audit batch 1 (P0) — search, language switcher & results page**:
  - `[tap_search]` form now renders inside the designed `.tap-search-box` card (shortcode), so the results page no longer shows a bare, unstyled form.
  - Search params submit via the box card, fields keep responsive stacking at ≤768px.
  - Results page (`templates/search-results.php`): removed inline 3-column grid + inline margins (broke responsiveness); grid now uses themed `.tap-services-grid` (auto-fill, 240px) and container uses `.tap-search-results-container`; service type is shown as a themed pill via `.tap-service-type-label`.
  - Language switcher styled as segmented pills: `.tap-lang-switcher`, `.tap-lang-link` (+ `.is-active`), `.tap-lang-sep`.
  - Hero destination field gains desktop emphasis (`@media (min-width:481px)` → `.tap-hs-destino { flex: 1.5; }`).
  - `index.php` no longer double-wraps the search in `.tap-search-box` (shortcode self-wraps now).

- **C3 — Search filters, sitemap, rich results & detail UX**:
  - **Search filters** on the results page: filter by type, location, min/max price and sort (newest / price asc / price desc / best rated), featured-first, applied as GET params.
  - **Technical SEO**: `TAP_Sitemap` extends WordPress' native sitemaps so all 6 service types and the platform taxonomies are indexed, and robots.txt now references the sitemap. (Rewrites via WP core — no custom rewrite/301.)
  - **FAQ rich results**: service listings emit FAQPage JSON-LD (booking, pricing, operator, cancellation, payment).
  - **Contact rich results**: service listings + agencies emit `ContactPoint`/`telephone` schema.
  - **Visible breadcrumbs** (`TAP_SEO::visible_breadcrumbs()`) rendered on service and agency detail pages (matching the BreadcrumbList schema).
  - **Detail page improvements**: service page now shows type badge, rating (+count), featured badge, agency link with verified badge, and a prominent price; Spanish-friendly labels.
- **C1 — Search results page (conversion)**:
  - New `[tap_search_results]` shortcode renders filtered results (keyword / type / location) from the **search-results** page, featured-first then newest, with result count, service type badge, price, city and empty-state.
  - The **search-results** page now shows both the search form and the live results grid.
  - Autocomplete suggestions are now wired to the `[tap_search]` keyword input (shared `tap_search_suggestions` endpoint), in addition to the hero search.
  - Fixed the `tests/run.sh` path resolution so it works from the repo root.
- **C2 — Search/SEO tags**:
  - Archives (all 6 service types + agencies + location/category tax terms) now output canonical, meta description, and Open Graph tags with human-friendly titles ("Tours y Excursiones", "Alojamientos", etc.).
  - Agency singular pages output canonical, meta description, Open Graph (`og:type=profile`) and JSON-LD `TravelAgency` with contact/address.
  - Service cards: accommodation JSON-LD gained `geo` (from stored coords only — no in-head geocoding) and a `TravelAgency` `provider`; tours now use `TouristTrip` schema with provider.
  - Tightened meta descriptions to ~155 chars and added Twitter Card (`summary_large_image`) tags.
  - Search archive `<title>` tags now humanize the post-type name and append pagination.
- **P1 — Online payments via PayPal for subscriptions & promotions**:
  - **PayPal Checkout v2** now charges **agency subscriptions** and **featured promotions** directly online, in addition to the existing booking payments.
  - New generic order flow in `TAP_PayPal::create_order_generic()` + a `tap_payment_orders` ledger table mapping PayPal orders to subscription/promotion records.
  - Plans page renders a **Pagar con PayPal** button per paid plan; promotions render an inline PayPal button per listing.
  - New AJAX endpoints `tap_subscribe_paypal`, `tap_capture_subscription_paypal`, `tap_promo_paypal`, `tap_capture_promo_paypal`; webhooks route `PAYMENT.CAPTURE.COMPLETED` to activate the subscription/promotion.
  - The **manual** confirmation flow remains as a fallback for both whenever PayPal is not configured.
  - Add `tap_payment_orders` migration (idempotent).
- **F-FF — Featured-first ordering**:
  - Archive and search results now sort *featured* listings first (stable within the existing sort order) across all service types.
  - Canonical meta-key map in `TAP_Promotions` (`_tap_acc_*`, `_tap_tour_*`, `_tap_trans_*`, `_tap_car_*`, `_tap_boat_*`, `_tap_pkg_*`) fixes the derived prefixes that broke featured/active lookups for accommodation, transport, and package types.
  - `TAP_Ajax::featured_sort_clauses()` applied on `posts_clauses` so archives (accommodation) and search agree on ordering.
- **F-AN — Listing views & conversion**:
  - New `tap_listing_views` table (daily per-listing view counts) with `TAP_Analytics` tracking.
  - Views recorded on singular service pages with a 5-minute per-user throttle.
  - Analytics page adds **Vistas** and **Conversión vistas → reservas** KPIs plus per-listing view/conversion columns in Top Listings; summary CSV now includes views.
- **F-LV — Commission book**:
  - Per-booking commission settlement: admin can liquidate a single booking directly from the commissions screen (modal, method + note) in addition to the bulk checkbox flow.
  - Settlement history shows booking **codes** instead of raw IDs (admin + agency panel).
  - Agency panel adds a **Libro de comisiones** section listing the last 30 commission-generating bookings with status pills (Cobrada / Por cobrar).
- **F-TS — Test suite**:
  - `tests/run.sh` runner (WP-CLI based, target site via `SITE`/`WP_PATH`) plus consolidated E2E suites: `suite_core`, `suite_bookings`, `suite_commissions`, `suite_promotions`, `suite_views`, `suite_analytics`.
  - Suites are self-cleaning (delete seeded rows) and idempotent on re-run.
- **P2 — Auto-service listing manager (generalized to all 6 service types)**:
  - The front-end **manage-listing** panel now Creates/Edits **all** public service types (accommodation, tour, transport, car rental, boat, package) through a generic editor driven by `TAP_Metaboxes::get_fields()`. `tap_room` is intentionally not creatable by providers.
  - The save handler was extracted into a testable core, `TAP_Ajax::save_listing_data()`, that never dies, decoupled from the AJAX/`wp_send_json` wrapper; it validates ownership (`agency_owns_listing`), enforces the plan listing limit, and persists fields with per-type sanitization (plus legacy short-name mapping for the accommodation form).
  - New single source of truth for per-type meta prefixes, `TAP_Post_Types::meta_prefix()` (`acc`, `tour`, `trans`, `car`, `boat`, `pkg`), applied across ajax, shortcodes, API, dashboard and promotions. `TAP_Promotions::prefix_for_type()` now delegates to it. This fixes a latent bug where the owner/`_is_active` lookups wrote/read the wrong keys for accommodation, transport, car-rental and package.
  - New site-agnostic E2E suite `suite_agency_manage`: discovers an agency user dynamically (and creates a temporary second agency when the install has only one), covers create/edit/ownership across all types, and verifies the owner lands on the canonical meta key (no strays on derived keys).
  - `suite_seo` now picks its search keyword from an **active** listing (the results page filters `_is_active=1`), so it no longer depends on the newest published post being active.
- **P3 — Guest checkout (Fase 1, prioridad 3)**:
  - Logged-out visitors can book without an account: the booking form captures `guest_name` / `guest_email` / `guest_phone`, and the booking is stored with `client_id = 0` + the guest contact data.
  - Voucher and checkout pages verify the booking by `?code=` + the **guest email** before rendering the voucher or the PayPal button.
  - Client-side cancellation works for guests via email proof; registered customers can only cancel their own bookings (`forbidden` guard) and vice versa (`no_user`).
  - **Rate limiting**: `TAP_Ajax::guest_book_rate_bump()` / `guest_book_rate_blocked()` (5 bookings / hour / email) on guest checkout; a `guest_email_required` WP_Error rejects guests without a valid email.
- **P4 — Agency contact leads (Fase 1, prioridad 4)**:
  - New `tap_leads` table + `TAP_Leads` class with a CLI-safe `submit()` that validates name/email/message, active-agency and service-ownership checks, and rate limiting (5 emails / 10 IPs per hour).
  - Public `[tap_lead_form]` shortcode on agency profile + service detail pages; email alert to the agency on each lead (`tap_lead_created`).
  - Agency dashboard **Mensajes** section lists lead count and the last 20 leads, with a nonce-protected **Exportar CSV** export (`tap_export_leads` admin-post).
- **Fase B — deuda técnica (verificación + batería de regresión)**:
  - Fixed a fatal on PHP 8: the public services grid stored closures as `stdClass` methods and called them as methods; rewritten with `foreach` + `setup_postdata()`.
  - `TAP_PayPal::currency_code()` centralizes the charge currency (falls back to USD), replacing hard-coded `USD` in PayPal bodies and SDK script tags.
  - Deleting an agency now wipes all 6 per-type meta keys; admin emails point to the real bookings screen (`admin.php?page=tap-bookings`) instead of `/tap-dashboard`; the removed `/edit-profile` link was dropped from the account menu; archives resolve the query post-type via `get_query_var`.
  - New `suite_bugs` regression suite asserting the source of each fix.
- **Fase C — batería de crítica (reserva, pricing, PayPal, REST, reviews)**:
  - Five new suites green on both installs: `suite_booking_flow` (full lifecycle, stale-cancel cron, booking fee), `suite_pricing` (night ranges, blocked dates, min-stay, per-person packages), `suite_paypal` (create/capture/refund/webhook via a `pre_http_request` mock), `suite_rest` (the whole `tap/v1` surface incl. ownership), `suite_reviews` (duplicate/`missing_field`/anonymous guards + rating aggregation behind approval).
  - Fixed a real REST bug surfaced by the suites: `GET /tap/v1/booking/{id}` compared the DB `client_id` (string) to the current user id (int) with a strict `!==`, so owners were always denied; both sides are now cast.
  - `tests/bootstrap.php` now provides shared helpers (service/user discovery, PayPal mock, in-process REST dispatcher, error-code normalization) and every suite is residue-free (verified 0 rows left behind on both sites).
- **Fase 3 — Multilingüe (interfaz pública ES/EN)**:
  - New `TAP_Localization` engine: the **public front-end defaults to Spanish** (`es_ES`) while the WordPress admin keeps the site locale; visitors switch to English via `?lang=en`, a `tap_lang` cookie, or the per-user `tap_lang` meta (`?lang=es` back).
  - New `[tap_lang_switcher]` shortcode renders ES/EN links that preserve the current URL and marks the active language.
  - **Message catalogs** shipped in `languages/` (dual-direction, compiled with `msgfmt`): `es_ES` maps every English source msgid to Spanish (so the whole visitor-facing UI is Spanish by default), and `en_US` maps every Spanish source msgid to English (complete English UI when switched).
  - Wrapped all remaining visible visitor-facing strings into `__()` with the `travel-agency-platform` domain across the theme templates/parts and the plugin's public shortcodes.
  - Hardened `suite_payments` (stale pending subscription cleanup) and `suite_guest_checkout` (voucher guard now asserts the Spanish rendering).
  - New `suite_i18n` regression suite — battery is now **18 suites** green on both installs (travel & ivanchodev).

### Fixed

- Featured/active meta lookups used the wrong prefix for 3 of 6 service types; the canonical prefix map now guarantees `keys_for_type()` returns the correct keys everywhere.

---

## [1.2.0] — 2026-08-31

### Added

- **R1 — Date validation** server-side in `TAP_Booking::create()`:
  - Rejects bookings with a past check-in date.
  - Rejects invalid date ranges (check-out not after check-in).
  - Native `min` attributes on all date inputs (accommodation & single-service forms).
- **C1 — Currency decimals**:
  - `TAP_Currency::decimals()` derives decimal places per currency (JPY → 0, others → 2).
  - `fmt()` accepts an optional decimals argument.
  - Front-end uses localized decimals (`currency_decimals`) for live price totals.
- **R4 — Bookings admin**:
  - GET filters and CSV export moved to `admin_init` (priority 5) for clean headers.
  - Pagination preserves active filters.
- **S1 — SEO fields**:
  - `_tap_seo_title` and `_tap_seo_description` meta fields on service metaboxes.
  - `<meta name="description">`, Open Graph and JSON-LD prefer SEO fields.
  - `BreadcrumbList` schema on single pages.
- **V1 — Review replies**:
  - Admin reply form in the reviews panel (author + timestamp + nonce).
  - Renders agency replies publicly; exposed via REST.
- **F1 — Cards**:
  - `tap_card_rating()` helper plus favorite/rating markup on 7 template-parts, search results, and related cards.
  - Result cards show favorite hearts and rating summaries.
- **E1 — Voucher in emails**:
  - `voucher_url` (booking-detail by booking code) added to the client email CTA context.
- **H1 — Anti-spam honeypot**:
  - Hidden `tap_hp` field on agency registration and booking forms.
  - `agency_register()` and `create_booking()` silently discard bot submissions.

### Hardened

- Archive **sorting** now reliably includes all listings — accommodations without a direct price meta were silently dropped by `price_asc`/`price_desc`; prices are backfilled from the base room so all results sort correctly.

---

## [1.3.0] — 2026-09-02

### Added

- **R2 — Client cancellation**:
  - `TAP_Booking::client_cancel_request()` with ownership, status, and started-date guards.
  - Sets `cancel_requested_at` and `cancelled_by = client`; paid bookings flagged for refund.
  - New `tap_cancel_booking` AJAX endpoint and **Cancel** controls in My Bookings and the voucher page (only shown when cancellable).
- **R3 — Guest data**:
  - `guest_name`, `guest_email`, `guest_phone` fields in the booking form (prefilled from the logged-in user) and the accommodation booking form.
  - Persisted on the booking and displayed on the voucher ("Huésped de contacto").
  - Schema migration adds the new columns.
- **T1 — Capacity / full-date blocking**:
  - Room reservations now enforce `_tap_room_inventory` and blocked dates via `get_room_availability()`.
  - Tours already enforce per-date capacity; overlapping stays refused when inventory is exhausted.
- **P1 — Archive sort correctness**:
  - Price sorting includes all listings (accommodations without a direct price meta are backfilled from the base room).
- **V2 — Unified rating widget**:
  - Shared `tap_rating_stars($avg, $count)` helper used by the accommodation archive and cards, replacing duplicated inline markup.
- **M1 — Agency net breakdown (monetization, phase 1)**:
  - `get_booking_stats()` now returns `net` (subtotal minus commission) and `fees`.
  - Agency panel adds a **Net to you** stat and a **Net** column per booking.
- **M2 — Booking fee (monetization, phase 4)**:
  - New settings **Booking Fee (client)**: `tap_booking_fee_type` (`none`/`fixed`/`percent`) and `tap_booking_fee_value`.
  - Fee computed in `TAP_Booking::get_booking_fee()` and added to the client total across booking forms (single-service and accommodation), the price calculator AJAX, the voucher, and reports.
  - Persisted in the new `booking_fee` column (migration) and excluded from agency commission (commission is calculated on the service subtotal, not on the fee).
  - Admin reports now show GMV, retained commissions, and booking fees.
- **M3 — Agency subscriptions (monetization, phase 2)**:
  - New tables `tap_plans` and `tap_agency_subscriptions` with seeded plans: **Gratis** (3 listings), **Básico** (10 listings, 8% commission), **Pro** (unlimited listings, 5% commission).
  - `TAP_Subscriptions` class: subscribe → pending, manual payment confirmation via admin, paid-until extension/upgrade, automatic expiry.
  - Commission override: while a plan is active, `get_agency_commission()` uses the plan rate.
  - Listing-limit enforcement when an agency creates a new listing.
  - Admin menus **Plans** (edit pricing/limits) and **Subscriptions** (mark paid / expire).
  - New `[tap_plans]` shortcode (plans page at `/planes/`), plan summary card in the agency panel, and `tap_agency_subscribe` AJAX endpoint.
  - Email notification to the agency when a subscription payment is confirmed.
- **M4 — Featured promotions (monetization, phase 3)**:
  - New `tap_promos` table and `tap_featured_price` option (default **$5/mes**).
  - `TAP_Promotions` class: request → pending → admin confirmation → featured until date, automatic expiry.
  - Featured slots are enforced against the agency's plan (`featured_slots`); freelancers on the free plan are blocked until they upgrade.
  - Featured is now promo-driven: the free "Featured" checkbox was removed from the tour/package editors.
  - Agencies request promotions from the dashboard (Destacar + months), general admin confirms/expires via the new **Promotions** admin page.
  - Reports now include confirmed promotion revenue; agencies get an email when a promotion is activated.
- **M5 — Financial analytics (monetization, phase 5)**:
  - New **Analytics** admin page (`tap-analytics`, capability `tap_view_reports`).
  - KPI cards: 12-month platform revenue, subscription MRR, filtered GMV, active promotion value, live bookings, average ticket, active agencies, published listings.
  - 12-month stacked chart of platform revenue (commissions / booking fees / subscriptions / featured promotions) with a source-breakdown table.
  - **Top agencies** (bookings, GMV, platform commission, fees) and **Top listings** (bookings, GMV) tables.
  - Period filter (`Desde`/`Hasta`, YYYY-MM) applied to KPIs, top tables, and exports.
  - CSV exports: booking-level detail (with fee, commission, net) and monthly financial summary (with subscriptions and promotions), both nonce-protected.

---

## How this version was built

- **`1.2.0`** = the approved improvement batch (R1, C1, R4, F1, V1, S1, E1, H1).
- **`1.3.0`** = follow-up improvements (R2, R3, T1, P1, V2) plus the monetization roadmap phases 1–5 (M1 net breakdown, M2 booking fee, M3 agency subscriptions, M4 featured promotions, M5 financial analytics).

---

## Version numbering

| Version | Plugin constant |
| --- | --- |
| 1.2.0 | `TAP_VERSION` = `1.2.0` |
| 1.3.0 | `TAP_VERSION` = `1.3.0` |

Schema upgrades are handled incrementally and idempotently by `TAP_Installer::migrate()` on startup whenever `tap_version` differs from `TAP_VERSION`.
