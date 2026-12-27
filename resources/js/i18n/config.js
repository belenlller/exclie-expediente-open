import { trIdioma } from './interfaz/index.js';

const SUPPORTED_LANGUAGES = ['es', 'en', 'ja', 'fr', 'ko'];
const SUPPORTED_REGIONS = ['MX', 'US', 'CA', 'JP', 'KR'];
const DEFAULT_LANGUAGE = 'es';
const DEFAULT_REGION = 'MX';

let currentLanguage = DEFAULT_LANGUAGE;
let currentRegion = DEFAULT_REGION;

const primeVueLocales = {
    es: {
        startsWith: 'Empieza con',
        contains: 'Contiene',
        notContains: 'No contiene',
        endsWith: 'Termina con',
        equals: 'Igual a',
        notEquals: 'No igual a',
        noFilter: 'Sin filtro',
        lt: 'Menor que',
        lte: 'Menor o igual que',
        gt: 'Mayor que',
        gte: 'Mayor o igual que',
        dateIs: 'Fecha es',
        dateIsNot: 'Fecha no es',
        dateBefore: 'Fecha antes de',
        dateAfter: 'Fecha después de',
        clear: 'Limpiar',
        apply: 'Aplicar',
        matchAll: 'Coincidir todo',
        matchAny: 'Coincidir cualquiera',
        addRule: 'Agregar regla',
        removeRule: 'Quitar regla',
        accept: 'Sí',
        reject: 'No',
        choose: 'Elegir',
        upload: 'Subir',
        cancel: 'Cancelar',
        dayNames: ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'],
        dayNamesShort: ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'],
        dayNamesMin: ['D', 'L', 'M', 'X', 'J', 'V', 'S'],
        monthNames: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'],
        monthNamesShort: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
        today: 'Hoy',
        weekHeader: 'Sm',
        firstDayOfWeek: 1,
        dateFormat: 'dd/mm/yy',
    },
    en: {
        startsWith: 'Starts with',
        contains: 'Contains',
        notContains: 'Does not contain',
        endsWith: 'Ends with',
        equals: 'Equals',
        notEquals: 'Not equals',
        noFilter: 'No filter',
        lt: 'Less than',
        lte: 'Less than or equal',
        gt: 'Greater than',
        gte: 'Greater than or equal',
        dateIs: 'Date is',
        dateIsNot: 'Date is not',
        dateBefore: 'Date before',
        dateAfter: 'Date after',
        clear: 'Clear',
        apply: 'Apply',
        matchAll: 'Match all',
        matchAny: 'Match any',
        addRule: 'Add rule',
        removeRule: 'Remove rule',
        accept: 'Yes',
        reject: 'No',
        choose: 'Choose',
        upload: 'Upload',
        cancel: 'Cancel',
        dayNames: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
        dayNamesShort: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
        dayNamesMin: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
        monthNames: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        monthNamesShort: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        today: 'Today',
        weekHeader: 'Wk',
        firstDayOfWeek: 0,
        dateFormat: 'mm/dd/yy',
    },
    ja: {
        startsWith: '次で始まる',
        contains: '含む',
        notContains: '含まない',
        endsWith: '次で終わる',
        equals: '等しい',
        notEquals: '等しくない',
        noFilter: 'フィルターなし',
        lt: 'より小さい',
        lte: '以下',
        gt: 'より大きい',
        gte: '以上',
        dateIs: '日付が次と同じ',
        dateIsNot: '日付が次と異なる',
        dateBefore: '日付が次より前',
        dateAfter: '日付が次より後',
        clear: 'クリア',
        apply: '適用',
        matchAll: 'すべて一致',
        matchAny: 'いずれか一致',
        addRule: 'ルール追加',
        removeRule: 'ルール削除',
        accept: 'はい',
        reject: 'いいえ',
        choose: '選択',
        upload: 'アップロード',
        cancel: 'キャンセル',
        dayNames: ['日曜日', '月曜日', '火曜日', '水曜日', '木曜日', '金曜日', '土曜日'],
        dayNamesShort: ['日', '月', '火', '水', '木', '金', '土'],
        dayNamesMin: ['日', '月', '火', '水', '木', '金', '土'],
        monthNames: ['1月', '2月', '3月', '4月', '5月', '6月', '7月', '8月', '9月', '10月', '11月', '12月'],
        monthNamesShort: ['1月', '2月', '3月', '4月', '5月', '6月', '7月', '8月', '9月', '10月', '11月', '12月'],
        today: '今日',
        weekHeader: '週',
        firstDayOfWeek: 0,
        dateFormat: 'yy/mm/dd',
    },
    fr: {
        startsWith: 'Commence par',
        contains: 'Contient',
        notContains: 'Ne contient pas',
        endsWith: 'Se termine par',
        equals: 'Égal à',
        notEquals: 'Différent de',
        noFilter: 'Sans filtre',
        lt: 'Inférieur à',
        lte: 'Inférieur ou égal',
        gt: 'Supérieur à',
        gte: 'Supérieur ou égal',
        dateIs: 'La date est',
        dateIsNot: "La date n'est pas",
        dateBefore: 'Date avant',
        dateAfter: 'Date après',
        clear: 'Effacer',
        apply: 'Appliquer',
        matchAll: 'Correspondre à tout',
        matchAny: "Correspondre à l'un",
        addRule: 'Ajouter une règle',
        removeRule: 'Retirer la règle',
        accept: 'Oui',
        reject: 'Non',
        choose: 'Choisir',
        upload: 'Téléverser',
        cancel: 'Annuler',
        dayNames: ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'],
        dayNamesShort: ['Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam'],
        dayNamesMin: ['D', 'L', 'M', 'M', 'J', 'V', 'S'],
        monthNames: ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'],
        monthNamesShort: ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun', 'Jul', 'Aoû', 'Sep', 'Oct', 'Nov', 'Déc'],
        today: "Aujourd'hui",
        weekHeader: 'Sm',
        firstDayOfWeek: 1,
        dateFormat: 'dd/mm/yy',
    },
};

const keyTranslations = {
    es: {},
    en: {
        save: 'Save',
        cancel: 'Cancel',
        dashboard: 'Dashboard',
        settings: 'Settings',
        patients: 'Patients',
        agenda: 'Agenda',
        reports: 'Reports',
        users: 'Users',
        messages: 'Messages',
    },
    ja: {
        save: '保存',
        cancel: 'キャンセル',
        dashboard: 'ダッシュボード',
        settings: '設定',
        patients: '患者',
        agenda: '予定',
        reports: 'レポート',
        users: 'ユーザー',
        messages: 'メッセージ',
    },
    fr: {
        save: 'Enregistrer',
        cancel: 'Annuler',
        dashboard: 'Tableau de bord',
        settings: 'Configuration',
        patients: 'Patients',
        agenda: 'Agenda',
        reports: 'Rapports',
        users: 'Utilisateurs',
        messages: 'Messages',
    },
};

// Las frases que antes vivían aquí (phraseTranslations) están desde el 10-dic-2026 en los diccionarios por área de
// i18n/interfaz/diccionarios: tr() los consulta con el mismo resultado y en español no descarga nada.

export function resolveLanguage(language) {
    const normalized = String(language || DEFAULT_LANGUAGE).toLowerCase();
    return SUPPORTED_LANGUAGES.includes(normalized) ? normalized : DEFAULT_LANGUAGE;
}

export function resolveRegion(region) {
    const normalized = String(region || DEFAULT_REGION).toUpperCase();
    return SUPPORTED_REGIONS.includes(normalized) ? normalized : DEFAULT_REGION;
}

export function setCurrentLanguage(language) {
    currentLanguage = resolveLanguage(language);
    return currentLanguage;
}

export function getCurrentLanguage() {
    return resolveLanguage(currentLanguage);
}

export function setCurrentRegion(region) {
    currentRegion = resolveRegion(region);
    return currentRegion;
}

export function getCurrentRegion() {
    return resolveRegion(currentRegion);
}

export function getPrimeVueLocale(language) {
    return primeVueLocales[resolveLanguage(language)] || primeVueLocales.es;
}

export function t(key, language = currentLanguage, fallback = '') {
    const lang = resolveLanguage(language);
    const value = keyTranslations[lang]?.[key];

    if (typeof value === 'string' && value.length > 0) {
        return value;
    }

    if (fallback) {
        return fallback;
    }

    return key;
}

export function tr(text, language = currentLanguage) {
    if (typeof text !== 'string' || text.length === 0) {
        return text;
    }

    const lang = resolveLanguage(language);
    if (lang === 'es') {
        return text;
    }

    return trIdioma(text, lang);
}
