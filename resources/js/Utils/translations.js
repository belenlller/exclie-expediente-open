/**
 * Spanish translations for Exclie 2
 * Centralized translation strings for the entire application
 */

export const translations = {
    // Common actions
    save: 'Guardar',
    cancel: 'Cancelar',
    delete: 'Eliminar',
    edit: 'Editar',
    create: 'Crear',
    update: 'Actualizar',
    search: 'Buscar',
    filter: 'Filtrar',
    export: 'Exportar',
    import: 'Importar',
    upload: 'Subir',
    download: 'Descargar',
    preview: 'Vista Previa',
    close: 'Cerrar',
    back: 'Volver',
    next: 'Siguiente',
    previous: 'Anterior',
    confirm: 'Confirmar',
    yes: 'Sí',
    no: 'No',

    // Status
    active: 'Activo',
    inactive: 'Inactivo',
    loading: 'Cargando...',
    saving: 'Guardando...',

    // Empty states
    noRecordsFound: 'No se encontraron registros',
    noDataAvailable: 'No hay datos disponibles',
    noFilesYet: 'Aún no hay archivos',
    noConsultations: 'Sin consultas',
    noDiagnoses: 'Sin diagnósticos',

    // Confirmations
    areYouSure: '¿Estás seguro?',
    confirmDelete: 'Confirmar eliminación',
    confirmAction: 'Confirmar acción',
    cannotBeUndone: 'Esta acción no se puede deshacer.',

    // Table headers
    name: 'Nombre',
    type: 'Tipo',
    size: 'Tamaño',
    date: 'Fecha',
    actions: 'Acciones',
    status: 'Estado',
    description: 'Descripción',

    // Patient info
    birthDate: 'Fecha de Nacimiento',
    gender: 'Género',
    age: 'Edad',
    sex: 'Sexo',
    male: 'Masculino',
    female: 'Femenino',

    // Medical
    consultations: 'Consultas',
    results: 'Resultados',
    antecedents: 'Antecedentes',
    diagnoses: 'Diagnósticos',
    prescriptions: 'Recetas',
    allergies: 'Alergias',

    // Files
    files: 'Archivos',
    searchFiles: 'Buscar archivos...',
    uploadFile: 'Subir archivo',
    dragAndDrop: 'Arrastra y suelta, haz clic en Subir, o pega desde el portapapeles.',
    uploadPdfOrImage: 'Sube un PDF o imagen para previsualizarlo aquí.',

    // Forms
    required: 'Obligatorio',
    optional: 'Opcional',
    selectOption: 'Selecciona una opción',
    enterValue: 'Ingresa un valor',

    // Navigation
    dashboard: 'Tablero',
    patients: 'Pacientes',
    doctors: 'Médicos',
    agenda: 'Agenda',
    profile: 'Perfil',
    settings: 'Configuración',

    // Messages
    savedSuccessfully: 'Guardado exitosamente',
    deletedSuccessfully: 'Eliminado exitosamente',
    updatedSuccessfully: 'Actualizado exitosamente',
    errorOccurred: 'Ocurrió un error',

    // Placeholders
    searchPlaceholder: 'Buscar...',
    selectPlaceholder: 'Seleccionar...',

    // Date formats
    dateFormat: 'DD/MM/YYYY',
    dateTimeFormat: 'DD/MM/YYYY HH:mm',

    // Buttons
    newPatient: 'Nuevo Paciente',
    newDoctor: 'Nuevo Médico',
    newConsultation: 'Nueva Consulta',
    newAntecedent: 'Nuevo Antecedente',
    viewAll: 'Ver Todos',
    editPatient: 'Editar Paciente',
    deletePatient: 'Eliminar Paciente',
};

/**
 * Format date to Spanish locale (DD/MM/YYYY)
 */
export function formatDate(date, includeTime = false) {
    if (!date) return 'N/A';
    const d = new Date(date);
    const options = {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    };
    if (includeTime) {
        options.hour = '2-digit';
        options.minute = '2-digit';
    }
    return d.toLocaleString('es-MX', options);
}

/**
 * Format currency to Mexican Peso
 */
export function formatCurrency(amount) {
    if (amount === null || amount === undefined) return '$0.00';
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN',
    }).format(amount);
}

/**
 * Get translation by key
 */
export function t(key) {
    return translations[key] || key;
}

export default translations;
