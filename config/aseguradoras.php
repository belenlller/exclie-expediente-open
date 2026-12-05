<?php

return [
    /*
    | Carpeta con los formatos de aseguradora de la instalación: `<CLAVE>.pdf` en blanco, `<CLAVE>_fields.json` y, para
    | los PDF con formulario, `<CLAVE>_layout.json`. El repositorio no trae ninguno (son documentos de terceros); cada
    | instalación pone los suyos. Una ruta relativa se toma desde la raíz del proyecto.
    */
    'ruta' => (function () {
        $ruta = (string) env('INSURANCE_FORMS_PATH', '');

        return $ruta === '' ? storage_path('app/informes') : (str_starts_with($ruta, '/') ? $ruta : base_path($ruta));
    })(),

    /*
    | Formatos de aseguradora que todavía no se ofrecen al médico (2026-11-02). Sus PDF son planos y el llenado sale
    | encimado, sin casillas y con secciones vacías. Se muestran
    | desactivados («próximamente») y el servidor rechaza generarlos. Para reactivar uno, quitarlo de la lista
    | (ASEGURADORAS_PENDIENTES en .env) y `config:cache`.
    */
    'pendientes' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'ASEGURADORAS_PENDIENTES',
        'Allianz,Atlas,Banorte,HDI,Inbursa,SURA'
    ))))),
];
