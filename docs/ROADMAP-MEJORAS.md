# Roadmap de próximas mejoras

Estado al 2026-12-26/27. Este documento ordena lo pendiente por prioridad,
impacto y esfuerzo. No reemplaza a los informes específicos:
[`RENDIMIENTO.md`](RENDIMIENTO.md) y
[`AUDIT-SEGURIDAD-2026-12-26.md`](AUDIT-SEGURIDAD-2026-12-26.md).

## Estado actual

**Ya pusheado en `origin/master` (a169fd1):**
- Mejoras y galería de tours, calendario AJAX, detalle de tour moderno.
- Benchmark de rendimiento (`tools/perf-benchmark.py`) e informe completo.
- Auditoría de seguridad + correcciones: facturas PDF privadas, `tap-private`
  bloqueado en nginx, cabeceras en REST, sitemap de usuarios, XML-RPC bloqueado
  en nginx local, `wp-config.php` 640.

**Implementado y verificado, pendiente de commit/push:**
- Versión 1.39.31 — panel del viajero: navegación móvil "Más", contraste de la
  barra lateral, modo oscuro, "Explora experiencias" sin fixtures, cabeceras
  consistentes, contratos con estado vacío, admin bar oculto al viajero,
  lightbox sin `src=""`.
- Versión 1.39.32 — **Comunidad Fase 1**: perfil público opcional
  (`/viajero/{slug}/`), tabla `wp_tap_follows`, seguir agencias y viajeros,
  sección "Siguiendo" en `/mi-cuenta/`, tarjeta "Perfil público" en Mi perfil,
  botón de seguir en el perfil de agencia, REST
  `/tap/v1/users/{slug}`, `/followers`, `/following`, `POST/DELETE .../follow`,
  integración con privacidad (export/erase) e inventario PII, y suite
  `tests/suite_social.php`.
- Último gate: **102/102 suites E2E**, PHPStan 0, PHPCS 0, i18n 4651/4651,
  ajax-nonce 68/68, includes-check 132 archivos.

---

## Sprint 0 — Checkpoint (5 min)
- [ ] Commit + push de 1.39.31 y 1.39.32.
- Motivo: dejar un punto de retorno verificado antes de abrir más frentes.

## Sprint 1 — Seguridad e infraestructura
| # | Tarea | Impacto | Esfuerzo | Estado |
|---|---|---|---|---|
| S1 | Decidir registro abierto: `users_can_register=1` permite crear cuentas desde `/wp-login.php?action=register`. Opciones: desactivar, o limitar por IP + honeypot/captcha. | Medio | Bajo | Pendiente de decisión |
| S2 | Aplicar la config nginx endurecida en producción (`infra/nginx/site.conf.hbs`): deny `xmlrpc.php`, `tap-private/`, `readme.html`, `license.txt`, `wp-config-sample.php`, `limit_req`, real IP Cloudflare. | Alto | Bajo | Referencia y local listos; falta producción |
| S3 | Verificar HTTPS + HSTS en producción (el código lo envía solo si `is_ssl()` y `tap_hsts_enabled` está activo). | Alto | Bajo | Pendiente de entorno |
| S4 | CSP `enforce`: hoy está en `report-only` con `'unsafe-inline'`/`'unsafe-eval'`. Quedan ~47 bloques `<script>` inline y ~498 `style="..."` en plugin+tema. Extraer inline a archivos, validar en staging y recién pasar a `enforce`. | Medio | Alto | Pendiente |
| S5 | Operaciones de producción: cron real HostGator (`DISABLE_WP_CRON` + cPanel cada 5 min), reglas Cloudflare, SMTP/admin email, staging y Launch Check. Ver `docs/PRODUCTION_CHECKLIST.md` y `docs/DDoS-PROTECCION.md`. | Alto | Medio | Pendiente de entorno |

**Criterio de cierre:** sin hallazgos altos abiertos; CSP validada en staging; checklist de producción sin bloqueantes.

## Sprint 2 — Rendimiento (según `docs/RENDIMIENTO.md`)
| # | Tarea | Evidencia medida | Impacto | Esfuerzo |
|---|---|---|---|---|
| P1 | Comprimir JS en nginx: agregar `application/x-javascript` a `gzip_types` (o corregir el mime type). Actualizar `infra/nginx/`. | Local sirve todos los `.js` sin gzip: front ~145 KB → ~40 KB; admin ~5,9 MB → ~2 MB; `public.js` 38 KB → 8,7 KB. | Alto | Muy bajo |
| P2 | Login: quitar `autoplay` del HTML y usar `preload="none"`; `login.js` ya llama `play()` solo en escritorio. | Móvil descargaba 8–20 MB del MP4 de 12,1 MB aunque el JS lo pausara. | Alto | Muy bajo |
| P3 | Videos de portada: pool del hero de Inicio con clips de 1,05 / 3,28 / 11,6 / 13,8 MB; blog autoplay 1,1 MB en todos los dispositivos. Comprimir a clips livianos y no reproducir en móvil/save-data. | Inicio pesa 4–17 MB según el video elegido. | Alto | Bajo |
| P4 | CLS móvil del detalle de tour (0,18–0,36): invertir orden DOM sidebar/main y usar `grid-template-areas` en escritorio. | Escritorio CLS 0,008; móvil hasta 0,36. | Medio | Bajo |
| P5 | Destinos: lazy load + tamaños modernos en las 47 imágenes. | 2,73 MB total; `juan-santamaria-768x398.png` = 551 KB. | Medio | Bajo |
| P6 | `TAP_Perf_Budget`: dejar de escribir `tap_public_perf` en cada vista pública (opt-in o muestreo). | `update_option` = 5,98 ms por request; la opción no se muestra en ninguna pantalla. | Medio | Muy bajo |
| P7 | Cachear páginas con más consultas: `/tours/` (97), Inicio (82), Centro de soporte (73), ficha de alojamiento (53), ficha de tour (46). | Tiempo interno WP 0,07–0,39 s. | Medio | Medio |
| P8 | Admin: evaluar desencolar `wp-commands`/block-editor en pantallas propias. | WP 7.2 core carga ~5,9 MB de JS en cualquier pantalla admin (también en `/wp-admin/edit.php`). | Bajo | Medio (decisión de producto) |

**Criterio de cierre:** re-ejecutar `python3 tools/perf-benchmark.py` (navegador, móvil y HTTP) y documentar antes/después en `docs/RENDIMIENTO.md`.

## Sprint 3 — Comunidad Fase 2 (gamificación y recomendaciones)
1. **Atribución de invitados al registrarse**: hook `user_register` en `TAP_Customer_Referrals` leyendo la cookie `tap_referral_code`; `/register/?ref=CODE` muestra quién invitó y el descuento.
2. **Recomendar servicio**: botón "Recomendar" en tour/alojamiento que genera `/?ref=CODE&service=ID`, compartible por WhatsApp/email/copiar, y registra la recomendación para mostrarla en el perfil público.
3. **Puntos solo por eventos verificados** (anti-fraude):
   - Reserva referida pagada (ya existe: 5% del total, configurable, revisión manual ≥500, clawback por reembolso).
   - Reseña verificada aprobada → `TAP_Loyalty::award($uid, X, 'review', $review_id)`; bonus con foto.
   - Perfil público completo (una sola vez, `source='profile'`).
   - **No** dar puntos por clicks, follows ni compartidos.
4. **Insignias**: niveles de fidelidad/referidos + "Top reviewer", "Fotógrafo" (ya en `TAP_Reviews::user_badges`), "Embajador" (referidos), "Organizador" (recomendaciones con reserva).
5. **Ranking**: activar `[tap_referral_leaderboard]` (ya implementado, 0 páginas lo usan) en `/comunidad/` o `/invita-y-gana/` con enlace al perfil público.
6. Tests funcionales y de fraude para cada regla de puntos.

**Criterio de cierre:** recomendar un tour, que un invitado se registre y pague, ver los puntos acreditados una sola vez y la actividad en el perfil público.

## Sprint 4 — Comunidad Fase 3 (feed, notificaciones y moderación)
1. Feed público `/comunidad/` con actividad (reseñas aprobadas, recomendaciones, agencias seguidas), paginado y cacheado.
2. Notificaciones al ser seguido (email + preferencias push existentes `_tap_push_prefs`).
3. Panel de agencia: contador de seguidores y accesos desde el perfil.
4. Perfil: avatar propio (hoy Gravatar), intereses, bloquear/reportar usuario y panel de moderación admin.
5. Directorio de viajeros para descubrir perfiles.

**Criterio de cierre:** flujo completo seguir → notificación → ver actividad; reportar/bloquear funciona y se puede moderar.

## Sprint 5 — Datos, contenido y pulido
- [ ] Limpiar fixtures locales con `tools/clean-test-data.php` (primero dry-run y backup de BD): hoy hay ~7.008 tours publicados / 4.823 servicios de test que ensucian búsquedas, sitemap y métricas.
- [ ] Sembrar datos demo en `demo_viajero` (reservas, favoritos, reseñas, viajes) solo si se quiere revisar los estados con datos; hoy está limpia.
- [ ] QR de referidos local (hoy carga `api.qrserver.com`, dependencia externa).
- [ ] Mover el script inline de preferencias push de `class-front-dash-client.php` a un JS externo (avance para CSP).
- [ ] Actualizar Centro de ayuda/FAQ con la comunidad y el perfil público.
- [ ] Revisar sitemap: excluir fixtures y confirmar que solo estén URLs públicas reales.

## Decisiones de producto pendientes
1. ¿Se desactiva el registro en `wp-login.php?action=register` o se deja con límite por IP?
2. ¿Los puntos por invitar se otorgan al registrarse o solo cuando el invitado paga su primera reserva? (recomendado: solo al pagar).
3. ¿Las agencias pueden seguir viajeros o el follow es solo usuarios → agencias/usuarios?
4. ¿Los seguidores de un perfil son visibles para cualquiera o solo el contador?
5. ¿El perfil público se mantiene opt-in (privado por defecto) como está implementado?
6. ¿Se permite subir avatar propio o seguimos con Gravatar en el MVP?

---

## Progreso (2026-12-27) — plugin 1.39.33 / tema 2.0.61

Completado y verificado en este bloque:
- **S1 (parcial):** registro público con honeypot (`tap_hp_register`) y límite de 5 registros/hora por IP (`TAP_Login_Guard::limit_registration()`). Se mantiene `users_can_register=1`.
- **P1:** gzip de JS en nginx (`application/x-javascript`), Local + referencia `infra/nginx/nginx.conf.hbs`.
- **P2:** video de login sin `autoplay` en HTML y con `preload="none"`; en móvil no descarga el MP4 (20,8 MB → 0,7 MB de página).
- **P3:** blog sin autoplay en HTML + `main.js` reproduce solo en escritorio/sin reduced-motion/Save-Data; pool del hero local reducido a los clips de 3,13 MB y 1,05 MB (los de 11,6/13,8 MB se sacaron de rotación).
- **P4:** orden DOM sidebar→main en `single-tap_tour.php` + grid areas en escritorio; CLS móvil del tour 0,000 (era 0,18–0,36).
- **P5:** miniaturas `thumbnail` en la lista de Destinos; imágenes 2,22 MB → 192 KB.
- **P6:** `TAP_Perf_Budget` ya no escribe `tap_public_perf` en cada vista pública (opt-in con `TAP_PERF_PUBLIC` o filtro `tap_perf_record_public`).

Sigue pendiente: S2/S3/S5 (producción), S4 (CSP enforce), P7 (cachear páginas con más consultas), P8 (JS admin), Fases 2 y 3 de comunidad, Sprint 5 (limpieza de fixtures, QR local, script inline de push, docs/ayuda).


## Progreso (2026-12-27) — plugin 1.39.34 / tema 2.0.62

Completado: **Sprint 3 — Comunidad Fase 2**:
- Recomendaciones de servicios (`wp_tap_recommendations`, botón en fichas, sección en perfil público, REST `/tap/v1/community`).
- Puntos por eventos verificados: reseña verificada aprobada (+25, +10 con foto, clawback idempotente), perfil público completo (+10 una vez); reservas referidas pagadas ya existentes.
- Insignias "Embajador" y "Organizador" + insignias de reseñas.
- Atribución de invitados en el registro (`/register/?ref=CODE` → fila `registered` → `booked` al reservar).
- Leaderboard con enlaces a perfiles y página pública `/comunidad/`.
- Suite `tests/suite_community.php` y 103/103 suites en verde.

Pendiente: Sprint 4 (feed más rico, notificaciones de seguidores, panel de seguidores de agencia, avatar propio, report/block/moderación), Sprint 1 restante (producción, CSP enforce), P7/P8 de rendimiento y Sprint 5 (limpieza de fixtures, QR local, script inline de push, ayuda).


## Progreso (2026-12-27) — plugin 1.39.35 / tema 2.0.62

Completado: **Sprint 4 — Comunidad Fase 3**:
- Feed de actividad en `/comunidad/` y REST `/tap/v1/community` (recomendaciones + reseñas aprobadas de perfiles públicos).
- Notificación de nuevo seguidor por email/push (`tap_follow_created` → `send_new_follower`), con preferencia `followers`.
- Avatar propio en "Mi perfil" (subida/validación/redimensionado/borrado) aplicado globalmente vía `pre_get_avatar_data`.
- Bloqueo/desbloqueo de usuarios (oculta perfiles, corta follows, impide seguir) y reporte de perfiles con cola de moderación admin (descartar / resolver / desactivar perfil público).
- Tarjeta de seguidores en el perfil de la agencia y badge de seguidores en el perfil público de la agencia.
- Exportación/borrado de privacidad e inventario PII ampliados; nuevas suites `suite_community_social.php` y 104 suites totales.

Pendiente: Sprint 1 restante (producción/HTTPS/HSTS, CSP enforce, decisión de registro), P7/P8 de rendimiento y Sprint 5 (limpieza de fixtures, QR local, script inline de push, docs/ayuda).
