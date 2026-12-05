{{--
    Aviso de privacidad INTEGRAL (LFPDPPP, DOF 20-mar-2025). Versión en config/privacy.php
    (documents.privacy_integral.version): si cambias el fondo de este texto, sube la versión y los pacientes lo
    reaceptarán al entrar. El hash de este archivo queda en legal_documents.
--}}
<div id="intro">
    <p class="lead font-weight-bold">Versión 2026-10-21 · Vigente desde el 21 de octubre de 2026</p>
    <p>
        Este aviso explica qué datos personales se tratan en <strong>Exclie</strong> (expediente clínico electrónico,
        portal del paciente, agenda, telemedicina y herramientas de inteligencia artificial), para qué, con quién se
        comparten y cómo puedes ejercer tus derechos. Se emite conforme a la Ley Federal de Protección de Datos
        Personales en Posesión de los Particulares publicada en el Diario Oficial de la Federación el 20 de marzo de
        2025 (la "Ley").
    </p>
    <p><strong>No vendemos tus datos. No usamos tus datos de salud para publicidad.</strong></p>
</div>

<div id="responsable">
    <h2>1. ¿Quién es responsable de tus datos?</h2>
    <p>En Exclie participan dos responsables distintos, según el tipo de dato:</p>
    <div class="table-responsive">
        <table class="legal-table">
            <thead><tr><th>Datos</th><th>Responsable</th><th>Papel de Exclie</th></tr></thead>
            <tbody>
                <tr>
                    <td><strong>Tu expediente clínico</strong>: consultas, diagnósticos, recetas, estudios, resultados, imágenes y demás información de salud que registra tu médico.</td>
                    <td><strong>Tu médico o la clínica que te atiende</strong>, que decide sobre su tratamiento y debe darte su propio aviso de privacidad.</td>
                    <td><strong>Encargado</strong>: tratamos esos datos solo por cuenta e instrucciones de tu médico, para operar la plataforma, y no los usamos para fines propios.</td>
                </tr>
                <tr>
                    <td><strong>Tu cuenta de usuario y el portal del paciente</strong>: nombre, correo, teléfono, contraseña (cifrada), inicio de sesión con Google, preferencias, consentimientos y bitácoras de acceso.</td>
                    <td><strong>[Razón social del responsable]</strong></td>
                    <td><strong>Responsable</strong> de esos datos.</td>
                </tr>
            </tbody>
        </table>
    </div>
    <ul>
        <li><strong>[Razón social del responsable]</strong> — [domicilio completo].</li>
        <li><strong>Departamento de datos personales:</strong> [persona encargada] · <strong>[correo de privacidad]</strong> · [teléfono].</li>
    </ul>
    <p>Si tienes una solicitud sobre tu expediente clínico, puedes presentarla en el portal o en el correo anterior: la turnamos a tu médico, que es quien la resuelve, y te acompañamos con los plazos.</p>
</div>

<div id="datos">
    <h2>2. ¿Qué datos se tratan?</h2>
    <h3>Identificación y contacto</h3>
    <ul>
        <li>Nombre, fecha de nacimiento, sexo, CURP, domicilio, teléfono, correo electrónico y fotografía.</li>
        <li>Datos de una identificación oficial cuando tu médico la captura para darte de alta.</li>
        <li>Datos de facturación (RFC, régimen y domicilio fiscal) cuando pides un comprobante.</li>
    </ul>
    <h3>Datos personales sensibles (salud)</h3>
    <ul>
        <li>Historia clínica: antecedentes personales, familiares, gineco-obstétricos, hábitos, alergias y medicamentos.</li>
        <li>Consultas, signos vitales, diagnósticos, recetas, órdenes de estudio, resultados, imágenes clínicas, estudios de radiología (DICOM) y bioseñales.</li>
        <li>Cuestionarios de salud que contestes y, si lo usas, lo que conversas con el acompañante o el asistente del portal.</li>
    </ul>
    <p>Los datos de salud son <strong>datos personales sensibles</strong>: solo se tratan con tu <strong>consentimiento expreso</strong> (o el de tu madre, padre o tutor), salvo las excepciones de la Ley, como la atención médica o una urgencia.</p>
    <h3>Uso de la plataforma</h3>
    <ul>
        <li>Registros de acceso (quién abrió tu expediente y cuándo), dirección IP, navegador y dispositivo, para seguridad y auditoría.</li>
        <li>Si eliges "Continuar con Google": nombre, correo, foto e identificador de tu cuenta de Google (<a href="#google">ver detalle</a>).</li>
        <li>Pagos: los procesa Stripe; Exclie no guarda el número completo de tu tarjeta.</li>
    </ul>
</div>

<div id="finalidades">
    <h2>3. ¿Para qué usamos tus datos?</h2>
    <h3>Finalidades necesarias para el servicio</h3>
    <ul>
        <li>Integrar, conservar y consultar tu expediente clínico electrónico (NOM-004-SSA3-2012 y NOM-024-SSA3-2012).</li>
        <li>Agendar citas, enviarte recordatorios y realizar consultas a distancia (telemedicina).</li>
        <li>Emitir recetas, órdenes, informes y constancias, incluidos los firmados con e.firma y su verificación por código QR.</li>
        <li>Darte acceso al portal del paciente: ver y descargar tu información y tus documentos.</li>
        <li>Cobrar servicios y emitir comprobantes fiscales.</li>
        <li>Seguridad de la información, bitácoras y atención de tus derechos.</li>
        <li>Cumplir obligaciones legales, como los reportes que piden las autoridades sanitarias.</li>
    </ul>
    <h3>Finalidades adicionales (puedes negarte)</h3>
    <ul>
        <li>Estadísticas internas con datos <strong>anonimizados</strong> para mejorar la plataforma.</li>
        <li>Avisos sobre novedades de Exclie (sin usar tus datos de salud).</li>
    </ul>
    <p>Si no quieres que tus datos se usen para estas finalidades adicionales, escríbenos a [correo de privacidad] o indícalo en el portal. Negarte no afecta tu atención.</p>
</div>

<div id="ia">
    <h2>4. Inteligencia artificial</h2>
    <p>Exclie ofrece herramientas de inteligencia artificial (IA) de apoyo:</p>
    <ul>
        <li><strong>Para tu médico</strong> (asistente "Residente"): resume tu expediente, propone borradores de notas, recetas u órdenes y transcribe dictados. <strong>Es apoyo: todo borrador lo revisa, corrige y firma tu médico, que es quien decide.</strong></li>
        <li><strong>Para ti</strong> en el portal (asistente que explica y acompañante): te explica en lenguaje sencillo la información de tu expediente. No diagnostica, no receta ni sustituye la consulta.</li>
    </ul>
    <p>Para dar estos servicios, la información necesaria se envía a proveedores de IA que actúan como encargados: <strong>Google Cloud</strong> (Vertex AI: modelos Gemini, MedGemma y Claude ejecutado en Google Cloud), que atiende todo lo que lleva datos de pacientes, y <strong>Anthropic</strong> (modelos Claude por su servicio directo), solo para el asistente del médico dentro del expediente. Las funciones sin datos de pacientes (por ejemplo, ideas de recetas de cocina o imágenes ilustrativas) usan otros servicios de Google. Conforme a sus condiciones para empresas, estos proveedores no usan esa información para entrenar sus modelos.</p>
    <p><strong>Tu derecho a oponerte:</strong> puedes oponerte a que tus datos se traten con IA y a cualquier decisión que se base únicamente en un tratamiento automatizado. Desde el portal, en <em>Mi privacidad</em>, puedes revocar tu consentimiento de IA u oponerte; a partir de ese momento las herramientas de IA dejan de usarse con tu expediente (tu médico te sigue atendiendo igual).</p>
</div>

<div id="consentimiento">
    <h2>5. Tu consentimiento y cómo revocarlo</h2>
    <p>En el portal, en <em>Mi privacidad</em>, puedes dar o revocar en cualquier momento tu consentimiento expreso para:</p>
    <ul>
        <li>el tratamiento de tus datos de salud;</li>
        <li>el uso de inteligencia artificial con tu expediente;</li>
        <li>la atención a distancia (telemedicina, Ley General de Salud);</li>
        <li>compartir tu expediente con otros médicos que tú elijas.</li>
    </ul>
    <p>Cada decisión queda registrada con fecha y hora. La revocación no tiene efectos hacia atrás y no obliga a borrar la información que la ley ordena conservar (el expediente clínico se conserva al menos 5 años).</p>
    <p>En menores de edad o personas en estado de interdicción, el consentimiento lo da su madre, padre o tutor.</p>
</div>

<div id="compartir">
    <h2>6. ¿Con quién se comparten tus datos?</h2>
    <h3>Encargados (proveedores que trabajan por cuenta de Exclie o de tu médico)</h3>
    <div class="table-responsive">
        <table class="legal-table">
            <thead><tr><th>Proveedor</th><th>Para qué</th><th>Dónde</th></tr></thead>
            <tbody>
                <tr><td><strong>Google Cloud</strong> (Google LLC)</td><td>Servidores, base de datos, almacenamiento de archivos y llaves de cifrado; modelos de IA en Vertex AI (Gemini, MedGemma, Claude).</td><td>Estados Unidos</td></tr>
                <tr><td><strong>Anthropic</strong> (Anthropic PBC)</td><td>Modelos de IA Claude para el asistente del médico.</td><td>Estados Unidos</td></tr>
                <tr><td><strong>Stripe</strong></td><td>Procesar pagos.</td><td>Estados Unidos</td></tr>
                <tr><td>Proveedores de correo, WhatsApp y SMS</td><td>Enviar recordatorios, enlaces de acceso y avisos.</td><td>México y extranjero</td></tr>
                <tr><td>Google Meet / Google Calendar</td><td>Videoconsultas y agenda, si tu médico los usa.</td><td>Estados Unidos</td></tr>
            </tbody>
        </table>
    </div>
    <p>Los encargados tienen prohibido usar tus datos para fines propios y deben protegerlos con medidas de seguridad equivalentes.</p>
    <h3>Transferencias</h3>
    <ul>
        <li><strong>A otros médicos o instituciones de salud</strong> que tú autorices (por ejemplo, al compartir tu expediente o pedir una segunda opinión), o cuando sea necesario para tu atención.</li>
        <li><strong>A autoridades sanitarias</strong> (Secretaría de Salud, COFEPRIS) en los reportes que exige la ley, y a autoridades que lo ordenen legalmente.</li>
        <li><strong>A aseguradoras</strong> solo cuando tú lo pidas o lo autorices, para trámites de tu póliza.</li>
    </ul>
    <p>Las transferencias necesarias para tu atención médica o exigidas por ley no requieren tu consentimiento; las demás sí.</p>
</div>

<div id="arco">
    <h2>7. Tus derechos ARCO</h2>
    <p>Puedes <strong>A</strong>cceder a tus datos, pedir su <strong>R</strong>ectificación si son inexactos, su <strong>C</strong>ancelación, u <strong>O</strong>ponerte a su tratamiento para fines específicos.</p>
    <ul>
        <li><strong>Cómo:</strong> en el portal, en <em>Mi privacidad → Mis solicitudes</em>, o por correo a [correo de privacidad]. Indica qué datos y qué necesitas. En el portal tu identidad ya queda acreditada con tu cuenta; por correo te pediremos una identificación.</li>
        <li><strong>Acceso inmediato:</strong> en <em>Mi copia</em> puedes descargar tu expediente (historia clínica, diagnósticos, tratamientos, documentos emitidos, resultados y vacunas) en cualquier momento.</li>
        <li><strong>Plazos:</strong> recibes respuesta en un máximo de <strong>20 días hábiles</strong> y, si procede, se hace efectiva dentro de los <strong>15 días hábiles</strong> siguientes. El plazo de respuesta puede ampliarse una sola vez por un periodo igual, con motivo, y te avisamos.</li>
        <li><strong>Costo:</strong> gratuito; solo podrían cobrarse gastos de envío o reproducción en copias certificadas.</li>
        <li><strong>Límites:</strong> el expediente clínico no puede cancelarse antes de los plazos de conservación de la NOM-004-SSA3-2012; en ese caso se bloquea su uso para otras finalidades.</li>
    </ul>
    <p>Si no estás conforme con la respuesta, puedes acudir a la <strong>Secretaría Anticorrupción y Buen Gobierno</strong>, autoridad en materia de protección de datos personales.</p>
</div>

<div id="limitar">
    <h2>8. Cómo limitar el uso de tus datos</h2>
    <p>Además de revocar consentimientos en el portal, puedes pedirnos dejar de recibir avisos ([correo de privacidad]) o inscribirte en el Registro Público para Evitar Publicidad de la PROFECO.</p>
</div>

<div id="google">
    <h2>9. Datos que obtenemos de tu cuenta de Google</h2>
    <ul>
        <li><strong>Nombre, correo, foto e identificador</strong> (permisos <em>openid</em>, <em>email</em> y <em>profile</em>): para crear tu cuenta e identificarte.</li>
        <li><strong>Google Calendar</strong> (<em>calendar.readonly</em> y <em>calendar.events</em>), solo si un médico conecta su calendario: para mostrar su disponibilidad y crear o actualizar las citas que agenda en Exclie.</li>
    </ul>
    <p>El uso de la información recibida de las API de Google se ajusta a la <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener">Política de Datos de Usuario de los Servicios de API de Google</a>, incluidos los requisitos de Uso Limitado. Puedes revocar el acceso en <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener">myaccount.google.com/permissions</a>.</p>
</div>

<div id="retencion">
    <h2>10. Conservación</h2>
    <p>El expediente clínico se conserva al menos <strong>5 años</strong> desde la última atención (NOM-004-SSA3-2012). Los datos de tu cuenta se conservan mientras esté activa y después solo lo necesario para obligaciones legales. Al terminar los plazos, la información se suprime o se anonimiza de forma segura.</p>
</div>

<div id="seguridad">
    <h2>11. Seguridad</h2>
    <ul>
        <li>Cifrado en tránsito (TLS) y en reposo; llaves de firma electrónica protegidas con un servicio de llaves en la nube.</li>
        <li>Acceso por roles: cada médico ve solo a sus pacientes; tú ves en el portal quién abrió tu expediente.</li>
        <li>Respaldos diarios, bitácoras inalterables y un procedimiento para avisarte si ocurre una vulneración que afecte tus derechos.</li>
    </ul>
</div>

<div id="cookies">
    <h2>12. Cookies</h2>
    <p>Usamos cookies esenciales para mantener tu sesión segura y, de forma opcional, analíticas anónimas para mejorar el sitio. Puedes bloquearlas en tu navegador; algunas funciones podrían dejar de operar.</p>
</div>

<div id="cambios">
    <h2>13. Cambios a este aviso</h2>
    <p>Si este aviso cambia, publicaremos la nueva versión en esta página y te la mostraremos en el portal al entrar para que la conozcas y, cuando corresponda, la aceptes. Cada versión queda registrada con su fecha.</p>
</div>

<div id="contacto">
    <h2>14. Contacto</h2>
    <p>Departamento de datos personales: <strong>[correo de privacidad]</strong> · [persona encargada] · [teléfono].</p>
    <p>Aviso de privacidad simplificado: <a href="{{ route('c26.legal.privacy-simplified') }}">{{ route('c26.legal.privacy-simplified') }}</a></p>
</div>
