# Cabeceras de seguridad (HSTS / CSP)

El plugin **Travel Agency Platform** emite las cabeceras de seguridad desde
`TAP_Security_Headers` (`send_headers`). No hace falta duplicarlas en Apache,
Nginx o Cloudflare; si el hosting añade las suyas, evita valores duplicados o
contradictorios.

## Cabeceras emitidas por el plugin

- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: SAMEORIGIN`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy: geolocation=(), microphone=(), camera=()`
- `Strict-Transport-Security: max-age=31536000; includeSubDomains` (solo si
  `is_ssl()` es verdadero y `tap_hsts_enabled` está activo)
- `Content-Security-Policy-Report-Only` o `Content-Security-Policy` según
  `tap_csp_mode` (`disabled`, `report-only`, `enforce`)

Configuración: **WP Admin → Ajustes → Seguridad HTTP**. El modo por defecto es
`report-only` para observar violaciones antes de aplicar la política.

## CSP: estado actual y camino a `enforce`

La política por defecto mantiene `'unsafe-inline'` y `'unsafe-eval'` porque
todavía existen scripts/estilos inline y atributos `onclick` en el plugin y en
el tema. Mientras estén presentes, `enforce` no aporta protección XSS real.
El Launch Check avisa si la CSP sigue en `report-only` o si se aplica con
directivas permisivas.

Progreso de extracción ya realizado:

- Fuentes autoalojadas: CSS externo (`assets/css/fonts.css`) en lugar del
  bloque `<style>` inline de `header.php`.
- Unregister de service worker y botón «volver arriba» movidos a `main.js`.
- Selectores de idioma/moneda, formulario de lead, buscador del centro de
  soporte y botón de notificaciones push movidos a `public.js` (sin scripts
  inline ni `onchange` en esos componentes).

Roadmap antes de activar `enforce`:

1. Revisar los reportes CSP en **Seguridad HTTP** durante al menos 48 h en
   staging.
2. Extraer los scripts/estilos inline restantes y reemplazar los atributos
   `onclick`/`onchange` por listeners externos.
3. Retirar `'unsafe-inline'` y `'unsafe-eval'` de la política.
4. Cambiar el modo a `enforce`, validar home, checkout, panel de agencia,
   pagos PayPal y mapas; rollback inmediato: volver a `report-only`.

## HSTS y HTTPS en producción (HostGator + Cloudflare)

- Activa el certificado SSL y fuerza HTTPS (`siteurl`/`home` con `https://`).
- En Cloudflare: SSL/TLS **Full (strict)**, `Always Use HTTPS` y, si todos los
  subdominios son HTTPS, HSTS en el edge. El plugin también envía HSTS cuando
  WordPress detecta HTTPS.
- Verifica desde fuera del servidor:

```bash
curl -sI https://TU_DOMINIO.com/ | grep -iE 'strict-transport|content-security|x-frame|x-content-type|referrer-policy|permissions-policy'
curl -sI http://TU_DOMINIO.com/ | head -n 5   # debe redirigir a https
```

Si el proxy termina TLS y el origen recibe HTTP, confirma que Cloudflare
aplique HSTS/Always Use HTTPS; el plugin solo puede enviar HSTS cuando
`is_ssl()` es verdadero.

## Cron real en HostGator (obligatorio en producción)

WordPress necesita ejecutar los hooks de 5 minutos (`tap_hold_sweep_hook`),
recordatorios y mantenimiento aunque no haya visitas.

1. En Cloudflare/hosting, verifica que `wp-cron.php` sea accesible o usa el
   binario PHP del hosting.
2. En `wp-config.php` de producción añade:

```php
define( 'DISABLE_WP_CRON', true );
```

3. En **cPanel → Cron Jobs** programa cada 5 minutos:

```cron
*/5 * * * * /usr/local/bin/php /home/USUARIO/public_html/wp-cron.php >/dev/null 2>&1
```

(o, si el host bloquea el binario PHP, usa
`wget -q -O - "https://TU_DOMINIO.com/wp-cron.php?doing_wp_cron" >/dev/null 2>&1`).

4. Comprueba en WP Crontrol / `wp cron event list` que los hooks del plugin
   aparecen y se ejecutan; el Launch Check marca «WP-Cron sin cron real»
   mientras `DISABLE_WP_CRON` no esté activo.
