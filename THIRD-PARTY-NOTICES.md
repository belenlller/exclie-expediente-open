# Avisos de terceros

Exclie se distribuye bajo la licencia AGPL-3.0 (archivo `LICENSE`). Este repositorio trae algunos datos, certificados
públicos, figuras y fragmentos que no son del proyecto o que se generaron con servicios de terceros; cada uno conserva
su propia licencia o condiciones, que se resumen aquí. Lo que se baja con `composer install` y `npm ci` no está
versionado: su lista completa, con la licencia que declara cada paquete, está en `sbom/exclie-expediente.cdx.json`
(CycloneDX).

## 1. Datos y documentos oficiales

### Certificados del SAT (e.firma)

- `resources/certs/sat/ac/` y `resources/certs/sat/ocsp/`: certificados públicos de las autoridades certificadoras del
  Servicio de Administración Tributaria (AC5 a AC7) y de sus respondedores OCSP, que el SAT publica para validar la
  e.firma. Se usan solo para verificar cadenas y revocación.
- `tests/fixtures/efirma/`: la FIEL y el CSD **de prueba** del SAT (RFC genérico `AAA010101AAA`, razón social
  ficticia) con su contraseña de prueba, tomados de `phpcfdi/credentials` (MIT, carpeta `tests/_files`; ver su
  `README.md`). No son de ninguna persona; cualquier escáner de secretos los marcará.

### Sustancias controladas (Ley General de Salud)

`resources/views/legal/sustancias-controladas-lgs-245.json` transcribe, como datos, la lista del artículo 245 de la Ley
General de Salud según el decreto publicado en el Diario Oficial de la Federación (el archivo cita la fuente). Es
texto legal público; cada instalación debe confirmar que sigue vigente.

### Guía GIIS-B015 (Consulta Externa) y catálogos de la DGIS

`app/Domain/Clinical/Actions/*Sinba*` transcriben, como datos, el orden de las variables y los catálogos enumerados de
la guía GIIS-B015 de la Dirección General de Información en Salud. El repositorio no incluye la guía ni sus anexos;
se obtienen de la DGIS.

### Catálogos del SAT para el CFDI

Los datos fiscales de ejemplo usan el RFC genérico de pruebas que publica el SAT y claves de los catálogos públicos
del CFDI 4.0.

### Clasificación Internacional de Enfermedades (CIE-10 y CIE-11)

Los catálogos **no vienen** en el repositorio (ver README, «Catálogos de diagnósticos»). La CIE-11 es de la
Organización Mundial de la Salud y se distribuye con licencia CC BY-ND 3.0 IGO (<https://icd.who.int>); la CIE-10 la
publican la OMS y, en español, la Organización Panamericana de la Salud. Las pruebas y los datos de demostración usan
unos cuantos códigos y títulos sueltos como ejemplo.

### Tablas de alimentos

`database/seeders/NutritionInspBaseSeeder.php` declara que su catálogo base de unos 150 alimentos se deriva de la
Tabla de Composición de Alimentos del Instituto Nacional de Salud Pública y de USDA FoodData Central. Quien lo
redistribuya debe revisar las condiciones vigentes de esas fuentes. El repositorio no trae el Sistema Mexicano de
Alimentos Equivalentes ni otros libros con derechos.

## 2. Escalas y cuestionarios clínicos

- **PHQ-9 y GAD-7** (Spitzer, Kroenke, Williams y colaboradores) y **K6** (Kessler): tamizajes de salud mental que
  sus autores dejaron de uso libre, sin permiso para usarlos en la atención. Sus textos están en
  `database/seeders/MentalHealthScreenersSeeder.php`, con la nota de la fuente.
- El motor de cuestionarios trae **un instrumento ficticio de demostración**
  (`database/seeders/data/cuestionario_demo_adaptativo.json`), escrito para este repositorio. No reproduce ningún
  instrumento publicado. Para usar un instrumento con derechos, cada instalación lo carga con un JSON propio y con la
  licencia de su titular.
- Otras escalas que el sistema calcula a partir de lo que captura el médico (por ejemplo IMC, clasificación de
  obesidad o semanas de gestación) son fórmulas publicadas en la literatura médica. Su uso clínico es responsabilidad
  de cada instalación. Las escalas con derechos de terceros que no son de uso libre no vienen en el repositorio.

## 3. Figuras e imágenes

- `public/anatomy/figures/*.webp`: figuras del cuerpo generadas con un modelo de imágenes de Google (Gemini) a partir
  de la silueta paramétrica propia de `tools/dermatomes/build_dermatome_svg.py` (ver `public/anatomy/MANIFEST.json`).
  `tools/dermatomes/control/*.png` son las siluetas de control que genera ese mismo programa. No son fotografías de
  personas.
- `public/favicon.ico`: ícono del proyecto.

## 4. Código derivado de proyectos con licencia MIT

- **Esqueleto de Laravel** (`laravel/laravel`, MIT): la estructura base de la aplicación (`artisan`, `bootstrap/`,
  `public/index.php`, buena parte de `config/`).
- `resources/views/copia-completa/visor/index.html` es un visor propio, sin bibliotecas incrustadas.

Texto de la licencia MIT: <https://opensource.org/license/mit>.

## 5. Dependencias que se instalan aparte

Se bajan con Composer y npm y no están versionadas. Algunas tienen licencias que piden algo al redistribuir:

- LGPL: `dompdf/dompdf` (LGPL-2.1-only), `dompdf/php-font-lib` y `ezyang/htmlpurifier` (LGPL-2.1-or-later) y
  `dompdf/php-svg-lib` (LGPL-3.0-or-later), con las que se generan y limpian los PDF y el HTML.
- `nette/schema` y `nette/utils`, con licencia a elegir entre BSD-3-Clause, GPL-2.0 y GPL-3.0.
- CC-BY-4.0: `caniuse-lite` (datos de compatibilidad de navegadores que usa la compilación).
- `jszip` (MIT o GPL-3.0-or-later, a elegir), `dompurify` (MPL-2.0 o Apache-2.0, a elegir), `pako` (MIT y Zlib) y
  `argparse` (Python-2.0, herramienta de compilación).
- Fuentes e íconos que empaqueta el frontend, cada uno con la licencia que declara en el archivo de bloqueo.

La licencia de cada paquete es la que declara su archivo de bloqueo (`composer.lock`, `package-lock.json`). Los dos
microservicios en Python (`voice-microservice/` y `microservices/biosignal-engine/`) declaran sus dependencias en su
`requirements.txt`; no están en el SBOM.

## 6. Lo que no viene en el repositorio

- **Formatos de aseguradoras:** cada instalación pone los suyos en `storage/app/informes/` (README, «Informes para
  aseguradoras»).
- **Visor DICOM OHIF:** `public/ohif/` solo trae la configuración propia (`index.html`, `app-config.js`); el visor
  compilado se instala aparte (OHIF es MIT, <https://github.com/OHIF/Viewers>).
- **Plantillas comerciales, logotipos y tipografías de terceros:** no vienen; cada instalación configura su marca.

## 7. Servicios externos opcionales

- **Gemini y Vertex AI** (Google) y **Claude** (Anthropic, directo o por Vertex AI): funciones de IA de apoyo, con la
  llave de cada instalación.
- **Google Cloud** (Storage, Healthcare API, Speech-to-Text, Text-to-Speech, KMS, Calendar y Meet): opcionales, con
  el proyecto y las credenciales de cada instalación.
- **Stripe:** recarga de créditos de IA con tarjeta.
- **Verificamex:** validación de CURP contra RENAPO.
- **Meilisearch:** motor de búsqueda opcional, instalado aparte.

Usarlos queda sujeto a los términos de cada proveedor, y enviarles datos de pacientes, a la normativa de protección
de datos que aplique a cada instalación.
