@extends('legal._layout')

@section('title', 'Condiciones del servicio')
@section('canonical', url('/condiciones-del-servicio'))

@section('content')

                <div id="intro">
                    <p class="lead font-weight-bold">Versión 2026-10-19 · Última actualización: 19 de octubre de 2026</p>
                    <p>
                        Estas Condiciones del Servicio ("Condiciones") regulan el uso de <strong>Exclie</strong>: el sitio
                        [dominio de la instalación], sus aplicaciones y servicios (la "Plataforma"). Las escribimos en lenguaje claro a
                        propósito; si algo no se entiende, escríbenos antes de aceptar.
                    </p>
                </div>

                <div id="aceptacion">
                    <h2>1. Partes y aceptación</h2>
                    <p>
                        Estas Condiciones son un acuerdo entre <strong>[Razón social del responsable]</strong> ("Exclie", "nosotros") y
                        quien usa la Plataforma: el profesional de la salud o la institución que lleva expedientes ("el
                        Médico"), su personal (asistentes, recepción, otros médicos del equipo) y los pacientes que entran
                        al Portal del Paciente ("el Paciente").
                    </p>
                    <p>
                        Las aceptas al crear tu cuenta marcando la casilla correspondiente. Guardamos la versión que
                        aceptaste y la fecha. Si no estás de acuerdo, no uses la Plataforma.
                    </p>
                </div>

                <div id="descripcion">
                    <h2>2. Qué es Exclie</h2>
                    <p>
                        Exclie es un software de expediente clínico electrónico: consultas, recetas, agenda, archivos,
                        imagenología (DICOM), bioseñales, portal del paciente y herramientas de inteligencia artificial de
                        apoyo. El expediente, las consultas, las recetas, la agenda y el portal son <strong>gratuitos</strong>;
                        se pagan solo los servicios de IA (por créditos) y los demás servicios que se indiquen con su
                        precio antes de usarlos.
                    </p>
                    <p>
                        <strong>Exclie no presta servicios de atención médica</strong> ni sustituye la valoración de un
                        profesional. Las funciones de la Plataforma son de registro, organización y apoyo documental; no
                        están destinadas a diagnosticar ni a decidir tratamientos por sí mismas.
                    </p>
                </div>

                <div id="datos">
                    <h2>3. Quién es dueño de los datos y qué papel tiene Exclie</h2>
                    <ul>
                        <li><strong>El expediente es del Médico y de sus pacientes, no de Exclie.</strong> El Médico (o la
                            institución) es el <em>responsable</em> del tratamiento de los datos personales y de salud de sus
                            pacientes, conforme a la Ley Federal de Protección de Datos Personales en Posesión de los
                            Particulares (DOF 20-mar-2025) y a la NOM-004-SSA3-2012.</li>
                        <li><strong>Exclie actúa como <em>encargado</em>:</strong> trata esos datos solo para prestar el
                            servicio y siguiendo las instrucciones del Médico; no los usa para fines propios, no los vende y
                            no los comparte con terceros salvo los proveedores que nos ayudan a operar (sub-encargados) o una
                            autoridad que los pida con fundamento legal. Las obligaciones de encargado se detallan en el
                            contrato de encargo que forma parte de estas Condiciones.</li>
                        <li><strong>Sub-encargados actuales:</strong> Google Cloud (servidores, almacenamiento de archivos,
                            llaves de cifrado y modelos Gemini/MedGemma), Anthropic (modelos Claude), Stripe (solo datos de
                            pago, nunca el expediente), proveedores de correo, WhatsApp y SMS (recordatorios y enlaces de
                            activación) y, si el Médico los usa, Google Meet y Google Calendar. Avisaremos de cualquier cambio
                            en esta lista.</li>
                        <li><strong>Portal del Paciente:</strong> el Paciente ve una copia de la información que su Médico
                            decide compartirle (recetas, documentos firmados, resultados). Para corregir o cancelar datos de su
                            expediente, el Paciente se dirige a su Médico; Exclie ayuda al Médico a atender esas solicitudes.</li>
                        <li><strong>Datos de tu propia cuenta</strong> (nombre, correo, cédula, datos de pago): de esos Exclie
                            sí es responsable y los trata según el <a href="{{ route('privacy.policy') }}">aviso de privacidad</a>.</li>
                        <li><strong>La Plataforma</strong> (software, diseño, marcas) es propiedad de Exclie. Te damos una
                            licencia personal, no exclusiva e intransferible para usarla mientras tengas cuenta.</li>
                    </ul>
                </div>

                <div id="responsabilidad">
                    <h2>4. Responsabilidad clínica</h2>
                    <div class="alert alert-secondary text-dark" role="note">
                        <strong>Importante:</strong> las decisiones clínicas son siempre del Médico.
                    </div>
                    <ul>
                        <li><strong>Médico:</strong> eres responsable del contenido del expediente, de tus diagnósticos,
                            tratamientos y recetas, y de cumplir las normas que te aplican (NOM-004, Reglamento de la Ley
                            General de Salud en materia de prestación de servicios de atención médica, Reglamento de Insumos
                            para la Salud, entre otras). Debes contar con el consentimiento de tus pacientes cuando la ley lo
                            exija y darles tu propio aviso de privacidad.</li>
                        <li><strong>Correcciones:</strong> Exclie guarda una versión completa de cada consulta antes de cada
                            edición y una bitácora de quién cambió qué y cuándo. No se puede borrar el historial de versiones.</li>
                        <li><strong>Paciente:</strong> lo que ves en el portal es informativo y lo pone ahí tu médico. Ante una
                            emergencia acude de inmediato a urgencias o llama al 911.</li>
                    </ul>
                </div>

                <div id="ia">
                    <h2>5. Inteligencia artificial: apoyo, nunca decisión</h2>
                    <ul>
                        <li>Las herramientas de IA (asistente Residente, dictado, resúmenes, llenado de informes de
                            aseguradoras, apoyo en imágenes) <strong>proponen borradores</strong>. Nada se guarda en el
                            expediente, se firma o se envía sin que una persona lo revise y lo confirme.</li>
                        <li>La IA puede equivocarse. El Médico verifica cada resultado antes de usarlo. Exclie no presenta sus
                            funciones de IA como diagnóstico.</li>
                        <li>Para generar las respuestas, la información necesaria se envía a los sub-encargados de IA
                            señalados en la sección 3, bajo condiciones empresariales de pago que no autorizan usarla para entrenar sus
                            modelos. Exclie tampoco usa los expedientes para entrenar modelos.</li>
                        <li>Exclie no toma decisiones automatizadas que produzcan efectos sobre pacientes o médicos sin
                            intervención humana.</li>
                    </ul>
                </div>

                <div id="firma">
                    <h2>6. e.firma y documentos firmados</h2>
                    <ul>
                        <li>Puedes firmar recetas y otros documentos con tu e.firma del SAT. Tu llave privada se guarda
                            cifrada con llaves administradas en Google Cloud KMS; solo se puede usar después de que tú la
                            desbloqueas con tu contraseña, por una jornada, y puedes bloquearla en cualquier momento.</li>
                        <li>Cada documento firmado lleva folio, sello digital y un código QR que cualquier farmacia,
                            laboratorio u hospital puede abrir para verificar que el documento es auténtico y está vigente.
                            La página de verificación muestra solo los datos necesarios para esa comprobación.</li>
                        <li>La e.firma es personal: eres responsable de su uso, de mantener tu contraseña en secreto y de
                            avisarnos si sospechas que alguien más la usó. Un documento firmado no se modifica; si hay un
                            error se cancela y se emite uno nuevo.</li>
                    </ul>
                </div>

                <div id="pagos">
                    <h2>7. Precios, créditos y pagos</h2>
                    <ul>
                        <li><strong>Gratis:</strong> expediente, consultas, recetas, agenda y portal del paciente.</li>
                        <li><strong>Créditos de IA:</strong> los servicios de IA consumen créditos. Al registrarte recibes
                            créditos de bienvenida. Puedes comprar más en paquetes; cada compra es un <strong>pago único</strong>:
                            ves el número de créditos y el precio total en pesos mexicanos antes de pagar.</li>
                        <li><strong>Saldo de cortesía:</strong> para no cortarte a la mitad de una consulta, tu saldo puede
                            quedar temporalmente en negativo hasta un límite que verás en tu pantalla de créditos. Ese saldo
                            se descuenta de tu siguiente recarga; <strong>nunca se cobra automáticamente a tu tarjeta</strong>.</li>
                        <li><strong>Vigencia:</strong> los créditos comprados no caducan mientras tu cuenta esté activa.</li>
                        <li><strong>Procesamiento:</strong> los pagos los procesa Stripe. Exclie no ve ni guarda los datos
                            completos de tu tarjeta y no la deja guardada para cobros posteriores. Recibes un comprobante de
                            cada compra.</li>
                        <li><strong>Reembolsos:</strong> un cargo que no reconozcas, duplicado o de una compra cuyos créditos
                            no se acreditaron se reembolsa completo. Para cualquier otra solicitud escríbenos y la resolvemos
                            conforme a la Ley Federal de Protección al Consumidor.</li>
                        <li><strong>Cobros del Médico a sus pacientes:</strong> si el Médico registra o cobra sus consultas a
                            través de la Plataforma, esa relación comercial es entre el Médico y su paciente; Exclie solo
                            provee la herramienta.</li>
                    </ul>
                </div>

                <div id="recurrentes">
                    <h2>8. Cobros recurrentes (artículo 76 Bis de la Ley Federal de Protección al Consumidor)</h2>
                    <p>
                        <strong>Hoy Exclie no tiene suscripciones ni cargos automáticos.</strong> Ningún cargo se hace sin
                        que tú lo inicies y lo confirmes en la pantalla de pago.
                    </p>
                    <p>Si en el futuro ofrecemos un plan con renovación automática, solo te lo cobraremos si:</p>
                    <ol>
                        <li>Lo aceptas de forma <strong>expresa y por separado</strong>, sabiendo el precio, la periodicidad y
                            cómo cancelarlo.</li>
                        <li>Te avisamos por correo y dentro de la Plataforma <strong>al menos 5 días antes de cada
                            renovación</strong>, con la fecha y el monto del siguiente cargo.</li>
                        <li>Puedes <strong>cancelarlo de inmediato desde tu cuenta</strong>, por el mismo medio en que lo
                            contrataste, sin llamadas, sin penalización y sin pasos adicionales. La cancelación surte efecto
                            en ese momento y ya no habrá cargos posteriores.</li>
                    </ol>
                </div>

                <div id="cuentas">
                    <h2>9. Cuentas y uso aceptable</h2>
                    <ul>
                        <li><strong>Veracidad:</strong> usa tu identidad real y, si eres Médico, datos profesionales
                            verídicos (cédula, especialidad). Suplantar a otra persona está prohibido.</li>
                        <li><strong>Credenciales:</strong> no compartas tu contraseña. Cada persona del equipo debe tener su
                            propia cuenta; los permisos los define el Médico titular.</li>
                        <li><strong>Prohibido:</strong> usar la Plataforma para fines ilícitos, intentar acceder a expedientes
                            que no te corresponden, vulnerar su seguridad o extraer datos de forma masiva.</li>
                        <li>Podemos suspender una cuenta que incumpla estas reglas o ponga en riesgo a otros usuarios,
                            avisándote el motivo, salvo que la ley o una urgencia de seguridad lo impidan.</li>
                    </ul>
                </div>

                <div id="portabilidad">
                    <h2>10. Descarga de tus datos y fin del servicio</h2>
                    <ul>
                        <li>Puedes descargar tus expedientes completos cuando quieras, sin costo, desde tu cuenta.</li>
                        <li>Puedes cerrar tu cuenta en cualquier momento. Antes de cerrarla te recomendamos descargar tus
                            datos: la NOM-004 te obliga a conservar los expedientes al menos 5 años desde el último acto
                            médico.</li>
                        <li>Al terminar, y según tus instrucciones, te devolvemos la información y la eliminamos de nuestros
                            sistemas, o la conservamos bloqueada solo durante el plazo que la ley exija. Los respaldos se
                            eliminan al cumplir su ciclo de rotación.</li>
                    </ul>
                </div>

                <div id="disponibilidad">
                    <h2>11. Disponibilidad y cambios</h2>
                    <p>
                        Trabajamos para que la Plataforma esté disponible siempre, pero puede haber interrupciones por
                        mantenimiento o fallas.
                    </p>
                    <p>
                        Si cambiamos estas Condiciones de forma relevante, te avisaremos dentro de la Plataforma antes de que
                        entren en vigor y te pediremos aceptarlas de nuevo. Nunca aplicaremos un cambio de precio a una compra
                        que ya hiciste.
                    </p>
                </div>

                <div id="limitacion">
                    <h2>12. Limitación de responsabilidad</h2>
                    <p>
                        En la medida que la ley lo permita, Exclie no responde por daños indirectos ni por decisiones clínicas
                        tomadas con base en la información de la Plataforma, que son del Médico. Nada en estas Condiciones
                        limita los derechos que la Ley Federal de Protección al Consumidor o la ley de protección de datos te
                        reconocen, ni la responsabilidad de Exclie por dolo, negligencia grave o incumplimiento de sus deberes
                        de seguridad y confidencialidad.
                    </p>
                </div>

                <div id="legislacion">
                    <h2>13. Ley y jurisdicción</h2>
                    <p>
                        Estas Condiciones se rigen por las leyes de los Estados Unidos Mexicanos. Para cualquier controversia
                        las partes se someten a los tribunales competentes de Chihuahua, Chihuahua, sin perjuicio de que,
                        si actúas como consumidor, puedas acudir a la Procuraduría Federal del Consumidor (Profeco) y, en
                        materia de datos personales, a la Secretaría Anticorrupción y Buen Gobierno.
                    </p>
                </div>

                <div id="contacto">
                    <h2>14. Contacto</h2>
                    <ul>
                        <li><strong>[Razón social del responsable]</strong></li>
                        <li><strong>Domicilio:</strong> [domicilio completo].</li>
                        <li><strong>Correo:</strong> [correo legal] (condiciones y pagos) ·
                            [correo de privacidad] (datos personales y derechos ARCO).</li>
                    </ul>
                </div>
@endsection
