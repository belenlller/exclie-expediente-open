# Exclie

Exclie es un expediente clínico electrónico para consultorios, clínicas y hospitales de México y Latinoamérica:
pacientes, consultas, recetas, órdenes, agenda, portal del paciente, imágenes DICOM, bioseñales, nutrición y
funciones de inteligencia artificial de apoyo. Está hecho con Laravel, Vue 3, Inertia y Vuetify; la interfaz está en
español de México, con la mayor parte de sus pantallas también en japonés y traducciones parciales al inglés y francés.

> **Aviso clínico.** Exclie es una herramienta de apoyo para el registro clínico. No sustituye el juicio del personal
> de salud. Los textos legales que trae (aviso de privacidad, condiciones del servicio) son de ejemplo: cada
> instalación los sustituye por los suyos, revisados por su asesor legal. Quien instale el sistema responde de su
> validación, de su configuración y del cumplimiento de la normativa que le aplique (expediente clínico, protección
> de datos personales, receta electrónica, regulación sanitaria y fiscal). Este repositorio no afirma ninguna
> certificación.

## Glosario

Un solo nombre para cada cosa, en todas las pantallas y en la documentación.

- **Establecimiento:** el lugar donde se atiende a los pacientes; puede ser un consultorio, una clínica o un hospital.
  En el código es el modelo `Organization` (tabla `organizations`). Un usuario puede pertenecer a más de un
  establecimiento y trabaja en uno a la vez (`users.current_organization_id`).
- **Médico:** el profesional de la salud que atiende y firma las consultas; en el sistema, un usuario con rol Médico.
- **Paciente:** la persona que recibe la atención. Si tiene cuenta, consulta lo suyo en el portal del paciente.
- **Consulta:** cada atención registrada a un paciente (motivo, exploración, diagnóstico y plan), con su fecha, su
  autor y el historial de cambios.
- **Expediente:** todo lo clínico de un paciente reunido en un solo lugar: consultas, recetas, resultados, archivos y
  antecedentes.

## Qué trae

- **Expediente y consultas:** nota SOAP con signos vitales, diagnósticos CIE-10 y CIE-11, antecedentes, alergias,
  vacunas, recetas, órdenes de estudios, notas quirúrgicas y notas por especialidad (ginecología, obstetricia,
  nutrición y bariatría, psicología, cuestionarios clínicos). Cada edición guarda la versión anterior y su motivo.
- **Recetas y documentos firmados:** impresión sobre la hoja del médico, receta de controlados, firma con e.firma del
  SAT, constancia NOM-151 y verificación pública por QR.
- **Agenda:** citas, recordatorios, sincronización opcional con Google Calendar y teleconsulta con Google Meet.
- **Portal del paciente:** sus consultas, recetas, resultados y documentos; consentimientos, derechos ARCO, copia
  completa del expediente y avisos de vulneración.
- **Imagenología y bioseñales:** estudios DICOM (DICOMweb para un visor OHIF que se instala aparte), informes de
  radiología y lectura de EEG por el microservicio `microservices/biosignal-engine`.
- **Nutrición:** alimentos, recetas, plantillas de dieta, antropometría y cálculo de requerimientos.
- **Seguridad y trazabilidad:** permisos por rol y por equipo del médico, visibilidad de pacientes por establecimiento,
  bitácora de solo agregar con cadena de huellas, registro de lecturas del expediente, cabeceras de seguridad y
  política de contenido (CSP), y exportación de Consulta Externa (GIIS-B015).
- **Asistentes de IA de apoyo** (ver abajo), servidores MCP para clientes de IA autorizados y un monedero de créditos.

## Edición de Japón (en desarrollo)

- **Interfaz en japonés:** cada usuario elige su idioma en «Idioma y región». La llave de cada traducción es la frase en
  español; lo que falta se ve en español. Los diccionarios están en `resources/js/i18n/interfaz/diccionarios/` y la guía
  para completarlos en `tools/i18n/MECANISMO.md`. Los mensajes de validación, de acceso y de contraseñas salen también en
  japonés e inglés (`lang/`). Los textos en japonés son traducción con IA, en mejora continua.
- **Soluciones de ejemplo:** siete páginas públicas en japonés, inglés y español, con datos ficticios y sin guardar nada:
  identidad del paciente entre hospitales; captura única y fin de mes; mudanza de un servidor de imágenes; avisos
  filtrados por reglas; IA con menos espera; dos pantallas de captura para comparar errores (medidas por un programa,
  todavía no con personas); y cinco empresas ficticias que se pasan datos sin un servidor en medio (un formato propio del
  ejemplo, probado en una sola computadora). Varias enseñan corridas grabadas; en ellas, lo que elige el visitante se
  recalcula o se busca en la grabación. Se encienden con `DEMO_SITIO_JAPON=true` y se abren en `/demo-soluciones`;
  apagadas, responden 404. Las piezas independientes están en
  [exclie-japan-open](https://github.com/belenlller/exclie-japan-open).
- **Lo que este repositorio todavía no trae:** seguro médico japonés, receta electrónica japonesa, documentos impresos en
  japonés y pacientes de ejemplo de Japón. Los mensajes que el servidor escribe en español (avisos de «guardado» y
  algunos rechazos) siguen en español, y las fechas de las pantallas conservan el formato de México.

Esta edición no ha obtenido aprobación ni certificación en Japón y no está destinada a la atención de pacientes allá.

## Requisitos

- macOS o Linux. Las pruebas de este repositorio se corren en macOS con herramientas nativas (Homebrew).
- PHP 8.4 o posterior (se desarrolla con 8.5) con las extensiones `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`,
  `mbstring`, `openssl`, `pdo_mysql`, `sodium`, `tokenizer`, `xml` y `zip`.
- Composer 2, Node.js 20.19 o 22.12 en adelante y npm.
- **MariaDB 10.11+ o MySQL 8.** Las migraciones no corren en SQLite.
- Opcionales: Redis (caché y colas), Meilisearch (búsqueda), Chrome o Chromium (PDF con Browsershot), Python 3.11
  para los dos microservicios, y las cuentas de los servicios externos que se quieran usar
  (`THIRD-PARTY-NOTICES.md`, sección 7).

## Instalación desde cero con datos de demostración

Todo lo que siembra la demostración es ficticio: el establecimiento, los médicos y los 30 pacientes salen de listas de
nombres comunes combinados al azar.

```bash
git clone <url-del-repositorio> exclie
cd exclie
composer install
cp .env.example .env
php artisan key:generate
# En .env: DB_CONNECTION=mysql y los datos de una base vacía (DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD)
php artisan migrate --seed
PUPPETEER_SKIP_DOWNLOAD=1 npm ci   # sin la variable, npm baja un navegador para generar PDF
npm run build                      # o `npm run dev` mientras se programa
php artisan serve                  # http://127.0.0.1:8000
```

La cuenta de demostración es `admin@local.test` con la contraseña `password`. Antes de cargar datos reales, cámbiala
o bórrala.

La **demostración pública** (botón del login que crea una cuenta efímera sin contraseña) viene apagada
(`DEMO_ENABLED=false`). No la encienda en un servidor con datos reales.

## Pruebas

```bash
npm run build                                          # primero: algunas pruebas leen el manifiesto de Vite
eval "$(scripts/bd-pruebas-efimera.sh start)"          # MariaDB efímera propia en 127.0.0.1:3320
mariadb -uroot -S /tmp/exclie-bd-pruebas/sock -e 'CREATE DATABASE test_exclie'
DB_DATABASE=test_exclie SCOUT_DRIVER=null \
  php -d opcache.enable_cli=0 -d memory_limit=1G vendor/bin/phpunit --no-progress
node --test tests/js/
scripts/bd-pruebas-efimera.sh stop                     # detiene y borra la base efímera
```

`scripts/bd-pruebas-efimera.sh` usa los binarios de MariaDB de Homebrew (`MARIADB_BIN` para otra ruta) y solo crea
bases `test_*`, para que la suite nunca toque una base de desarrollo o de producción. Ninguna prueba sale a internet:
`phpunit.xml` manda todo el tráfico a un proxy cerrado y las llamadas HTTP de Laravel deben estar simuladas.

## Configuración

- **Establecimiento y médicos:** se capturan en la aplicación (datos del establecimiento, perfil del médico, membrete
  y plantillas de receta).
- **Textos legales:** `resources/views/legal/` trae un aviso de privacidad y unas condiciones de ejemplo con los datos
  del responsable entre corchetes; cada instalación pone los suyos. Al cambiar el fondo de un texto se sube su versión
  en `config/privacy.php` y los pacientes lo vuelven a aceptar.
- **Correo de datos personales:** `PRIVACY_CONTACT_EMAIL`.
- **Microservicio de voz:** `EXCLIE_VOICE_URL` y `EXCLIE_INTERNAL_JWT_SECRET` (ver `voice-microservice/README.md`).
- **e.firma:** en desarrollo la llave del médico se custodia localmente; en producción, con una llave de KMS
  (`SIGNING_KMS_KEY`).
- **Informes para aseguradoras:** el repositorio no trae ningún formato (son documentos de terceros). Cada instalación
  pone en `storage/app/informes/` (o en la carpeta de `INSURANCE_FORMS_PATH`) el PDF en blanco de cada aseguradora como
  `<CLAVE>.pdf`, su mapa de campos `<CLAVE>_fields.json` y, si el PDF trae formulario, `<CLAVE>_layout.json`. Las
  claves están en `App\Domain\Clinical\Services\InformesAseguradoraService::AVAILABLE`. Hay ejemplos ficticios en
  `tests/fixtures/informes/`.
- **Cuestionarios clínicos:** el motor trae un instrumento ficticio de demostración. Un instrumento real se carga con
  un JSON del mismo formato (`database/seeders/data/cuestionario_demo_adaptativo.json`) y con la licencia de su
  titular.
- **Tareas programadas:** `php artisan schedule:run` cada minuto (cron o equivalente). Sella la bitácora, manda
  recordatorios de citas, verifica certificados de e.firma, sella constancias NOM-151 y purga exportaciones vencidas
  (`routes/console.php`).

## Catálogos de diagnósticos

- **CIE-11:** no viene en el repositorio. Es de la Organización Mundial de la Salud, con licencia CC BY-ND 3.0 IGO
  (<https://icd.who.int>).
- **CIE-10:** no viene en el repositorio. Cada instalación obtiene su copia de la fuente oficial de su autoridad
  sanitaria o de la OMS/OPS, según su licencia.
- Para cargarlos, deje los archivos como `database/data/cie10.xlsx` y `database/data/cie11.xlsx` (primera fila de
  encabezados; el formato de columnas que espera cada uno está en `database/seeders/MedicalCatalogsSeeder.php`) y corra
  `php artisan db:seed --class=MedicalCatalogsSeeder`. Sin archivos, el seeder avisa y no toca la tabla. Git ignora
  esa carpeta.
- Sin catálogos, el sistema funciona con los diagnósticos que cada médico captura.

## Funciones de inteligencia artificial de apoyo

Son **apoyo, no diagnóstico**: proponen borradores que una persona revisa, corrige y firma. No son un dispositivo
médico ni están certificadas como tal; cada instalación decide si las usa y responde de su uso. Ninguna se activa sin
la llave del proveedor en el `.env` (cada instalación usa la suya) y cobran de un monedero de créditos que el
administrador recarga. Envían al proveedor los datos que cada función necesita, incluidos datos de salud: antes de
encenderlas, revise el aviso de privacidad, los términos del proveedor y el consentimiento de sus pacientes (el
paciente puede oponerse desde su portal).

| Función | Qué hace |
|---|---|
| Residente | Resume el expediente y propone recetas, órdenes o notas que el médico confirma |
| Dictado | Transcribe lo que dicta el médico y lo reparte en los campos de la nota (microservicio de voz) |
| Captura por identificación | Lee una identificación y propone los datos del paciente |
| Informe de aseguradora | Propone el llenado del formato a partir del expediente |
| Radiología y dermatomas | Borradores de informe de imagen y figuras para explicar al paciente |
| Acompañante | Chat de apoyo emocional del paciente con una compuerta de crisis que avisa al médico; no es terapia |
| Nutrición | Recetas, ingredientes y fotos de platillos generadas |

El código está en `app/Ai/` y `app/Domain/AiProxy/`. Los proveedores son Gemini y Claude, directo o por Vertex AI
(`config/ai.php`, `config/ai_phi.php`, `config/services.php`).

## Seguridad

- Un servidor debe correr con `APP_ENV=production`, `APP_DEBUG=false`, `DEMO_ENABLED=false` y
  `MCP_DEV_ENABLED=false`, y con cookies seguras (`SESSION_SECURE_COOKIE=true`) detrás de HTTPS.
- Las llaves y contraseñas van solo en `.env`, que no se versiona. Los archivos clínicos se sirven solo con sesión y
  revisión de acceso; no cree el enlace `public/storage` (`php artisan storage:link`).
- Si encuentra una vulnerabilidad, no abra un reporte público: use el reporte privado de vulnerabilidades del
  repositorio o escriba al titular para coordinar la corrección. No use datos reales de pacientes en reportes ni
  pruebas.

## Licencia

Copyright (C) 2026 Gustavo Alberto Morales Fierro

Este programa es software libre: puede redistribuirlo y modificarlo bajo los términos de la Licencia Pública General
Affero de GNU, versión 3, publicada por la Free Software Foundation. El texto completo está en `LICENSE`. Si ofrece
el sistema a usuarios a través de una red, la licencia le obliga a ofrecerles también el código fuente de su versión.

Para usarlo en condiciones distintas a las de la AGPL-3.0 existe una licencia comercial aparte; pídala al titular.

El código y los datos de terceros que vienen en el repositorio conservan su propia licencia: ver
`THIRD-PARTY-NOTICES.md`. La lista de dependencias está en `sbom/exclie-expediente.cdx.json`.

---

## English summary

Exclie is an electronic health record for practices, clinics and hospitals in Mexico and Latin America, built with
Laravel, Vue 3, Inertia and Vuetify. It covers patients, SOAP consultations with specialty notes, prescriptions
(including controlled substances and Mexican e-signature), orders, scheduling, a patient portal with privacy rights
and full-record export, DICOM imaging, biosignals, nutrition and optional AI assistants. The user interface is in
Mexican Spanish, with most screens also available in Japanese.

**Japan edition (in development).** Most of the interface is available in Japanese (AI translation, continuously
improved), along with seven public example pages with fictitious data (`DEMO_SITIO_JAPON=true`, then
`/demo-soluciones/en`). The standalone pieces are in
[exclie-japan-open](https://github.com/belenlller/exclie-japan-open). Japanese insurance, e-prescriptions and printed
forms are not included yet. It has not obtained any approval or certification in Japan and is not intended for patient
care there.

**Clinical notice.** Exclie is a support tool. Its sample privacy notice and terms must be replaced by each
installation's own, reviewed by its lawyers. The optional AI features produce drafts that clinicians review and sign;
they are not a diagnosis and are not a certified medical device. Each installation is responsible for their use.

**Quick start:** `composer install`, `cp .env.example .env`, `php artisan key:generate`, point `.env` to an empty
MariaDB or MySQL database, `php artisan migrate --seed`, `PUPPETEER_SKIP_DOWNLOAD=1 npm ci`, `npm run build`,
`php artisan serve`. All seeded data is fictitious; the demo account is `admin@local.test` / `password`. ICD-10 and
ICD-11 catalogs and insurer forms are not included. Run production servers with `APP_ENV=production`,
`APP_DEBUG=false`, `DEMO_ENABLED=false` and `MCP_DEV_ENABLED=false`.

**License.** Licensed under the GNU Affero General Public License, version 3 only (`LICENSE`). A separate commercial
license is available from the copyright holder. Third-party components keep their own licenses
(`THIRD-PARTY-NOTICES.md`).

Copyright (C) 2026 Gustavo Alberto Morales Fierro
