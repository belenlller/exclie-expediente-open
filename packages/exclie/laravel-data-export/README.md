# laravel-data-export

Exportación de datos **por titular** para aplicaciones Laravel.

El dueño de los datos —el médico, la clínica, el laboratorio— pide su copia completa y la
recibe como un paquete de archivos abiertos, con manifiesto verificable y bitácora de la
entrega. Sin depender de que el sistema que la generó siga existiendo.

> **Propósito.** Este paquete existe para que el titular de un expediente pueda ejercer su
> derecho a conservar y portar sus datos, y para que el prestador de servicios cumpla las
> obligaciones de conservación (NOM-004-SSA3-2012, mínimo 5 años) e interoperabilidad
> (LGS art. 71 Ter, NOM-024). No es una herramienta de extracción masiva: cada exportación
> la solicita un usuario autenticado, entrega **únicamente** lo que ese usuario ya puede ver
> en la aplicación, y queda registrada. Ver "Fronteras de seguridad" abajo.

Estado: **esqueleto**. Los contratos y el flujo están definidos; la implementación está
marcada con `TODO` y es lo que sigue.

---

## Por qué un paquete y no código en cada proyecto

Varias aplicaciones Laravel (expediente, laboratorio, dental, hospitalario) necesitan lo mismo: armar un paquete grande sin agotar memoria,
manifiesto con checksums, entrega con caducidad, bitácora.

Lo que cambia entre ellas es **qué modelos se exportan y cómo se filtra por titular**. Eso
—y solo eso— es lo que cada aplicación implementa, vía `ExportProfile`.

## Instalación

```php
// composer.json de la aplicación
"repositories": [
    { "type": "path", "path": "packages/exclie/laravel-data-export" }
]
```

```bash
composer require exclie/laravel-data-export
php artisan vendor:publish --tag=data-export-config
php artisan migrate
```

## Uso: la aplicación declara su perfil

```php
class ExclieExportProfile implements ExportProfile
{
    public function label(): string
    {
        return 'Expediente clínico';
    }

    /** Cada bloque se procesa en su propio job: nada corre más de unos segundos. */
    public function sections(Authenticatable $owner): array
    {
        return [
            new Section('pacientes',   fn () => Patient::visibleTo($owner)),
            new Section('consultas',   fn () => Consultation::visibleTo($owner)),
            new Section('recetas',     fn () => Prescription::visibleTo($owner)),
            // ...
        ];
    }
}
```

El paquete se encarga del resto.

---

## Fronteras de seguridad

Cuatro invariantes. Si una implementación las rompe, deja de ser una exportación por titular:

1. **Solo el titular autenticado inicia una exportación**, y solo sobre sí mismo. No hay
   forma de exportar los datos de otro.
2. **El alcance lo define la aplicación con sus propios scopes de visibilidad** (en Exclie,
   `Patient::visibleTo($user)`). El paquete nunca consulta modelos por su cuenta ni escala
   privilegios: recibe queries ya acotadas.
3. **Nada de secretos en el paquete.** Ver `config/data-export.php` → `redact`. Quedan fuera
   llaves de API, credenciales de almacenamiento, `APP_KEY`, tokens de sesión y de acceso por
   enlace, y hashes de contraseñas. *El respaldo lleva el expediente, no la instalación.*
4. **Toda exportación queda en bitácora** (`data_exports`): quién, cuándo, qué alcance,
   cuántos registros, cuándo se descargó. La bitácora se escribe antes de generar nada.

## Cómo se entrega

- El archivo se escribe **en streaming** a almacenamiento remoto (GCS), sin materializarse en
  el disco del servidor.
- Se entrega con **URL firmada de un solo uso y caducidad corta**.
- **El objeto se borra al descargarse** (o al vencer). Sin cifrado en el ZIP, la URL es la
  única llave: por eso es efímera.
- Después de la descarga, la custodia es del titular. `LEEME.html` lo dice en la primera
  línea y recomienda disco cifrado (BitLocker / FileVault).

## Por qué el ZIP no va cifrado

Decisión del proyecto (2026-08-19). El paquete debe abrirse con doble clic en Windows 10+ y
macOS Catalina→Tahoe. El ZIP con AES-256 no lo abren el Explorador ni Finder de forma nativa
—exige 7-Zip o Keka— y esa fricción convierte el respaldo en algo que nadie usa. La
protección se concentra donde sí corresponde al proveedor: enlace efímero de un solo uso,
borrado tras la descarga, consentimiento explícito y bitácora.

## Contenido del paquete

```
respaldo-{titular}-{fecha}.zip
├── LEEME.html            qué contiene, cómo abrirlo, cómo guardarlo
├── MANIFIESTO.json       conteos por sección + checksums + versión del formato
├── indice.html           navegable sin conexión, sin dependencias externas
├── datos/                JSON estructurado, una carpeta por sección
└── archivos/             adjuntos e imágenes, con la ruta original preservada
```

`datos/` **no es un volcado de Eloquent**: es un modelo intermedio versionado
(`FORMAT_VERSION`). Esa indirección es la que permitirá emitir HL7 CDA y TXT/CIF para SINBA
sin rehacer el barrido. Ver `docs/formato.md` (pendiente).

## Diseño del job: troceado, no monolítico

El worker de producción corre con `--timeout=300`. Un respaldo completo no cabe ahí, y un
solo worker atiende toda la cola.

Por eso el flujo se trocea: `StartExport` calcula las secciones y encola una
`ExportSectionJob` por bloque; cada una escribe su parte y encola la siguiente; `FinalizeExport`
cierra el ZIP, calcula checksums y notifica. Ningún job pasa de unos segundos.

Consecuencias buenas: sobrevive al reinicio horario del worker, permite mostrar progreso real
y se reanuda sin rehacer todo.

Se recomienda además una **cola dedicada** (`backups`) con su propio worker, para que un
respaldo grande no detenga correos ni indexación.

## Pendiente

- [ ] Implementar `ZipStreamWriter` sobre `maennchen/zipstream-php`
- [ ] Emisor de `indice.html` y `LEEME.html`
- [ ] Checksums incrementales por sección
- [ ] Reanudación tras fallo de un chunk
- [ ] Exportación incremental (solo lo nuevo desde el último respaldo)
- [ ] Emisores CDA / TXT-CIF sobre el modelo intermedio
- [ ] Tests con Testbench
- [ ] Decidir el vendor definitivo si el paquete se publica
