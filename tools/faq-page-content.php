<?php
/**
 * Source of truth for the /preguntas-frecuentes/ page content.
 * Synced into the page with tools/sync-faq-page.php.
 *
 * Facts about traveling to Costa Rica must stay verifiable against the
 * official sources linked in the answers (ICT/Migración, Ministerio de
 * Salud, SINAC, BCCR, 911, Ley de Tránsito 9078).
 */
return <<<'FAQ_HTML'
<p class="tap-faq-lead">Respuestas rápidas sobre reservas, pagos, cancelaciones, agencias, privacidad y viajar a Costa Rica. Si no encuentras lo que buscas, el Centro de Soporte tiene guías más detalladas.</p>

<div class="tap-faq-tools">
    <label class="screen-reader-text" for="tap-faq-search">Buscar en preguntas frecuentes</label>
    <input type="search" id="tap-faq-search" class="tap-faq-search" placeholder="Buscar una pregunta…" autocomplete="off">
</div>

<section class="tap-faq-group" data-faq-group>
    <h2>Reservas y pagos</h2>

    <details class="tap-faq-item">
        <summary>¿Cómo hago una reserva?</summary>
        <div class="tap-faq-answer"><p>Busca el tour o alojamiento, elige fechas y cantidad de personas, revisa el desglose de precio y confirma. No se te cobra hasta completar el pago. Recibirás un código de reserva (TAP-…) en pantalla y por email.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Necesito una cuenta para reservar?</summary>
        <div class="tap-faq-answer"><p>No. Puedes reservar como invitado: con tu código de reserva y el email de contacto gestionas el voucher, el pago o la cancelación sin iniciar sesión.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Qué métodos de pago aceptan?</summary>
        <div class="tap-faq-answer"><p>Onvo Pay (tarjeta), SINPE Móvil y PayPal si el sitio lo tiene activo. Cuando no hay pago en línea disponible, puedes coordinar el pago directamente con la agencia.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Qué incluyen los precios?</summary>
        <div class="tap-faq-answer"><p>Cada servicio indica lo que incluye (equipo, transporte, guía, seguro, refrigerios…). En el checkout ves el desglose: subtotal, descuentos (Early Bird, Last Minute, Long Stay), fee de la plataforma cuando aplique y total. Los alojamientos se cotizan por noche y los tours por persona.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>Mi reserva quedó pendiente, ¿qué hago?</summary>
        <div class="tap-faq-answer"><p>Complétala desde el enlace de pago o desde Mis reservas. Si queda sin pago, se cancela automáticamente después de la ventana configurada (24 h por defecto) y puedes volver a reservar.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Cómo sé si mi pago se recibió?</summary>
        <div class="tap-faq-answer"><p>La reserva pasa a <strong>Confirmada</strong> y recibes el voucher por email. Si tu reserva estaba en modo <em>request</em>, la agencia debe confirmarla antes.</p></div>
    </details>
</section>

<section class="tap-faq-group" data-faq-group>
    <h2>Viajar a Costa Rica</h2>

    <details class="tap-faq-item">
        <summary>¿Necesito visa para entrar a Costa Rica?</summary>
        <div class="tap-faq-answer"><p>Depende de tu nacionalidad: Migración clasifica los países en grupos sin visa, con visa consular o con visa restringida. El plazo de estadía y la vigencia mínima del pasaporte también dependen del grupo. Consulta la lista oficial en <a href="https://www.migracion.go.cr" target="_blank" rel="noopener">migracion.go.cr</a> o en <a href="https://www.visitcostarica.com/planning-your-trip/entry-requirements" target="_blank" rel="noopener">visitcostarica.com</a> antes de comprar el boleto.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Qué documentos me piden al llegar?</summary>
        <div class="tap-faq-answer"><p>Pasaporte vigente y legible electrónicamente, visa si tu nacionalidad la requiere, boleto de regreso o de continuación del viaje, y comprobación de medios económicos de al menos US$100 por mes o fracción de estadía legal. El oficial de Migración puede pedirte además que demuestres fondos para tu estancia.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Cuántos días puedo quedarme como turista?</summary>
        <div class="tap-faq-answer"><p>El plazo lo decide el oficial de Migración al ingresar según tu país. Grupo 1: hasta 180 días naturales no prorrogables (si te dan menos de 90, puedes prorrogar hasta 90). Grupo 2: 30 días, prorrogables hasta 90 en total. Revisa el sello de ingreso en tu pasaporte y no te quedes más de lo autorizado.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Cuál es la mejor época para viajar?</summary>
        <div class="tap-faq-answer"><p>En el Pacífico y Guanacaste la época seca va de diciembre a abril y la lluviosa de mayo a noviembre; el Caribe tiene su propio patrón, así que puede llover cuando en el resto del país hace sol. La temporada de huracanes del Atlántico (junio–noviembre) puede afectar la costa caribeña: revisa el pronóstico antes de viajar.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Qué moneda usan y puedo pagar con tarjeta?</summary>
        <div class="tap-faq-answer"><p>La moneda oficial es el colón costarricense (CRC). El dólar estadounidense se acepta ampliamente y las tarjetas de crédito/débito funcionan en zonas turísticas, con cajeros disponibles. El tipo de cambio de referencia lo publica el <a href="https://www.bccr.fi.cr" target="_blank" rel="noopener">Banco Central de Costa Rica</a>.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Qué voltaje y enchufe hay?</summary>
        <div class="tap-faq-answer"><p>110–120 V, 60 Hz, con enchufes tipo A/B (como Estados Unidos). Si vienes de Europa u otro país con 220–240 V o clavijas distintas, trae adaptador y revisa el voltaje de tus cargadores.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Qué zona horaria tiene?</summary>
        <div class="tap-faq-answer"><p>UTC−6 todo el año (hora estándar de América Central); Costa Rica no aplica horario de verano.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Puedo conducir con licencia extranjera?</summary>
        <div class="tap-faq-answer"><p>Sí: la Ley de Tránsito permite conducir el mismo tipo de vehículo que habilita tu licencia durante el plazo de tu estadía legal como turista, con la licencia original y el pasaporte con sello de ingreso. Todo vehículo debe tener el seguro obligatorio (SOA); en alquiler la empresa exige coberturas adicionales. Confirma con la rentadora antes de reservar.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Necesito vacuna contra la fiebre amarilla?</summary>
        <div class="tap-faq-answer"><p>Solo si vienes de zonas de riesgo de fiebre amarilla (varios países de África y Sudamérica): se exige el certificado internacional de vacunación al ingresar. Revisa la lista vigente y las excepciones en el <a href="https://www.ministeriodesalud.go.cr" target="_blank" rel="noopener">Ministerio de Salud</a>.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Cómo visito los parques nacionales?</summary>
        <div class="tap-faq-answer"><p>Muchos parques requieren reserva previa en el sistema oficial de <a href="https://www.sinac.go.cr" target="_blank" rel="noopener">SINAC</a> (<a href="https://serviciosenlinea.sinac.go.cr" target="_blank" rel="noopener">serviciosenlinea.sinac.go.cr</a>); otros venden en la boletería del parque. La tarifa de no residente varía por parque (aprox. US$5–25 con IVA). Compra solo en canales oficiales y lleva tu pasaporte.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Cuál es el número de emergencias?</summary>
        <div class="tap-faq-answer"><p>911 en todo el país (Sistema de Emergencias 9-1-1, que coordina policía, bomberos, Cruz Roja y hospitales). Más info en <a href="https://www.911.go.cr" target="_blank" rel="noopener">911.go.cr</a>.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Se acostumbra propina?</summary>
        <div class="tap-faq-answer"><p>En restaurantes suele incluirse un 10% de servicio en la cuenta; si no está incluido, dejar 10% es lo habitual. En tours y taxis la propina es opcional.</p></div>
    </details>
</section>

<section class="tap-faq-group" data-faq-group>
    <h2>Cancelaciones y reembolsos</h2>

    <details class="tap-faq-item">
        <summary>¿Puedo cancelar mi reserva?</summary>
        <div class="tap-faq-answer"><p>Sí, si está pendiente, solicitada o confirmada y el check-in no ha pasado. Hazlo desde Mis reservas o desde el voucher (invitados: código de reserva + email).</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Hay reembolso?</summary>
        <div class="tap-faq-answer"><p>Se aplica la política de cancelación del servicio (puede incluir penalidad) y el reembolso se procesa por el mismo medio de pago. Si el proveedor falla, el sistema reintenta a diario; el tiempo en reflejarse depende de tu banco o pasarela.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Puedo cambiar las fechas de mi reserva?</summary>
        <div class="tap-faq-answer"><p>Los cambios se coordinan con la agencia que opera el servicio, según disponibilidad. Escríbeles con tu código de reserva y el cambio que necesitas.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Y si no puedo asistir?</summary>
        <div class="tap-faq-answer"><p>Avísale a la agencia cuanto antes. La reserva puede marcarse como no-show y, según la política del servicio, eso afecta el reembolso.</p></div>
    </details>
</section>

<section class="tap-faq-group" data-faq-group>
    <h2>Cuenta, favoritos y acceso</h2>

    <details class="tap-faq-item">
        <summary>¿Cómo creo una cuenta?</summary>
        <div class="tap-faq-answer"><p>Desde Registrarse o al reservar. Con cuenta accedes a tus reservas, favoritos, reseñas, puntos de referido y al panel Mi cuenta.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>Olvidé mi contraseña, ¿qué hago?</summary>
        <div class="tap-faq-answer"><p>Usa “¿Has olvidado tu contraseña?” en la pantalla de acceso y sigue el enlace que llega por email (revisa spam). Tras varios intentos fallidos el acceso se bloquea temporalmente por seguridad.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Para qué sirven los favoritos?</summary>
        <div class="tap-faq-answer"><p>Guarda servicios con el corazón ♥ y compártelos: tu lista genera un enlace público de solo lectura para enviar a quien viaje contigo.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Cómo gano puntos con referidos?</summary>
        <div class="tap-faq-answer"><p>Comparte tu código o enlace: el invitado recibe un descuento y tú ganas puntos cuando su reserva se completa y se paga. Los niveles Bronce, Plata y Oro mejoran tus bonos.</p></div>
    </details>
</section>

<section class="tap-faq-group" data-faq-group>
    <h2>Para agencias</h2>

    <details class="tap-faq-item">
        <summary>¿Cómo registro mi agencia?</summary>
        <div class="tap-faq-answer"><p>En /register/ completas los datos de la agencia y el KYC. Un administrador revisa y aprueba o rechaza; una vez aprobada, tus servicios aparecen en el catálogo. Los documentos KYC se guardan cifrados.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Qué puedo publicar?</summary>
        <div class="tap-faq-answer"><p>Alojamientos, tours, transporte, alquiler de autos, botes y paquetes desde el panel de la agencia, con habitaciones, precios, disponibilidad y descuentos.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Cómo cobro mis comisiones?</summary>
        <div class="tap-faq-answer"><p>En Finanzas solicitas una liquidación cuando tienes comisiones por cobrar; el administrador la paga y la marca como completada. También puedes abrir disputas sobre una reserva: mientras estén abiertas, la comisión no está disponible.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Cómo funciona la comisión de la plataforma?</summary>
        <div class="tap-faq-answer"><p>Se calcula sobre el subtotal del servicio de cada reserva confirmada y pagada. El porcentaje depende de tu plan o del que configure la plataforma; lo ves en tu panel de Finanzas.</p></div>
    </details>
</section>

<section class="tap-faq-group" data-faq-group>
    <h2>Privacidad y seguridad</h2>

    <details class="tap-faq-item">
        <summary>¿Cómo protegen mis datos?</summary>
        <div class="tap-faq-answer"><p>Conforme a la Ley 8968: consentimiento explícito, finalidades registradas y derechos de acceso, rectificación, actualización, supresión y oposición en la página Privacidad. También puedes exportar o borrar tus datos con las herramientas de WordPress.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>¿Es seguro pagar en la plataforma?</summary>
        <div class="tap-faq-answer"><p>Sí: el sitio usa HTTPS y los pagos se procesan en pasarelas especializadas (Onvo Pay, SINPE Móvil o PayPal). La plataforma no almacena los datos completos de tu tarjeta.</p></div>
    </details>
</section>

<section class="tap-faq-group" data-faq-group>
    <h2>Soporte</h2>

    <details class="tap-faq-item">
        <summary>¿Cómo contacto a soporte?</summary>
        <div class="tap-faq-answer"><p>Escríbenos al email de soporte del sitio o visita el Centro de Soporte para guías detalladas. Si es sobre una reserva, incluye tu código de reserva y el email usado.</p></div>
    </details>

    <details class="tap-faq-item">
        <summary>Encontré un error en el sitio, ¿cómo lo reporto?</summary>
        <div class="tap-faq-answer"><p>Cuéntanos la URL, qué esperabas que pasara y qué ocurrió (con captura si puedes). Nunca envíes contraseñas ni datos de tarjeta.</p></div>
    </details>
</section>

<p class="tap-faq-empty" hidden>No hay preguntas que coincidan con tu búsqueda. Prueba con otra palabra.</p>

<div class="tap-faq-contact">
    <h2>¿No encontraste tu respuesta?</h2>
    <p>El Centro de Soporte tiene guías completas para viajeros y agencias.</p>
    <a class="tap-btn tap-btn-primary" href="/centro-de-soporte/">Ir al Centro de Soporte</a>
</div>
FAQ_HTML;
