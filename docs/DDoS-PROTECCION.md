# Protección anti-DDoS y anti-abuso

Este documento cubre las tres capas reales del sitio. Ninguna capa sola
detiene un DDoS: el edge absorbe el volumen, el origen limita, y la aplicación
frena el abuso dirigido.

```
Internet ──▶ Cloudflare (edge: anycast, WAF, rate limiting, cache)
                 │
                 ▼
            HostGator / nginx (origen: real-IP, limit_req, deny)
                 │
                 ▼
            WordPress + TAP (login guard, TAP_Rate_Limit, lockouts)
```

## 1. Qué hace la aplicación (última línea)

- `TAP_Rate_Limit` (`includes/class-rate-limit.php`) limita por IP+bucket los
  endpoints públicos caros (búsqueda, autocompletado, pricing, itinerario),
  el reporte CSP y los reseteos de contraseña.
- `TAP_Login_Guard` (`includes/class-login-guard.php`): 5 fallos por usuario
  (global, no se resetea rotando IPs), 20 por usuario+IP, y un tope general
  de 100 intentos/15 min por IP real contra password spraying.
- **IP real detrás de Cloudflare**: solo se acepta `CF-Connecting-IP` cuando
  `REMOTE_ADDR` pertenece a un rango de Cloudflare (`TRUSTED_PROXY_RANGES`).
  Desde cualquier otro peer el header se ignora (es spoofable).
  - Rango actualizable sin release: filtro `tap_trusted_proxy_ranges`.
  - Header alternativo (ej. otro proxy): filtro `tap_client_ip_header`.
- XML-RPC: todos los métodos se eliminan (`xmlrpc_methods` vacío), lo que
  también cierra el abuso de pingbacks como reflector/SSRF.

## 2. Cloudflare (edge) — configuración recomendada

En el panel de Cloudflare del dominio (nube **naranja** activa):

### Ajustes base
- SSL/TLS: **Full (strict)**.
- Security Level: **Medium** en normal, **High** bajo ataque.
- **Bot Fight Mode**: ON.
- Cache: HTML anónimo con página cacheada si el plugin/theme lo permite;
  estáticos con cache largo (ya hay `Cache-Control` para assets).

### WAF → Rate limiting rules (crear una por fila)

| Regla | Expresión | Límite | Acción |
|---|---|---|---|
| Login | `http.request.uri.path eq "/wp-login.php"` | 10 req / 1 min por IP | Block 10 min |
| Reset password | `http.request.uri.path eq "/wp-login.php" and http.request.uri.query contains "action=lostpassword"` | 5 req / 10 min por IP | Managed Challenge |
| REST API | `starts_with(http.request.uri.path, "/wp-json/")` | 120 req / 1 min por IP | Block 1 min |
| Admin AJAX | `http.request.uri.path eq "/wp-admin/admin-ajax.php"` | 120 req / 1 min por IP | Block 1 min |
| Búsqueda | `http.request.uri.path eq "/" and http.request.uri.query contains "s="` | 30 req / 1 min por IP | Managed Challenge |
| XML-RPC | `http.request.uri.path eq "/xmlrpc.php"` | — | Block siempre |

Notas:
- Usa **Managed Challenge** en lugar de Block para tráfico dudoso: distingue
  bots de personas sin bloquear visitantes legítimos.
- No limites `/wp-admin/admin-ajax.php` demasiado bajo: checkout y paneles
  usan AJAX.
- Los límites de Cloudflare se aplican a la IP del visitante en el edge, así
  que no dependen del real-IP del origen.

### Runbook de emergencia (ataque en curso)
1. Confirmar: Analytics → Security Events, picos de tráfico, CPU en el origen.
2. Activar **I'm Under Attack Mode** (Overview → Quick actions).
3. Security Level → **High**; revisar `Rate limiting rules` y WAF events.
4. Si el ataque viene de pocos ASN/países, regla WAF temporal
   (`ip.geoip.asnum in {...}` → Block) con cuidado de no bloquear clientes.
5. Monitorear origen (HostGator): si hay saturación L3/L4, abrir ticket a
   soporte del hosting.
6. Al terminar: desactivar Under Attack, documentar, ajustar reglas.

## 3. Origen nginx (referencia)

`infra/nginx/` contiene las plantillas endurecidas de referencia:

- `set_real_ip_from ...; real_ip_header CF-Connecting-IP;` para que
  `limit_req` y el código vean la IP del visitante.
- `limit_req_zone $tap_login_key zone=tap_login:10m rate=10r/m;` que solo
  cuenta `/wp-login.php` (map vacío para el resto).
- `location = /xmlrpc.php { deny all; }`.
- Throttle general de PHP a 30 r/s con burst 60.

Para producción, aplica los mismos directivas en el vhost del servidor real
(o pídelas al hosting) y verifica con:

```bash
curl -sI https://TU_DOMINIO.com/wp-login.php | head -5
# en logs nginx deberías ver la IP del visitante, no una de Cloudflare:
tail -f /ruta/access.log | awk '{print $1}' | sort -u
```

## 4. Monitoreo mínimo

- Cloudflare: alertas de picos de tráfico y de Security Events.
- HostGator/cPanel: CPU/RAM/MySQL del sitio.
- Plugin → Seguridad HTTP: reportes CSP y avisos del Launch Check.
- Logs de `tap_audit_log` para logins/lockouts anómalos.

## 5. Qué no garantiza esto

- No absorbe ataques volumétricos L3/L4 (eso es Cloudflare + red del hosting).
- `limit_req` y los transients corren en el origen: bajo un HTTP flood masivo
  igual consume recursos. El edge es quien debe filtrar primero.
- Si el ataque es distribuido desde miles de IPs reales, solo el edge con
  challenge/behavioral filtering lo contiene.
