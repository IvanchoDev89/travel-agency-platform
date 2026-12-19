<?php
/**
 * Source of truth for the in-app help center (tap_help posts).
 *
 * Keep it aligned with docs/USER_GUIDE.md and docs/AGENCY_GUIDE.md; the
 * database copy is synced with:
 *
 *   wp --path=<wordpress> eval-file tools/sync-help-center.php
 *
 * Articles are matched by slug, so renaming a slug creates a new article
 * instead of updating the old one. Nothing is ever deleted by the sync.
 */
return [
    'categories' => [
        'viajeros'         => 'Viajeros',
        'agencias'         => 'Agencias',
        'primeros-pasos'   => 'Primeros pasos',
        'faq'              => 'FAQ',
        'administradores'  => 'Administradores',
        'desarrolladores'  => 'Desarrolladores',
    ],
    // Slugs removed from the catalog. The sync moves them to draft (never
    // deletes) so the help center stops showing them but they can be restored.
    'retired' => [
        // Setup/installation (admins read docs/INSTALLATION.md).
        'instalacion-y-configuracion',
        'configurar-onvo-pay',
        'configurar-paypal',
        'cron-real-y-tareas-programadas',
        'configurar-smtp-y-correo',
        // Admin/developer material lives in docs/ADMIN_GUIDE.md and
        // docs/DEVELOPER_GUIDE.md; the public center is for users/agencies.
        'guia-rapida-del-administrador',
        'seguridad-http-csp-y-hsts',
        'arquitectura-del-plugin',
        'como-contribuir-al-codigo',
        'tests-y-calidad',
    ],
    'articles' => [

        /* ============================== VIAJEROS ============================== */

        [
            'slug' => 'como-buscar-y-filtrar-servicios',
            'title' => 'Cómo buscar y filtrar servicios',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Usa el buscador del header (lupa) o entra a una sección del catálogo para encontrar tours, alojamientos, transporte y más.

1) Escribe un destino, actividad o nombre de servicio y pulsa Buscar.
2) En las páginas de catálogo (por ejemplo /accommodation/ o /tour/) puedes refinar los resultados con los filtros laterales: tipo, categoría/estrellas, rango de precio, amenidades, fechas y huéspedes según la sección.
3) Los filtros activos aparecen como chips: quita uno con la × o usa "Quitar todos".
4) Ordena por relevancia, precio (ascendente/descendente), mejor calificación o nombre.
5) Cambia entre vista de cuadrícula, lista o mapa con los botones de la barra superior. En el mapa, cada punto abre la ficha del servicio.

Los filtros se combinan entre sí y el contador superior siempre muestra los resultados actuales. En móvil, abre los filtros con el botón "Filtros".
TXT,
        ],
        [
            'slug' => 'como-reservo-un-tour-o-alojamiento',
            'title' => '¿Cómo reservo un tour o alojamiento?',
            'category' => 'faq',
            'content' => <<<'TXT'
1) Busca y abre el servicio que te interesa.
2) Elige fechas y cantidad de personas. En alojamientos selecciona una habitación; en tours, una fecha disponible (se respeta la capacidad).
3) Completa tus datos: nombre, email de contacto y, opcionalmente, teléfono.
4) Revisa el desglose de precio en vivo: noches/cantidad, subtotal, descuentos (Early Bird, Last Minute, Long Stay), fee de plataforma cuando aplique y total.
5) Acepta el aviso de privacidad y confirma. No se te cobra hasta completar el pago.
6) Recibirás un código de reserva (TAP-…) y podrás pagar o coordinar con la agencia.

Puedes reservar sin cuenta (checkout de invitado). La reserva puede ser de confirmación inmediata al pagar o "request" (la agencia debe confirmarla) según la configuración de cada agencia.
TXT,
        ],
        [
            'slug' => 'como-cancelar-una-reserva',
            'title' => 'Cómo cancelar una reserva',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Puedes cancelar reservas en estado pendiente, solicitada o confirmada cuyo check-in no haya pasado.

Con cuenta:
1) Entra a Mis reservas (o Mi cuenta → Mis reservas).
2) Abre la reserva y pulsa Cancelar.

Como invitado:
1) Abre el voucher con tu código de reserva.
2) Introduce tu código de reserva y el email de contacto con el que reservaste.
3) Pulsa Cancelar.

Si la reserva tenía pago realizado, el reembolso se procesa por el mismo medio de pago según la política de cancelación del servicio. Las reservas ya iniciadas no se pueden cancelar y las agencias no pueden cancelar reservas pagadas: eso lo gestiona el administrador de la plataforma.

El estado final será Cancelada o Reembolsada cuando el reembolso se ejecute.
TXT,
        ],
        [
            'slug' => 'puedo-cancelar-mi-reserva-hay-reembolso',
            'title' => '¿Puedo cancelar mi reserva? ¿Hay reembolso?',
            'category' => 'faq',
            'content' => <<<'TXT'
Sí, si tu reserva está pendiente, solicitada o confirmada y el check-in no ha pasado. El reembolso depende de la política de cancelación configurada por cada servicio (puede incluir penalidad) y se procesa por el mismo medio de pago.

Para cancelar:
- Con cuenta: Mis reservas → Cancelar.
- Como invitado: abre el voucher e introduce el código de reserva + email de contacto.

Si ya pagaste y quieres cancelar, hazlo cuanto antes para maximizar el reembolso según la política. Las reservas ya iniciadas no se pueden cancelar.
TXT,
        ],
        [
            'slug' => 'derechos-de-privacidad-ley-8968',
            'title' => 'Derechos de privacidad (Ley 8968)',
            'category' => 'viajeros',
            'content' => <<<'TXT'
La plataforma trata tus datos conforme a la Ley 8968 de Costa Rica (Protección de la Persona frente al tratamiento de sus datos personales).

En la página Privacidad puedes ejercer los derechos de:
- Acceso: saber qué datos tenemos sobre ti.
- Rectificación y actualización: corregir datos inexactos.
- Supresión: pedir el borrado cuando proceda.
- Oposición: oponerte a un tratamiento concreto.

Cada formulario de contacto o reserva pide tu consentimiento explícito y guarda registro de la finalidad (reserva, registro de agencia, lead). También puedes usar las herramientas de WordPress (Exportar/Borrar datos personales) para exportar o eliminar tus reservas, leads, consentimientos y reseñas. Si reservaste como invitado, tus datos se localizan por tu email.

Las solicitudes las resuelve el administrador del sitio desde el panel de privacidad.
TXT,
        ],
        [
            'slug' => 'checkout-como-invitado',
            'title' => 'Checkout como invitado y voucher',
            'category' => 'viajeros',
            'content' => <<<'TXT'
No necesitas cuenta para reservar. Al confirmar recibirás:
- Un código de reserva (formato TAP-XXXXXXXX-XXXXXX) en pantalla y por email.
- Un voucher público con el detalle de la reserva, precio, titular, contacto del huésped y datos de la agencia.

Guarda el código y el email: con ambos puedes ver, pagar o cancelar tu reserva sin iniciar sesión. Por seguridad, el voucher solo se muestra si el código y el email coinciden.

Presenta el voucher en el check-in. Cualquier cambio de fechas o servicios debe coordinarse con la agencia.
TXT,
        ],
        [
            'slug' => 'gestionar-mis-reservas',
            'title' => 'Gestionar mis reservas',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Con tu cuenta, entra a Mi cuenta → Mis reservas para ver reservas actuales y pasadas con estado, fechas, servicio y total. Abre cualquiera para ver su voucher.

Estados habituales:
- Pendiente: creada, esperando pago o confirmación.
- Solicitada (request): la agencia debe confirmarla.
- Confirmada: pagada o aprobada por la agencia.
- Completada: el viaje ya ocurrió.
- Cancelada / Reembolsada: reembolso ejecutado.

Las reservas pendientes sin pago se cancelan automáticamente tras la ventana configurada (24 h por defecto). Recibirás recordatorios de pago y de pre-arrival si tienes notificaciones activas.

Desde Mi cuenta también tienes Favoritos, Mis reseñas y Puntos y referidos.
TXT,
        ],
        [
            'slug' => 'favoritos-y-lista-compartida',
            'title' => 'Favoritos y lista compartida',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Con sesión iniciada, pulsa el corazón ♥ en cualquier tarjeta o página de servicio para guardarlo.

- Tus guardados están en la página Favoritos de Mi cuenta.
- Puedes compartir tu lista: el botón "Compartir mi lista" genera un enlace público de solo lectura que puedes enviar por WhatsApp, email o copiar.
- Desde la lista compartida tus acompañantes pueden ver los servicios que elegiste.
TXT,
        ],
        [
            'slug' => 'dejar-una-resena',
            'title' => 'Dejar una reseña',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Solo puedes reseñar un servicio si tienes una reserva confirmada o completada y pagada de ese servicio.

1) Abre el servicio o entra a Mi cuenta → Mis reseñas.
2) Elige valoración (1–5 estrellas), título y comentario.
3) Envía.

La reseña pasa por moderación antes de publicarse. Si procede de una reserva confirmada/completada y pagada, se muestra con el sello "Verificada". Puedes eliminar tu propia reseña desde Mis reseñas; las respuestas a reseñas son oficiales de la plataforma (las gestiona el administrador), no de la agencia.
TXT,
        ],
        [
            'slug' => 'programa-de-referidos',
            'title' => 'Programa de referidos: invita y gana',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Invita a tus contactos con tu enlace o código único.

- Tu invitado recibe un descuento en su reserva (10% por defecto).
- Tú ganas puntos canjeables cuando la reserva del invitado se completa y paga.
- Los niveles (Bronce, Plata, Oro) mejoran tus bonos con más referidos completados.
- En Mi cuenta → Puntos y referidos encuentras tu código, QR, progreso y tus referidos.

Reglas: los auto-referidos no cuentan y los puntos caducan a los 12 meses. Hay un leaderboard público de los principales referidores.
TXT,
        ],
        [
            'slug' => 'notificaciones-push',
            'title' => 'Notificaciones push',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Activa la campana del panel para recibir avisos en tu navegador:

- Confirmaciones y cambios de tus reservas, pagos y mensajes.
- Recordatorios (por ejemplo, 24 h antes de un tour).
- Puedes elegir qué recibir en las preferencias de notificación.
- Si el navegador no soporta push o lo bloqueaste, la plataforma cae automáticamente a email.
TXT,
        ],
        [
            'slug' => 'constructor-de-itinerarios',
            'title' => 'Constructor de itinerarios',
            'category' => 'viajeros',
            'content' => <<<'TXT'
En /armar-mi-viaje puedes armar un plan combinando alojamiento, tours y transporte del catálogo.

1) Agrega servicios a tu viaje.
2) Organízalos por día en la línea de tiempo.
3) Comparte tu itinerario (copiar enlace, WhatsApp) o imprímelo.
4) Puedes reservar cada actividad desde su ficha dentro del itinerario.

No necesitas cuenta para armarlo; el enlace guarda tu selección.
TXT,
        ],
        [
            'slug' => 'crear-cuenta-iniciar-sesion',
            'title' => 'Crear cuenta, iniciar sesión y recuperar contraseña',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Puedes reservar sin cuenta, pero con cuenta accedes a favoritos, reservas, reseñas y referidos.

Crear cuenta: usa el enlace Registrarse y completa el formulario. Recibirás el rol de cliente.

Iniciar sesión: entra a /wp-login.php (o Mi cuenta) con tu usuario o email y contraseña.

¿Olvidaste la contraseña? Pulsa "¿Has olvidado tu contraseña?" y te enviamos un enlace por email. Revisa spam y usa el enlace antes de que expire.

Seguridad: tras varios intentos fallidos el acceso se bloquea temporalmente. Espera unos minutos, verifica que no tengas Bloq Mayús activo y no compartas tu enlace de reserva con desconocidos.
TXT,
        ],
        [
            'slug' => 'pagar-mi-reserva',
            'title' => 'Cómo pagar mi reserva',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Si tu reserva quedó pendiente, entra al checkout desde el enlace de la reserva o desde Mis reservas.

1) Revisa el resumen y el total.
2) Elige el método disponible: Onvo Pay (tarjeta), SINPE Móvil o PayPal si el sitio lo tiene activo.
3) Completa el pago. Si usas SINPE Móvil, envía el monto exacto y guarda el comprobante.
4) Al confirmarse el pago, la reserva pasa a confirmada y recibirás el voucher por email.

Si no hay pago online disponible, coordina con la agencia: la reserva queda pendiente hasta que la agencia o el administrador la confirme. Guarda siempre tu código de reserva y el email usado.
TXT,
        ],
        [
            'slug' => 'cupones-y-descuentos',
            'title' => 'Cómo usar un cupón o descuento',
            'category' => 'viajeros',
            'content' => <<<'TXT'
En el checkout hay un campo de cupón cuando el sitio lo habilita: pega el código y aplícalo antes de pagar.

También verás descuentos automáticos cuando apliquen: Early Bird (reserva anticipada), Last Minute (última hora) y Long Stay (estancias largas).

Reglas típicas: un cupón por reserva, no acumulable con otros descuentos y válido solo dentro de sus fechas o monto mínimo. El desglose con el ahorro aparece antes de confirmar. Si un código no aplica, revisa que no haya expirado y que tu reserva cumpla las condiciones.
TXT,
        ],
        [
            'slug' => 'modificar-o-cambiar-mi-reserva',
            'title' => 'Modificar o cambiar mi reserva',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Los cambios de fechas, personas o servicios se coordinan directamente con la agencia: la plataforma no los aplica automáticamente.

1) Abre tu voucher y localiza el contacto de la agencia.
2) Escríbele con tu código de reserva y el cambio que necesitas.
3) La agencia decide si puede reacomodarte (sujeto a disponibilidad) y te confirma.

Si no puedes asistir, avísale cuanto antes: una reserva puede marcarse como no-show y, según la política del servicio, eso afecta el reembolso. Las cancelaciones sí puedes gestionarlas tú desde Mis reservas o el voucher.
TXT,
        ],
        [
            'slug' => 'reembolsos',
            'title' => 'Reembolsos: cómo funcionan',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Cuando cancelas una reserva pagada, se aplica la política de cancelación del servicio (puede incluir penalidad) y el reembolso se procesa por el mismo medio de pago.

- Se ejecuta desde la plataforma (el cliente puede cancelar; las agencias no pueden cancelar reservas pagadas, lo hace el administrador).
- Si el reembolso falla por el proveedor de pago, el sistema lo reintenta a diario.
- El tiempo en que lo ves reflejado depende de tu banco o pasarela (puede tardar varios días).
- El estado de la reserva pasa a Cancelada o Reembolsada cuando se ejecuta.

Si tienes dudas sobre el monto, revisa la política del servicio en la ficha antes de cancelar.
TXT,
        ],
        [
            'slug' => 'mi-factura-o-comprobante',
            'title' => 'Mi factura o comprobante de pago',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Al pagar recibirás el comprobante del proveedor de pago (Onvo Pay/PayPal) por email y el voucher de la reserva con el desglose.

Si necesitas factura formal:
1) Reúne tus datos fiscales (nombre, cédula/RUC, correo).
2) Solicítala a la agencia que opera el servicio o al soporte del sitio con tu código de reserva.
3) La factura la emite el prestador correspondiente.

Guarda el voucher: es tu comprobante de reserva en el check-in.
TXT,
        ],
        [
            'slug' => 'contactar-a-la-agencia',
            'title' => 'Cómo contactar a una agencia',
            'category' => 'viajeros',
            'content' => <<<'TXT'
En la página de la agencia o del servicio encontrarás sus datos de contacto (WhatsApp, teléfono, sitio web) y el formulario "Contactar agencia".

- Para dudas de un viaje en curso o cambios de una reserva: usa el contacto de la agencia con tu código de reserva.
- Para problemas con la plataforma (pago, acceso, datos): escribe al soporte del sitio.
- Los mensajes enviados por el formulario llegan al panel de la agencia como leads.

Recuerda que la agencia es quien opera el viaje; la plataforma gestiona la reserva y el pago.
TXT,
        ],
        [
            'slug' => 'seguridad-de-mi-cuenta',
            'title' => 'Seguridad de mi cuenta',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Recomendaciones:
- Usa una contraseña única y larga; cámbiala desde tu perfil.
- El acceso se bloquea temporalmente tras varios intentos fallidos (protección anti fuerza bruta).
- Cierra sesión en dispositivos compartidos.
- No compartas tu enlace de voucher ni datos de pago por mensajes no solicitados.

Qué hacemos nosotros: pagos procesados por la pasarela (la plataforma no guarda datos de tarjeta), HTTPS, y registros de auditoría donde la IP y el user-agent se guardan hasheados cuando la ley lo permite. Si detectas algo raro, cambia tu contraseña y escribe a soporte.
TXT,
        ],
        [
            'slug' => 'extras-seguro-y-waivers',
            'title' => 'Extras, seguro de viaje y waivers',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Algunos servicios ofrecen extras (traslados, equipos, seguro de viaje) y pueden pedirte aceptar un waiver o declaración de responsabilidad antes de la actividad.

- Los extras y el seguro aparecen en el desglose de precio del checkout cuando aplican.
- Si el servicio requiere waiver, se te muestra antes de confirmar o antes de la actividad; sin aceptarlo puede no permitirse participar.
- Lee siempre las condiciones: cubiertas del seguro, restricciones de edad o salud y política de no-show.

Cualquier duda sobre un extra o cobertura es de la agencia que opera el servicio.
TXT,
        ],
        [
            'slug' => 'estados-de-reserva',
            'title' => 'Estados y modos de reserva',
            'category' => 'viajeros',
            'content' => <<<'TXT'
Estados: pendiente (esperando pago/confirmación), solicitada (request), confirmada, completada, cancelada y reembolsada.

Modos:
- Normal: al pagar, la reserva se confirma automáticamente (si la agencia tiene auto-confirmación).
- Request: la reserva queda solicitada hasta que la agencia la confirme o rechace.
- Pendiente sin pago: se cancela automáticamente tras la ventana configurada (24 h por defecto).

Automatizaciones: recordatorios de pago, mensaje de pre-arrival, solicitud de reseña y auto-completado de reservas pasadas pagadas.
TXT,
        ],
        [
            'slug' => 'idiomas-y-monedas',
            'title' => 'Idiomas y monedas',
            'category' => 'viajeros',
            'content' => <<<'TXT'
El sitio ofrece español e inglés con el selector del header. El contenido principal y el asistente responden al idioma elegido.

La moneda se ajusta al idioma (por ejemplo USD en inglés y CRC en español según configuración) y puedes cambiarla desde el selector cuando esté disponible. Los precios siempre muestran la moneda activa.
TXT,
        ],

        /* ============================== AGENCIAS ============================== */

        [
            'slug' => 'como-registro-mi-agencia',
            'title' => '¿Cómo registro mi agencia?',
            'category' => 'agencias',
            'content' => <<<'TXT'
1) Entra a /register/ y completa el formulario de agencia: razón social, usuario, email y contraseña, teléfono/WhatsApp, sitio web, dirección, ciudad, país, descripción y datos legales (nombre legal, tipo y número de documento, cédula/tax id).
2) Acepta términos y privacidad.
3) Tu agencia queda Pendiente en el KYC. Un administrador revisa la documentación y la aprueba o rechaza (verás el motivo si se rechaza).
4) Aprobada: tus listados salen al catálogo, búsqueda, mapa y home. Puedes recibir el badge ✓ Verificada.
5) Ya puedes publicar servicios desde el panel de la agencia.

Mientras esté pendiente o rechazada, tus servicios quedan ocultos y no se pueden crear reservas. Los documentos KYC se guardan cifrados en reposo.
TXT,
        ],
        [
            'slug' => 'como-publico-mis-servicios',
            'title' => '¿Cómo publico mis servicios?',
            'category' => 'agencias',
            'content' => <<<'TXT'
Desde el panel de la agencia → Listados puedes crear y editar tus servicios: alojamiento, tour, transporte, alquiler de autos, botes y paquetes.

1) Elige el tipo de servicio.
2) Completa título, descripción, fotos, ubicación y precios.
3) En alojamientos agrega habitaciones (precio, capacidad, extras); en tours define horarios, cupos y disponibilidad.
4) Configura descuentos y política de cancelación cuando aplique.
5) Envía a revisión si la agencia lo requiere. Una vez publicado aparece en el catálogo.

Cada listado queda ligado a tu agencia: el panel y el front-end solo muestran tu propio inventario. Los empleados pueden editar lo publicado, pero crear/publicar/borrar es del titular.
TXT,
        ],
        [
            'slug' => 'gestionar-reservas-como-agencia',
            'title' => 'Gestionar reservas como agencia',
            'category' => 'agencias',
            'content' => <<<'TXT'
En el panel de la agencia → Operaciones ves las reservas de tu agencia.

- Confirmar: pendiente o solicitada → confirmada.
- Rechazar una solicitud (request) → cancelada.
- Completar: confirmada → completada (abre la ventana de reseña).
- Cancelar: solicitadas, pendientes o confirmadas antes del check-in, aplicando la política de cancelación.

Importante:
- Si la reserva tiene pagos recibidos, solo el administrador de la plataforma puede cancelarla (ejecuta el reembolso). Verás el aviso correspondiente.
- Empleados ven la tabla en solo lectura.
- Las pendientes sin pago se cancelan automáticamente tras la ventana configurada.
TXT,
        ],
        [
            'slug' => 'gestionar-leads-y-contactos',
            'title' => 'Gestionar leads y contactos',
            'category' => 'agencias',
            'content' => <<<'TXT'
Los mensajes del formulario "Contactar agencia" llegan a tu panel como leads.

- Se exige consentimiento explícito del contactante; sin él el envío se rechaza.
- Anti-spam: máximo 5 correos/hora por email y 10/hora por IP; los mensajes pueden pasar por moderación.
- Privacidad: nombre y email aparecen enmascarados hasta que exista una reserva confirmada y pagada con ese email. Después se muestran en claro.
- Puedes exportar tus leads a CSV (con protección contra inyección de fórmulas y las mismas reglas de enmascarado).
TXT,
        ],
        [
            'slug' => 'panel-de-la-agencia-y-roles',
            'title' => 'Panel de la agencia y roles',
            'category' => 'agencias',
            'content' => <<<'TXT'
Tu panel está en /mi-cuenta.

Roles:
- Titular (tap_agency_admin): acceso completo a Resumen, Operaciones, Finanzas, Listados y Leads.
- Empleado (tap_agency_employee): edita listados ya publicados y ve Operaciones en solo lectura; sin acceso a finanzas ni pagos.

Pestañas:
- Resumen: métricas y próximas reservas.
- Operaciones: gestión de reservas.
- Finanzas: por cobrar, en disputa, cobrado y liquidaciones.
- Listados: tu inventario.
- Leads: mensajes de contacto.
TXT,
        ],
        [
            'slug' => 'finanzas-comisiones-y-disputas',
            'title' => 'Finanzas: comisiones y disputas',
            'category' => 'agencias',
            'content' => <<<'TXT'
Cada reserva confirmada y pagada genera una comisión de plataforma sobre el subtotal del servicio.

En Finanzas ves:
- Por cobrar: comisiones pendientes de liquidar.
- En disputa: comisiones retenidas mientras una disputa está abierta.
- Cobrado: ya liquidadas.

Disputas: puedes abrir una sobre reservas confirmadas/completadas y pagadas (calidad del servicio, publicidad engañosa, cancelación o modificación, otro). Mientras está abierta, la comisión no está disponible hasta que el administrador resuelva: a tu favor (se restaura), en tu contra (se anula) o retirada (se libera).

Las respuestas oficiales a reseñas las publica el administrador, no la agencia.
TXT,
        ],
        [
            'slug' => 'liquidaciones-payouts',
            'title' => 'Liquidaciones (payouts)',
            'category' => 'agencias',
            'content' => <<<'TXT'
Las liquidaciones son manuales.

1) En Finanzas pulsa "Solicitar liquidación": tus comisiones por cobrar se agrupan en una solicitud pendiente.
2) El administrador revisa, confirma el pago (transferencia u otro medio) y lo marca como pagado; recibirás un email de comprobante.
3) Si la solicitud se cancela, las comisiones vuelven a "por cobrar".

Una agencia no puede tener dos liquidaciones pendientes a la vez. Mantén actualizados tus datos de pago/KYC para recibir transferencias.
TXT,
        ],
        [
            'slug' => 'planes-y-destacados',
            'title' => 'Planes y destacados',
            'category' => 'agencias',
            'content' => <<<'TXT'
Planes de suscripción (ejemplo de catálogo):
- Gratis: 3 listados, 0 destacados.
- Básico: 10 listados, 1 destacado y comisión reducida.
- Pro: listados ilimitados, 3 destacados y la mejor comisión.
Consulta los precios vigentes en tu panel. Los planes expiran; recibirás avisos antes del vencimiento.

Destacados: solicita meses de ★ Destacado para un listado. El administrador activa la promoción al confirmar el pago (o se activa al pagar online si está configurado). Mientras está activa, el listado aparece primero con badge en búsqueda, archivos y home; al expirar se retira solo.
TXT,
        ],
        [
            'slug' => 'descuentos-y-promociones',
            'title' => 'Descuentos y promociones',
            'category' => 'agencias',
            'content' => <<<'TXT'
Puedes configurar por alojamiento (o heredar los globales del sitio):
- Early Bird: porcentaje por reservar con antelación.
- Last Minute: porcentaje dentro de la ventana previa al check-in.
- Long Stay: porcentaje por tramos de noches.

El cliente ve el desglose del descuento y el ahorro en el checkout. También puedes crear cupones desde el panel si tu rol lo permite.
TXT,
        ],
        [
            'slug' => 'onboarding-de-la-agencia',
            'title' => 'Onboarding de la agencia',
            'category' => 'agencias',
            'content' => <<<'TXT'
Al entrar por primera vez verás "Primeros pasos":
- Checklist: crear servicio, fotos, precios, disponibilidad y publicar.
- Tooltips guiados en el dashboard.
- Emails de ayuda (día 1, 3 y 7) con consejos.
- Enlaces rápidos a crear tour, gestionar listados y ver planes.

Programa de referidos B2B: comparte el código de tu agencia; ganas un porcentaje de las comisiones de la agencia referida durante 12 meses. El seguimiento de clics y conversiones está en tu panel.
TXT,
        ],
        [
            'slug' => 'datos-de-pago-y-kyc',
            'title' => 'Datos de pago y KYC',
            'category' => 'agencias',
            'content' => <<<'TXT'
Para recibir liquidaciones necesitas tus datos de pago y documentos KYC vigentes.

- Los documentos KYC se almacenan cifrados en reposo.
- Si necesitas actualizar documentos, datos bancarios o corregir tu razón social, contacta al soporte del sitio: el administrador gestiona el KYC.
- Mantén el email y teléfono de tu agencia al día: por ahí llegan comprobantes y avisos.
- Las liquidaciones son manuales: la agencia las solicita y el administrador las paga y marca como completadas.
TXT,
        ],
        [
            'slug' => 'disponibilidad-y-calendario',
            'title' => 'Disponibilidad, calendario y bloqueos',
            'category' => 'agencias',
            'content' => <<<'TXT'
En cada servicio puedes gestionar tus fechas:

- Alojamientos: inventario y disponibilidad por habitación, con tarifas por temporada y estancia mínima cuando aplique.
- Tours: horarios, cupos y fechas de salida.
- Bloquea fechas o cierra ventas cuando no puedas operar: las fechas bloqueadas dejan de venderse.
- Revisa el calendario antes de aprobar una reserva request para evitar sobreventa.

Los descuentos (Early Bird/Last Minute/Long Stay) y las políticas de cancelación también influyen en lo que ve el cliente.
TXT,
        ],
        [
            'slug' => 'resumen-y-reportes',
            'title' => 'Resumen y reportes del panel',
            'category' => 'agencias',
            'content' => <<<'TXT'
En Resumen ves las métricas de tu agencia: reservas por estado, próximas llegadas e ingresos. Los empleados ven una versión reducida sin datos financieros.

Para análisis detallados:
- Finanzas: comisiones por cobrar, en disputa y cobradas, con historial de liquidaciones.
- Operaciones: tabla de reservas filtrable.
- Exporta reservas a CSV desde el panel y leads desde la sección de Leads (con enmascarado y protección contra fórmulas).

Los datos de reservas de otras agencias no son visibles para ti.
TXT,
        ],
        [
            'slug' => 'por-que-no-aparece-mi-servicio',
            'title' => '¿Por qué no aparece mi servicio?',
            'category' => 'agencias',
            'content' => <<<'TXT'
Revisa en este orden:
1) Tu agencia está aprobada y activa (si está pendiente o rechazada, tus servicios se ocultan).
2) El servicio está publicado (no borrador) y activo.
3) Tiene precios, fechas/disponibilidad y fotos.
4) Aparece con los filtros aplicados (tipo, precio, fechas, amenidades): prueba limpiar filtros.
5) La fecha consultada tiene disponibilidad: sin cupo no se muestra para esas fechas.

Si todo parece correcto y no aparece, contacta a soporte con el enlace del servicio.
TXT,
        ],
        [
            'slug' => 'exportar-reservas-y-leads',
            'title' => 'Exportar reservas y leads',
            'category' => 'agencias',
            'content' => <<<'TXT'
Desde el panel puedes descargar tus datos en CSV:

- Reservas: código, fechas, cliente, servicio, estado y montos de tus propias reservas.
- Leads: nombre, email y mensaje con las mismas reglas de privacidad que el panel (nombre/email enmascarados hasta que exista una reserva confirmada y pagada).

Los CSV se protegen contra inyección de fórmulas (celdas que empiezan con =, +, - o @). Ábrelos con cuidado y no los compartas con terceros: contienen datos personales.
TXT,
        ],

        /* =========================== PRIMEROS PASOS =========================== */


        /* ================================ FAQ ================================ */

        [
            'slug' => 'que-metodos-de-pago-aceptan',
            'title' => '¿Qué métodos de pago aceptan?',
            'category' => 'faq',
            'content' => <<<'TXT'
Según la configuración del sitio:
- Onvo Pay: tarjetas y métodos habilitados por la pasarela (Costa Rica).
- SINPE Móvil: transferencia inmediata costarricense cuando el sitio lo habilita.
- PayPal: opcional/legacy si está configurado.
- Pago coordinado con la agencia: la reserva queda pendiente y la agencia/administrador confirma.

Siempre verás el método disponible en el checkout antes de pagar. Los reembolsos se procesan por el mismo medio de pago.
TXT,
        ],
        [
            'slug' => 'que-es-el-sinpe-movil-y-como-funciona',
            'title' => '¿Qué es el SINPE Móvil y cómo funciona?',
            'category' => 'faq',
            'content' => <<<'TXT'
SINPE Móvil es el sistema de transferencia inmediata entre teléfonos y cuentas bancarias de Costa Rica, operado por el BCCR.

En la plataforma, si el sitio lo habilita, puedes pagar tu reserva por SINPE Móvil: se te muestran los datos de destino y el monto exacto, haces la transferencia desde tu banco y la reserva se marca como pagada cuando el pago se verifica.

Consejo: envía el monto exacto y guarda el comprobante. Si el pago no se refleja, contacta a la agencia con tu código de reserva.
TXT,
        ],
        [
            'slug' => 'la-plataforma-cumple-con-la-ley-8968-de-privacidad',
            'title' => '¿La plataforma cumple con la Ley 8968 de privacidad?',
            'category' => 'faq',
            'content' => <<<'TXT'
Sí: los datos personales se tratan con consentimiento explícito, finalidades registradas y derechos ARCO disponibles en la página Privacidad (acceso, rectificación, actualización, supresión y oposición).

También se integra con las herramientas de WordPress para exportar o borrar datos personales, y los datos de auditoría (IP/user-agent) se guardan hasheados cuando la ley lo permite. El administrador del sitio atiende las solicitudes desde el panel de privacidad.
TXT,
        ],
        [
            'slug' => 'cuanto-cobra-la-plataforma-de-comision',
            'title' => '¿Cuánto cobra la plataforma de comisión?',
            'category' => 'faq',
            'content' => <<<'TXT'
La comisión se calcula sobre el subtotal del servicio de cada reserva confirmada y pagada. El porcentaje depende del plan de la agencia o del % fijado por el administrador (los planes suelen reducir la comisión).

La agencia ve sus comisiones en Finanzas (por cobrar, en disputa, cobrado). Mientras una disputa esté abierta, la comisión queda retenida hasta resolverse. La liquidación es manual: la agencia la solicita y el administrador la paga y marca.
TXT,
        ],
        [
            'slug' => 'como-reporto-un-problema-o-bug',
            'title' => '¿Cómo reporto un problema o bug?',
            'category' => 'faq',
            'content' => <<<'TXT'
1) Anota qué hacías, qué esperabas y qué ocurrió, con la URL y la hora.
2) Adjunta captura o mensaje de error si es posible.
3) Envía el reporte por el formulario de contacto del Centro de soporte o al email de soporte del sitio.

No incluyas contraseñas, datos de tarjetas ni documentos de identidad en el reporte.
TXT,
        ],
        [
            'slug' => 'puedo-integrar-la-plataforma-en-mi-sitio-existente',
            'title' => '¿Puedo integrar la plataforma en mi sitio existente?',
            'category' => 'faq',
            'content' => <<<'TXT'
Sí: Travel Agency Platform es un plugin de WordPress. Puedes instalarlo en un WordPress existente y activar el tema incluido (o adaptar tus plantillas a los shortcodes y bloques del plugin).

Requisitos: WordPress 6.4+, PHP 8.2.35+ parcheado y MySQL 5.7+/MariaDB 10.2+. Usa un entorno de staging para probar la integración antes de ir a producción.
TXT,
        ],
        [
            'slug' => 'como-recupero-mi-contrasena',
            'title' => '¿Cómo recupero mi contraseña?',
            'category' => 'faq',
            'content' => <<<'TXT'
1) En la pantalla de acceso pulsa "¿Has olvidado tu contraseña?".
2) Escribe tu usuario o email y envía.
3) Abre el correo y sigue el enlace (revisa spam).
4) Define una contraseña nueva y vuelve a iniciar sesión.

Si no llega el correo, verifica que sea el email de tu cuenta; si el problema continúa, contacta a soporte. Por seguridad, el acceso se bloquea temporalmente tras varios intentos fallidos.
TXT,
        ],
        [
            'slug' => 'contacto-y-soporte',
            'title' => '¿Cómo contacto a soporte?',
            'category' => 'faq',
            'content' => <<<'TXT'
- Este Centro de Soporte: busca por palabra clave o navega las categorías Viajeros y Agencias.
- Email de soporte del sitio (lo verás en el pie de página y en las páginas de contacto).
- Para temas de una reserva concreta, incluye tu código de reserva y el email usado.

Para reportar un bug incluye la URL, qué esperabas y qué ocurrió. No envíes contraseñas ni datos de tarjeta.
TXT,
        ],
        [
            'slug' => 'es-seguro-pagar-en-la-plataforma',
            'title' => '¿Es seguro pagar en la plataforma?',
            'category' => 'faq',
            'content' => <<<'TXT'
Sí: el sitio funciona sobre HTTPS y los pagos se procesan en pasarelas especializadas (Onvo Pay, SINPE Móvil o PayPal según configuración). La plataforma no almacena los datos completos de tu tarjeta.

Consejos:
- Verifica que la URL sea la del sitio oficial antes de pagar.
- Guarda el voucher y el comprobante.
- Desconfía de mensajes que te pidan pagar por fuera o compartir claves de tu banco.
Si algo no cuadra, no pagues y escribe a soporte.
TXT,
        ],
        [
            'slug' => 'reserva-pendiente-que-hago',
            'title' => 'Mi reserva quedó pendiente, ¿qué hago?',
            'category' => 'faq',
            'content' => <<<'TXT'
Una reserva pendiente significa que aún no se ha pagado o confirmado.

1) Abre el checkout desde el enlace de la reserva o Mis reservas y completa el pago.
2) Si no hay pago online, contacta a la agencia con tu código de reserva.
3) Revisa tu email: puede estar el enlace de pago o la confirmación.

Las reservas pendientes sin pago se cancelan automáticamente tras la ventana configurada (24 h por defecto). Si se canceló, vuelve a reservar.
TXT,
        ],

        /* ========================== ADMINISTRADORES ========================== */

        [
            'slug' => 'guia-rapida-del-administrador',
            'title' => 'Guía rápida del administrador',
            'category' => 'administradores',
            'content' => <<<'TXT'
Antes de publicar:
- Launch Check en verde: cron real, SMTP, privacidad, HTTPS/HSTS, CSP.
- Backups automáticos y restauración probada.
- Datos de pago (Onvo/PayPal/SINPE) en modo live solo al final.
- Privacy contact real configurado en Ajustes → Privacidad.

Operación diaria:
- Revisa KYC de agencias (aprobar/rechazar con motivo).
- Resuelve disputas y solicitudes de liquidación.
- Modera reseñas y leads.
- Atiende solicitudes ARCO desde el panel de privacidad.

Seguridad: mantén WordPress, tema y plugins al día; usa usuarios con el mínimo privilegio; nunca compartas claves de wp-config.
TXT,
        ],
        [
            'slug' => 'seguridad-http-csp-y-hsts',
            'title' => 'Seguridad HTTP (CSP y HSTS)',
            'category' => 'administradores',
            'content' => <<<'TXT'
El plugin emite cabeceras de seguridad: nosniff, X-Frame-Options, Referrer-Policy, Permissions-Policy, HSTS (solo sobre HTTPS) y CSP.

La CSP arranca en modo "solo reporte": revisa los reportes antes de pasar a "Aplicar". Mientras existan scripts/estilos inline y atributos onclick, 'unsafe-inline'/'unsafe-eval' siguen permitidos y el Launch Check lo avisa.

HSTS: se envía cuando WordPress detecta HTTPS. Verifica desde fuera:
curl -sI https://TU_DOMINIO.com/ | grep -i strict-transport
En Cloudflare usa SSL Full (strict) y Always Use HTTPS.
TXT,
        ],

        /* =========================== DESARROLLADORES =========================== */

        [
            'slug' => 'arquitectura-del-plugin',
            'title' => 'Arquitectura del plugin',
            'category' => 'desarrolladores',
            'content' => <<<'TXT'
Travel Agency Platform es un plugin WordPress con autoload por classmap de Composer sobre includes/.

Capas principales:
- Núcleo: travel-agency-platform.php (constantes, autoload, hooks).
- Tipos de contenido y taxonomías (CPTs tap_*, habitaciones, agencias).
- Reservas, pagos (Onvo/PayPal), comisiones, liquidaciones y disputas.
- REST API propia en tap/v1 y endpoints AJAX con nonce.
- Paneles front (agencia, cliente) y shortcodes.
- Seguridad: login guard, rate limit, hardening, cabeceras HTTP, privacidad.
El tema aporta templates y assets de UI. Las pruebas E2E viven en tests/ y corren contra WordPress real.
TXT,
        ],
        [
            'slug' => 'como-contribuir-al-codigo',
            'title' => 'Cómo contribuir al código',
            'category' => 'desarrolladores',
            'content' => <<<'TXT'
1) Clona el repo y ejecuta composer install.
2) Copia .env.example y configura tu WordPress local (Local by Flywheel).
3) Crea una rama por cambio.
4) Antes de abrir PR pasa: make analyse, make lint, make test y make i18n-check (o make check).
5) Añade tests E2E en tests/ para cambios funcionales y actualiza docs/ y el CHANGELOG.
6) Los PRs requieren CI en verde (PHPStan, PHPCS, i18n, ajax-nonce, includes y Semgrep).
No subas wp-config, claves ni bases de datos.
TXT,
        ],
        [
            'slug' => 'tests-y-calidad',
            'title' => 'Tests y calidad',
            'category' => 'desarrolladores',
            'content' => <<<'TXT'
Gate local: make check (PHPStan + PHPCS + suite E2E + i18n-check + ajax-nonce-check + includes-check).

- Tests E2E: ./tests/run.sh contra un WordPress real; requiere TAP_TEST_ALLOW_DB_WRITES=1 porque crean y borran datos. Hay 100+ suites por dominio.
- Herramientas: tools/i18n-check.php, tools/ajax-nonce-check.php, tools/includes-check.php.
- CI: .github/workflows/ci.yml y security.yml (Semgrep con reglas propias).
- Estilo: WordPress Coding Standards con .phpcs.xml.dist.
Sugerencia: usa un sitio local desechable para la suite.
TXT,
        ],
    ],
];
