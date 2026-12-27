# Auditoría de seguridad — 2026-12-26

**Alcance:** instalación local `http://localhost:10009` — WordPress 7.2,
plugin `travel-agency-platform` 1.39.29, tema `travel-agency-theme` 2.0.60,
nginx 1.26.1 + PHP-FPM 8.5.13 + MySQL 8.0.35 (LocalWP).

**Método:**
- Sondas HTTP directas contra el sitio (headers, archivos sensibles, REST,
  AJAX sin nonce, REST de plataforma, uploads, login, recuperación de clave,
  sitemaps, XML-RPC).
- Revisión de código de los handlers públicos/no autenticados, uploads,
  facturas, KYC, webhooks y handlers `admin_post`.
- Escaneos estáticos: `tools/ajax-nonce-check.php`, `tools/includes-check.php`,
  PHPCS estándar de seguridad (`tools/phpcs-security.xml`), grep de funciones
  peligrosas, secretos y variables superglobales en SQL/salida.
- Suites E2E de seguridad y permisos.
- `composer audit`.
- Pruebas de comportamiento real con archivos temporales (siempre borrados).

---

## Resumen de severidad

| Severidad | Hallazgos |
|---|---|
| Alta | 1 (facturas PDF públicas) |
| Media | 3 (KYC no bloqueado en nginx, CSP report-only, registro abierto) |
| Baja | 5 (XML-RPC, sitemap de usuarios, headers REST, readme/wp-config-sample, permisos wp-config) |
| Crítica (RCE/SQLi/auth bypass) | 0 encontrados |

---

## Hallazgos

### 1. [ALTA] Facturas PDF descargables públicamente y enumerables

**Dónde:** `app/public/wp-content/plugins/travel-agency-platform/includes/class-invoices.php`
- `pdf_target()` líneas 176-187: guarda en `wp_upload_dir() . Y/m/factura-{invoice_number}.pdf`
  y devuelve `'url' => $uploads['baseurl'] . ...`.
- `write_pdf()` líneas 194-205: escribe el PDF en esa ruta pública.
- `maybe_download_pdf()` línea 547: genera y redirige a la URL pública (`wp_safe_redirect(esc_url_raw($url))`).

**Evidencia medida:**
```
GET /wp-content/uploads/2026/12/factura-TAP-20261208-0051.pdf
=> HTTP 200, Content-Type: application/pdf, 2661 bytes
```
El PDF contiene datos de facturación (agencia, cliente, correo, código de
reserva, viajeros, servicio, totales) generados en `generate_pdf()` líneas
114-173. Los números de factura son secuenciales por fecha
(`TAP-YYYYMMDD-NNNN`), así que se pueden enumerar fácilmente.

- Facturas en BD: **1.323**, con `pdf_url` guardado: **1.319**.
- Archivos `factura-*.pdf` en `wp-content/uploads`: **1.683** (676 en `2026/11`, 1007 en `2026/12`).
- Ya existe un handler autenticado (`admin_post_tap_agency_invoice_pdf` →
  `TAP_Invoices::agency_pdf()` líneas 583-619, con nonce, ownership y
  contención `realpath`), que no se usa para estos enlaces directos.

**Impacto:** fuga de datos personales de clientes y de facturación
(nombre, correo, reserva, montos) a cualquiera que conozca o adivine la URL.

**Remediación recomendada:**
1. Mover los PDF a `uploads/tap-private/invoices/` (mismo directorio privado
   que KYC), fuera de la raíz pública, y no construir nunca una `url` pública.
2. Servir el PDF solo por los handlers autenticados (`agency_pdf()` para
   agencia, un handler admin equivalente y, si aplica, el enlace de huésped
   con token) y que `maybe_download_pdf()` / `maybe_generate_pdf()` redirijan
   al handler, no al archivo.
3. Añadir `location ^~ /wp-content/uploads/tap-private/ { deny all; }` en nginx
   (infra y servidor real).
4. Migrar los 1.683 archivos actuales a la carpeta privada y limpiar los viejos
   de `uploads/YYYY/MM/`.
5. Actualizar `tests/suite_features.php` (líneas 88-95) y `tests/suite_invoices.php`
   (líneas 64-82), que hoy leen el PDF vía URL pública.

### 2. [MEDIA] Carpeta privada KYC no bloqueada por el servidor web

**Dónde:** `includes/class-kyc-docs.php` `upload_dir()` líneas 52-67 crea
`wp-content/uploads/tap-private/kyc` y confía en `.htaccess` (`Require all denied`).

**Evidencia:** nginx ignora `.htaccess`. Se creó temporalmente
`uploads/tap-private/kyc/security-probe.txt` y:
```
GET /wp-content/uploads/tap-private/kyc/security-probe.txt
=> HTTP 200 body=PROBE_PRIVATE   (archivo borrado después)
```
Hoy la carpeta solo contiene `.htaccess` e `index.php`; los documentos KYC
están cifrados (AES-GCM; `tap_kyc_encryption_migrated=2`,
`tap_kyc_cbc_migrated=done`) y `serve()` exige login + nonce + ownership.
Aun así, a nivel de servidor cualquier archivo que se deje ahí sería servido
directamente (y un archivo legado sin cifrar sería legible).

**Remediación:** `location ^~ /wp-content/uploads/tap-private/ { deny all; }`
en nginx (real y `infra/nginx/`), y mantener la autenticación en PHP.

### 3. [MEDIA] CSP en modo solo reporte con `'unsafe-inline'` / `'unsafe-eval'`

**Evidencia:** cabecera observada en `/`, `/tour/` y `/wp-login.php`:
```
Content-Security-Policy-Report-Only: default-src 'self';
script-src 'self' 'unsafe-inline' 'unsafe-eval' https://www.paypal.com ...;
style-src 'self' 'unsafe-inline'; ...
```
Configurado en `includes/class-security-headers.php` (`mode()` por defecto
`report-only`, política con `unsafe-inline`/`unsafe-eval`). Es un pendiente
ya conocido: falta extraer los scripts/estilos inline restantes y pasar a
`enforce`; mientras tanto la CSP no bloquea XSS.

### 4. [MEDIA] Registro de usuarios abierto en `wp-login.php`

**Evidencia:**
- `users_can_register = 1`, `default_role = subscriber`.
- `GET /wp-login.php?action=register` → HTTP 200 con formulario real y `ID registerform`.
- No hay hooks `registration_errors` ni rate limit/captcha en el plugin o tema para el registro.
- `class-roles.php` asigna rol de cliente en `user_register`.

**Impacto:** creación automatizada de cuentas (spam, fuerza bruta de recursos).
Si el registro de clientes es deseable, conviene limitarlo por IP y/o
añadir captcha/honeypot; si solo las agencias deben registrarse, desactivar
`users_can_register` y usar el formulario de agencia.

### 5. [BAJA] XML-RPC alcanzable en el sitio local

**Evidencia:**
```
POST /xmlrpc.php  (system.listMethods) => HTTP 200
métodos: system.multicall, system.listMethods, system.getCapabilities
POST /xmlrpc.php  (pingback.ping) => fault -32601 (no existe)
```
El plugin ya elimina los métodos reales (`includes/class-site-hardening.php`
líneas 14-17: `xmlrpc_enabled` → false, `xmlrpc_methods` → array vacío).
Los métodos `system.*` los expone el servidor IXR de WordPress igualmente.
La configuración de referencia `infra/nginx/site.conf.hbs` líneas 73-75 tiene
`location = /xmlrpc.php { deny all; }`, pero **la config activa de Local no la
tiene**. Aplicarla al servidor real (y a Local si se quiere paridad).
Riesgo actual bajo (no hay pingback ni métodos de autenticación), pero es
defensa en profundidad y evita amplificación/ruido.

### 6. [BAJA] Enumeración de usuarios en el sitemap de usuarios

**Evidencia:** `GET /wp-sitemap-users-1.xml` → HTTP 200 con 9 usuarios:
`admin_test`, `agencia-tours`, `bo_0fup7`, `bo_fjqqi`, `ivancho`,
`ivancho89`, `tap_sb_a_mvwno`, `tap_sb_linked_ejrqq`, ...
El endpoint REST `/wp-json/wp/v2/users` sí está bloqueado (401), `?author=1`
redirige a `/author/ivancho/` y luego a la home. Se puede filtrar el
proveedor de usuarios del sitemap (`wp_sitemaps_add_provider` /
`wp_sitemaps_users_query_args`) si se quiere cerrar esta vía.
También el sitemap de tours incluye los ~7.000 tours de fixtures de test.

### 7. [BAJA] Cabeceras de seguridad ausentes en respuestas REST JSON

**Evidencia:** `/wp-json/` devuelve:
```
Server: nginx
Content-Type: application/json; charset=UTF-8
X-Content-Type-Options: nosniff
Access-Control-Expose-Headers: X-WP-Total, X-WP-TotalPages, Link
Access-Control-Allow-Headers: ...
Vary: Origin
```
No incluye `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` ni CSP,
que sí aparecen en HTML (`TAP_Security_Headers::send()` está enganchado en
`send_headers` y `login_init`: `travel-agency-platform.php` líneas 261 y 264).
Impacto bajo al ser JSON, pero conviene emitirlas también en peticiones REST.

### 8. [BAJA] `readme.html` y `wp-config-sample.php` públicos

- `GET /readme.html` → HTTP 200, 7,4 KB (página ReadMe de WordPress; no muestra versión).
- `GET /wp-config-sample.php` → HTTP 500, página "Database Error" de WordPress.
- `GET /license.txt` → HTTP 200, 19,9 KB.

No filtran credenciales, pero se recomienda bloquear en nginx
(`readme.html`, `license.txt`, `wp-config-sample.php`).

### 9. [BAJA] Permisos de `wp-config.php`

En disco: `-rw-rw-r--` (664), legible por cualquier usuario local.
En producción se recomienda `600`/`640` y dueño del usuario de PHP.

---

## Verificaciones que salieron OK

| Prueba | Resultado |
|---|---|
| Login: 5 intentos fallidos con usuario existente | Al 6.º y 7.º devuelve "Demasiados intentos fallidos. Espera 15 minutos e inténtalo de nuevo." (`TAP_Login_Guard`, `MAX_PER_USER=5`, `WINDOW=900`) |
| Mensaje de error con usuario inexistente | Mismo mensaje neutro que con usuario existente (sin enumeración) |
| Recuperación de contraseña | Al 6.º intento: "Demasiadas solicitudes para esta cuenta..." (throttle por identificador) |
| AJAX sin nonce (`tap_calculate_booking_total`, `tap_tour_calendar`, `tap_agency_register`) | HTTP 403 / `-1` |
| `tools/ajax-nonce-check.php` | 66/66 handlers con nonce |
| `tools/includes-check.php` | 130 archivos OK |
| REST `/wp-json/wp/v2/users`, `/users/1`, `?rest_route=/wp/v2/users` | HTTP 401 |
| REST `/wp-json/wp/v2/tap_tour`, `/tap_agency`, `/search` (anónimo) | HTTP 401 |
| REST `/wp-json/tap/v1/booking/1`, `/my-bookings` (anónimo) | HTTP 401 |
| REST pública `/wp-json/tap/v1/services...` | Sin campos privados (email/teléfono de agencia son contacto público del directorio) |
| `/wp-json/tap/v1/itinerary/abc123` | 404 (token inexistente) |
| Ejecución de PHP en uploads (`security-probe.php`) | HTTP 403 (archivo borrado) |
| `/.git/config`, `/.env`, `/.htaccess`, `wp-config.php.bak`, `wp-content/debug.log` | HTTP 404 |
| `/wp-content/uploads/` y `/wp-content/uploads/2026/12/` | HTTP 403 (sin listado) |
| `/wp-admin/` sin sesión | 302 a `wp-login.php` en el mismo host |
| `/mi-cuenta/` y `/my-bookings/` sin sesión | Formulario de inicio de sesión, sin datos |
| Métodos HTTP TRACE/OPTIONS | HTTP 405 |
| Cabeceras HTML: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, CSP report-only | Presentes en `/`, `/tour/`, `/wp-login.php` |
| Cookie de test de login | `HttpOnly`, `Cache-Control: no-cache, no-store, private` |
| `wp-login.php` frame | `Content-Security-Policy: frame-ancestors 'self'` |
| Funciones peligrosas (`eval`, `assert`, `create_function`, `extract`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen`, `unserialize`) | 0 coincidencias |
| `echo`/`print` de superglobales | 0 |
| SQL con superglobales directos (`$wpdb->query(... $_GET/$_POST)`) | 0 |
| Secretos hardcodeados en archivos versionados (`sk_live`, `AIza...`, `ghp_...`, asignaciones secret/key/password) | 0 (las claves de Onvo están en `wp-config.php`, ignorado por git) |
| `admin_post` (47 registros) | Revisados los casos sensibles: exports CSV verifican login + nonce + `agency_id` propio; waivers verifican ownership; privacidad nonce + rate limit; campañas y agencias exigen `manage_options`/`tap_manage_agencies` + nonce; webhooks Onvo (HMAC-SHA256 + timestamp ±300 s, `hash_equals`) y PayPal (`verify-webhook-signature`) |
| `TAP_Rate_Limit::client_ip()` | Solo confía en `CF-Connecting-IP` si el peer está en rangos Cloudflare; ignora headers si no |
| `package`/`composer audit` | Sin vulnerabilidades conocidas |
| Suites E2E: `suite_security`, `suite_security_hardening`, `suite_market_security`, `suite_security_privacy`, `suite_permissions` | 5/5 OK, 0 fallos |
| PHPStan / PHPCS (estándar del proyecto) | 0 errores |
| PHPCS estándar de seguridad (`tools/phpcs-security.xml`) | 957 errores / 2277 warnings, casi todos falsos positivos de `WordPress.DB` por queries directas con tabla/prefijo; se revisaron los patrones de riesgo reales (SQL con input, echo sin escapar) sin hallar fugas |

## Pendientes de entorno / producción (no verificables en localhost HTTP)

- **HSTS**: el código lo envía solo si `is_ssl()` y `tap_hsts_enabled` (default true)
  (`class-security-headers.php` líneas 158-163). Verificar en producción HTTPS.
- **CSP `enforce`**: requiere completar la extracción de scripts/estilos inline.
- **Firewall/Cloudflare**: reglas de rate limit y real IP ya documentadas en
  `docs/DDoS-PROTECCION.md`; HSTS/HTTPS de producción y cron real de HostGator
  siguen como ítems de checklist externos.


---

## Remediación aplicada (misma fecha)

Estado de los hallazgos tras las correcciones en código y en la configuración local:

| # | Hallazgo | Estado | Evidencia posterior |
|---|---|---|---|
| 1 | Facturas PDF públicas | **Corregido** | `pdf_target()` guarda en `uploads/tap-private/invoices/YYYY/MM/`; `generate_pdf()` devuelve referencia privada (`tap-private/invoices/...`), nunca URL. `serve_pdf()` sirve solo por handlers autenticados. Migrados 1.683 archivos / 1.319 filas. URL pública antigua → **HTTP 404**; URL privada directa → **HTTP 403**; descarga admin → **200 application/pdf** con `Cache-Control: private, no-store`; agencia dueña → **200 application/pdf**; admin no dueño → **403**; anónimo → **403**. |
| 2 | Carpeta KYC/tap-private no bloqueada en nginx | **Corregido** | `location ^~ /wp-content/uploads/tap-private/ { deny all; }` en `infra/nginx/site.conf.hbs`, `conf/nginx/site.conf.hbs` y configuración activa de Local; `/wp-content/uploads/tap-private/kyc/index.php` → **403**. |
| 3 | CSP report-only | **Pendiente (aceptado)** | Sigue en `report-only` con `'unsafe-inline'`/`'unsafe-eval'`; requiere completar la extracción de inline restantes y validar en staging. |
| 4 | Registro abierto | **Pendiente de decisión de producto** | `users_can_register=1` sigue activo; no se modificó la configuración. |
| 5 | XML-RPC accesible | **Corregido en nginx local + referencia** | `/xmlrpc.php` → **403** en Local; `infra/nginx/site.conf.hbs` lo incluye. El plugin mantiene los métodos reales eliminados. |
| 6 | Sitemap de usuarios | **Corregido** | `TAP_Site_Hardening::remove_users_sitemap()` filtra el provider `users`; `/wp-sitemap-users-1.xml` → **HTTP 404**. |
| 7 | Cabeceras ausentes en REST | **Corregido** | `add_action('rest_api_init', ['TAP_Security_Headers', 'send'])`; `/wp-json/` devuelve `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `Content-Security-Policy-Report-Only` y `X-Content-Type-Options`. |
| 8 | `readme.html` / `wp-config-sample.php` | **Corregido en nginx local + referencia** | Ambos → **HTTP 403** (junto con `license.txt`). |
| 9 | Permisos `wp-config.php` | **Corregido en local** | `chmod 640` aplicado al `wp-config.php` local (archivo no versionado). |

### Archivos tocados por la remediación

- `app/public/wp-content/plugins/travel-agency-platform/includes/class-invoices.php`
  (almacenamiento privado, `pdf_path()`, `serve_pdf()`, `migrate_public_pdfs()`,
  `maybe_migrate_pdfs()`).
- `app/public/wp-content/plugins/travel-agency-platform/includes/class-site-hardening.php`
  (`remove_users_sitemap()`).
- `app/public/wp-content/plugins/travel-agency-platform/travel-agency-platform.php`
  (versión 1.39.30, hook `rest_api_init` para cabeceras).
- `infra/nginx/site.conf.hbs` (deny de `tap-private`, `xmlrpc.php`, `readme.html`,
  `license.txt`, `wp-config-sample.php`).
- `tests/suite_invoices.php`, `tests/suite_features.php`,
  `tests/suite_security_hardening.php`.
- `docs/CHANGELOG.md`.

### Verificación posterior

- `suite_invoices`, `suite_features`, `suite_security_hardening`,
  `suite_agency_documents` y `suite_performance`: **OK**.
- Suite E2E completa: se corre al final de esta remediación (ver salida del gate).
