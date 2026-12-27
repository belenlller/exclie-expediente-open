// Punta a punta en japonés sobre el área de prueba: menú y encabezado (LayoutV2, NavUserMenu), búsqueda y lista de
// pacientes (BusquedaPacientes, Patients/Index, PacienteFila) y alta de paciente (Patients/Create y el diálogo de
// Index). Cada plantilla real se compila con la transformación y los diccionarios de verdad, y se pinta con el arnés
// (tools/i18n/arnes.mjs) con el idioma en japonés: tiene que salir el japonés, no el español que ya tiene traducción, y
// nunca una llave cruda ({0}) ni el nombre de la función. Lo mismo en español, al revés.
// También: el complemento de Vite (reemplazo de _ctx.__exT, registro del área) y TrFrase.
// Correr con: node --test tests/js/i18nJapones.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import path from 'node:path'
import * as Vue from 'vue'
import { renderToString } from 'vue/server-renderer'
import { compilar, pintar, RAIZ } from '../../tools/i18n/arnes.mjs'
import { __exT, __reiniciar, agregarDiccionario, fijarIdioma, tr, trEn } from '../../resources/js/i18n/interfaz/index.js'
import TrFrase from '../../resources/js/i18n/interfaz/TrFrase.js'
import { leerDiccionarios, llavesPorArea, crearLlavesDe } from '../../resources/js/i18n/interfaz/compilar/diccionarios.js'
import { areaDe, archivoDeArea } from '../../resources/js/i18n/interfaz/compilar/reglas.js'
import { textosInterfaz } from '../../resources/js/i18n/interfaz/compilar/vite.js'

const { porIdioma } = await leerDiccionarios()
const llavesDe = crearLlavesDe(llavesPorArea(porIdioma), { areaDeArchivo: (rel) => archivoDeArea(areaDe(rel)) })

async function pintarEn(idioma, archivo) {
    __reiniciar()
    fijarIdioma(idioma)
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    const codigo = compilar(path.join(RAIZ, archivo), { llavesDe })
    return pintar(codigo, { exT: __exT, extra: { tr } })
}

// [archivo, japonés que debe salir, español que ya no debe salir]
const CASOS = [
    ['resources/js/Layouts/LayoutV2.vue',
        ['ピン留めした患者', 'すべて表示', 'ピン留めした患者はいません', '代理ログイン中', '：このユーザーとして操作しています。', '自分のアカウントに戻る', '元の管理者アカウント：'],
        ['Pacientes fijados', 'Volver a mi cuenta', 'Estás impersonando', 'Cuenta admin original']],
    ['resources/js/Components/V2/Layout/NavUserMenu.vue',
        ['プロフィール', '設定', 'ピン留めした患者', 'アニメーション背景', 'ゲームルーム', 'WhatsAppサポート', 'ログアウト', '診察画面のデザイン', 'テンプレートの確認'],
        ['Cerrar sesión', 'Sala de juegos', 'Diseña tu Consulta', 'Revisar Plantillas']],
    ['resources/js/Components/V2/Layout/BusquedaPacientes.vue',
        ['患者を検索', '検索を閉じる', '検索中…', '結果なし', '新しい患者を登録', 'すべての結果を表示'],
        ['Buscar paciente', 'Sin resultados', 'Registrar nuevo paciente']],
    ['resources/js/Pages/V2/Patients/Create.vue',
        ['新規患者の登録', '電子カルテ（NOM-024に沿った形式）・患者情報の登録', '基本情報', '名', '父方の姓', '母方の姓', '生年月日', '性別',
            '男性', '女性', '出生地', '婚姻状況', '血液型', '最終学歴', '（請求書発行用）', '連絡先・緊急連絡先', '緊急連絡先',
            '続柄', '事務情報', '（任意）', '患者の登録', '重複の可能性', '生年月日：', '一致した項目：', 'このまま作成', '一致するカルテ'],
        ['Nuevo Paciente', 'Datos Personales', 'Guardar Paciente', 'Posible duplicado', 'Crear de todos modos', 'Contacto de Emergencia']],
    ['resources/js/Components/V2/Pacientes/PacienteFila.vue',
        ['前回の診察', 'ポータルに招待', '新規診察', 'その他の操作', 'カルテを表示', '情報の編集', 'オンライン診療', '患者の削除', 'スーパー管理者のみ', 'のカルテを開く'],
        ['Nueva consulta', 'Ver expediente', 'Más acciones', 'Eliminar paciente', 'Abrir el expediente de']],
    ['resources/js/Pages/V2/Consultations/Index.vue',
        ['記録されたすべての診察の履歴です。', '一致する診察はありません。', '検索の解除', '診察はありません', '新しい診察を作成してください。', '編集', '削除', '該当する結果はありません', '件を表示'],
        ['Historial completo de consultas registradas.', 'No hay consultas', 'Limpiar búsqueda', 'No se encontraron resultados', 'Mostrando']],
    ['resources/js/Pages/V2/Consultations/PendingApproval.vue',
        ['承認待ちの診察', '看護師が作成し、医師の承認が必要な診察です。', '作成者', '承認', '却下', '前へ', '次へ'],
        ['Consultas pendientes de aprobacion', 'Creado por', 'Aprobar', 'Rechazar', 'Siguiente']],
    ['resources/js/Pages/V2/Consultations/Create.vue',
        ['診察対象：', '新しい診察を記録します。', '音声入力', '診察を保存', '患者を選択すると情報が表示されます', '過去の診断'],
        ['Consulta para', 'Registra una nueva consulta', 'Dictado Inteligente', 'Guardar Consulta', 'Diagnósticos Previos']],
    ['resources/js/Pages/V2/Consultations/Edit.vue',
        ['の診察', 'この診察のその他のオーダー（', '現在の診断', '変更理由', '修正の理由を簡潔に入力してください', '変更を保存', 'メモ：'],
        ['Otras órdenes de esta consulta', 'Diagnosticos Actuales', 'Motivo del cambio', 'Guardar Cambios', 'Consulta del']],
    ['resources/js/Pages/V2/Consultations/CreateDocumento.vue',
        ['アレルギーを確認・記録するには、患者を選択してください。', '項目の追加：', '試行中の新しい画面です。', '以前の画面に戻る', '患者情報を読み込み中…', '過去の診察', '処方履歴'],
        ['Elige al paciente', 'Agregar apartado', 'Pantalla nueva en prueba', 'Volver a la pantalla anterior', 'Histórico de recetas']],
    ['resources/js/Components/V2/ConsultaDocumento/AvisoGuardado.vue',
        ['この診察はすでに保存されています', '。重複を避けるため、この画面からはもう保存できません。', '保存された診察を開く', '再試行', '別のタブでログイン', '件の項目を確認してください'],
        ['Esta consulta ya se guardó', 'Abrir la consulta guardada', 'Reintentar', 'Iniciar sesión en otra pestaña', 'No se guardó: revisa']],
    ['resources/js/Components/V2/ConsultaDocumento/BarraIdentidad.vue',
        ['患者未選択', '診察を保存'],
        ['Sin paciente', 'Guardar consulta']],
    ['resources/js/Components/V2/ConsultaDocumento/IndiceNota.vue',
        ['必須項目', '、入力済み', '、必須項目で未入力', 'が未入力です。このままでも保存できます。', '以前の画面に戻る'],
        ['esenciales', ', con contenido', 'Puedes guardar así', 'Volver a la pantalla anterior']],
    ['resources/js/Components/V2/ConsultaDocumento/CierreConsulta.vue',
        ['診察を保存しました', 'が未入力です。「編集」から入力できます。', '処方箋を印刷', '次回の予約を登録', 'カルテに戻る', '診察を表示'],
        ['Consulta guardada', 'Imprimir receta', 'Agendar seguimiento', 'Volver al expediente', 'Ver la consulta']],
    ['resources/js/Components/V2/ConsultaDocumento/DictadoBoton.vue',
        ['音声入力は別のタブで開きます', 'この画面で続ける', '音声入力を開く'],
        ['El dictado se abre aparte', 'Seguir aquí', 'Abrir el dictado']],
    ['resources/js/Components/V2/ConsultaDocumento/PanelContexto.vue',
        ['患者の最新情報', '過去の診察を読み込めませんでした。', '前回の測定・', '現在の処方薬', '前回の診察・', 'この患者の最初の診察記録です。', '患者情報と既往歴'],
        ['Lo último del paciente', 'Medicamentos actuales', 'Última consulta', 'Ficha y antecedentes']],
    ['resources/js/Components/V2/ConsultaDocumento/SignosVitales.vue',
        ['血圧', 'BMI'],
        ['Presión', 'IMC']],
    ['resources/js/Components/V2/Expediente/AgregarAlExpediente.vue',
        ['カルテに追加', 'ここにファイルをドラッグ', 'PDF、画像、DICOMのZIP、生体信号の記録', 'リンクを使用', '登録あり'],
        ['Agregar al expediente', 'Arrastra aquí un archivo', 'Usar liga', 'ya tiene']],
    ['resources/js/Components/V2/Expediente/EnviarCuestionarioDialog.vue',
        ['問診票を送信', '有効期限：', '患者は3回までアクセスでき', 'リンクを作成'],
        ['Enviar cuestionario', 'Caduca en', 'Generar enlace']],
    ['resources/js/Components/V2/Expediente/ExpedienteIdentidad.vue',
        ['カルテに追加', '新規診察', '・患者申告', 'アレルギーなし', 'アレルギー未確認'],
        ['Agregar al expediente', 'la reportó el paciente', 'Niega alergias', 'Alergias no interrogadas']],
    ['resources/js/Components/V2/Expediente/ResumenClinico.vue',
        ['臨床サマリー', '概要の表示：', '前回の測定・', '・基準範囲外', '・要観察', '現在の診断', '既往歴をすべて表示'],
        ['Resumen clínico', 'El resumen…', 'fuera de rango', 'Diagnósticos activos', 'Ver antecedentes completos']],
    ['resources/js/Components/V2/Expediente/SubirBiosenales.vue',
        ['生体信号の検査をアップロード', 'アップロード', '信号を読み取り中…', '対応形式：'],
        ['Subir estudio de bioseñales', 'Leyendo la señal', 'Formatos:']],
    ['resources/js/Components/V2/Expediente/SubirEstudioImagen.vue',
        ['オンラインのPACSから取り込み', '取り込み', 'DICOMファイルをアップロード（.zip）', 'DICOMのZIPファイルは1件につき最大2GBです。'],
        ['Importar desde PACS', 'Subir archivo DICOM', 'Máximo 2GB']],
    ['resources/js/Pages/V2/Clinical/Agenda/AppointmentDialog.vue',
        ['診察予約', 'キャンセル済みの予約', '患者は来院しませんでした', '（翌日に自動で記録）', '診察済みの予約です', 'メールでのリマインダー：',
            '担当医', '診察待ち', '未登録の患者：「', '年齢：', '電話1：', '紹介元：', 'オンライン診療として予約', '予約のキャンセル', '予定の削除',
            '診察開始', '請求書発行', 'キャンセル理由', '戻る', '閉じる', '保存'],
        ['Cita medica', 'Cita atendida', 'Paciente en espera', 'Iniciar Consulta', 'Cancelar cita', 'Motivo de la cancelación', 'Eliminar evento']],
    ['resources/js/Pages/V2/Clinical/CrisisFlags.vue',
        ['危機フラグ：Acompañante（AIによる心理的な支援）', '<strong>会話の内容は表示されません</strong>', '（同意の際の約束です）。', '検知：', '対応済み', '危機フラグはありません。'],
        ['Banderas de crisis', 'El contenido de la conversación no es visible', 'Detectada:', 'Sin banderas de crisis']],
    ['resources/js/Components/V2/MapaClinico/PanelDetalle.vue',
        ['来院の詳細', 'この来院での変化', '記録された診断', '診察を開く', '診断の詳細', 'バーは記録された最初の診察から最後の診察までを示します。',
            '処方：', '中止は記録されません。', '検査の詳細', '経過観察の詳細', '2件の検査', '2件', 'ダウンロード', 'AI要約'],
        ['Detalle de la visita', 'Qué cambió en esta visita', 'Abrir la consulta', 'Anotado una vez', 'El sistema no registra suspensiones', 'Tramos']],
    ['resources/js/Components/Telemedicine/MeetControl.vue',
        ['ビデオ通話（Google Meet）', '接続を確認中…', 'Googleカレンダー未連携', 'Googleカレンダーと連携', 'ビデオ通話の作成', 'Google Meetのリンク', '参加'],
        ['Videollamada (Google Meet)', 'Verificando conexión', 'Conectar Google Calendar', 'Generar Videollamada', 'Unirse']],
    ['resources/js/Components/V2/Tablero/AgendaHoy.vue',
        ['本日の未対応の予約はありません。', '予約表をすべて表示', '本日の予約はありません。', '予約を登録'],
        ['Ya no hay citas por atender hoy.', 'Ver agenda completa', 'Sin citas hoy.', 'Agendar cita']],
    ['resources/js/Components/V2/Tablero/GuiaPrimerosPasos.vue',
        ['次の操作から始めることもできます：', '患者の登録', 'または', '予約の登録'],
        ['También puedes empezar por', 'dar de alta a un paciente', 'agendar una cita']],
    ['resources/js/Components/V2/AllergyStatusPanel.vue',
        ['アレルギー', '前回の記録：アレルギーなし。', '保存すると、「アレルギーなし」があなたの氏名と日付とともにカルテに記録されます。', 'アレルギーをさらに追加'],
        ['Antes: niega alergias.', 'Al guardar quedará en el expediente', 'Agregar otra alergia', 'Escribe al menos un alérgeno']],
    ['resources/js/Components/V2/PatientMergeDialog.vue',
        ['重複したカルテの統合', '残すカルテに移り', '・初診：', '生年月日：', '件の診察', '登録日：', '残すカルテに移る記録：', 'カルテを統合', 'キャンセル'],
        ['Fusionar expediente duplicado', 'Primera consulta:', 'Nacimiento:', 'Pasan al expediente', 'Fusionar expedientes']],
    ['resources/js/Components/V2/CurpValidator.vue',
        ['確認済み', 'RENAPOで確認済みのCURP', 'RENAPOにCURPが見つかりません', '。確認せずに続行できます。', '項目', '現在の値', '変更せずに閉じる', 'RENAPOの情報を反映'],
        ['CURP verificada ante RENAPO', 'CURP no encontrada', 'Puedes continuar sin verificar', 'Cerrar sin cambios', 'Aplicar datos RENAPO']],
    ['resources/js/Components/V2/IneCaptureCard.vue',
        ['INEで簡単入力', '写真を撮る', '画像をアップロード', '書類を読み取り中…', 'INEの表面を撮影', '撮影'],
        ['Llenado rápido con INE', 'Tomar foto', 'Subir imagen', 'Leyendo documento', 'Captura el frente del INE']],
    ['resources/js/Components/V2/AntecedentsManager.vue',
        ['既往歴の新規登録', 'クイック入力', 'よくある既往歴は記録済み', '右クリックで「なし」として記録', '開始：', '婦人科情報', '産科歴', 'スクリーニング検査'],
        ['Nuevo antecedente', 'Acceso rápido', 'Click derecho para negar', 'Desde:', 'Datos Ginecológicos', 'Historia Obstétrica']],
    ['resources/js/Components/V2/ConsultationCompletenessDialog.vue',
        ['臨床情報が不足しています', '未入力：', '（NOM-004）。このまま保存することもできます。', 'このまま保存', '入力する'],
        ['Faltan datos clínicos', 'Faltan:', 'Puedes guardar de todos modos', 'Guardar de todos modos', 'Completar']],
    ['resources/js/Components/V2/DeleteConsultationDialog.vue',
        ['診察の削除', '診察は物理的には削除されず', '削除'],
        ['Eliminar consulta', 'La consulta no se borra']],
    ['resources/js/Components/V2/PreviousConsultationsCard.vue',
        ['過去の診察', '読み込めませんでした。', '過去の診察はありません。', '診察を開けませんでした。', '（主診断）', '婦人科・診療科'],
        ['Consultas anteriores', 'No se pudieron cargar', 'Sin consultas anteriores', '(principal)', 'Ginecología / especialidad']],
    ['resources/js/Components/V2/SoapNotesCard.vue',
        ['診療記録（SOAP）', '主観的情報', '客観的情報', '評価と計画', '処方履歴'],
        ['Notas Clínicas (SOAP)', 'Análisis y Plan', 'Histórico Recetas']],
    ['resources/js/Components/V2/StudyList.vue',
        ['画像検査', '処理中', 'リンクを開く', '枚', '表示できる画像検査はありません', '患者のDICOM検査はここに表示されます'],
        ['Estudios de Imagen', 'Procesamiento en curso', 'Abrir enlace', 'No hay estudios de imagen disponibles']],
    ['resources/js/Components/V2/RadiologyReportPanel.vue',
        ['AI読影レポート', 'AIでレポートを作成', '署名：', '撮影方法', '比較', '新しい所見：', '承認して署名', '訂正を作成', '既存のレポート'],
        ['Reporte Radiológico IA', 'Generar Reporte con IA', 'Firmado por', 'Crear Enmienda', 'Reportes Existentes']],
    ['resources/js/Components/V2/ReportCreationModal.vue',
        ['報告書の情報を入力', '設定された報告書テンプレートはありません。', '臨床情報（自動）', '患者：', '年齢：', '保険会社の情報（手入力）', '作成して印刷'],
        ['Completar Datos del Informe', 'No hay plantillas de informe', 'Datos Clínicos (Automáticos)', 'Generar e Imprimir']],
    ['resources/js/Components/V2/PhotoUploaderV2.vue',
        ['画像をアップロード中…', 'ここに画像をドラッグ＆ドロップ', 'ファイルを選択', '形式：JPG、PNG、WebP。最大10MB。', 'この診察には写真がありません。'],
        ['Subiendo imagen', 'Arrastra y suelta', 'Seleccionar archivo', 'No hay fotografías en esta consulta']],
    // BiosignalViewer: la frase de «Guardar plantilla de canales» va con TrFrase (el orden cambia en japonés).
    ['resources/js/Components/V2/DemoBanner.vue',
        ['デモモード：', '患者の画面', 'AIを含め、すべての機能を使えます。', 'まもなく削除されます。', '医師として表示', '自分のアカウントを作りたい', 'ご自身のアカウントで使う', '送信'],
        ['Modo demostración', 'Puedes usar todo', 'Ver como', 'Quiero mi propia cuenta', 'Llévate esto a tu propia cuenta']],
    ['resources/js/Components/AdminQuickAccess.vue',
        ['クイックアクセス：すべての画面', 'に一致する画面はありません'],
        ['Acceso Rápido', 'No se encontraron vistas para']],
    ['resources/js/Components/V2/Nutrition/NutritionTabV2.vue',
        ['食事プラン', 'テンプレートから作成', '食事プランはありません', '最初のプランを作成'],
        ['Planes Nutricionales', 'Crear desde Template', 'No hay planes nutricionales', 'Crear Primer Plan']],
    ['resources/js/Components/V2/Nutrition/NutritionPlanCardV2.vue',
        ['日間', '食', 'たんぱく質：', '炭水化物：', '脂質：', 'AIでPDFを作成', 'PDFを表示'],
        ['dias', 'comidas', 'Proteina:', 'Carbos:', 'Grasas:', 'Generar PDF IA', 'Ver PDF']],
    ['resources/js/Components/V2/Nutrition/RecipeSelectorDialog.vue',
        ['レシピの選択', 'この食事のレシピを選択してください', 'レシピが見つかりません', '件のレシピ', 'キャンセル'],
        ['Seleccionar Receta', 'Elige una receta', 'No se encontraron recetas']],
    ['resources/js/Components/V2/Nutrition/TemplateSelectorV2.vue',
        ['テンプレートの選択', '人気', '人気のテンプレートはまだありません', '使用', '公開', '・作成者：'],
        ['Seleccionar Template', 'Populares', 'No hay templates populares', 'Los templates te permiten']],
    ['resources/js/Pages/V2/Dashboard/Widgets/Index.vue',
        ['ダッシュボードのウィジェット'],
        ['Widgets del Dashboard']],
    ['resources/js/Modules/Specialties/forms/GynForm.vue',
        ['登録済みの既往歴：', '婦人科既往歴', '最終月経', '初経年齢', '初交年齢', '避妊法', '月経困難症', '子宮頸部細胞診（実施日）',
            '妊娠・分娩歴（G、P、C、A）', '経妊（G）', '帝王切開（C）', '異所性妊娠', '帝王切開の適応', '授乳期間',
            '婦人科診察・超音波検査の項目別入力（任意）', '経腟超音波検査', '超音波所見', '検査', '次回予約日'],
        ['Antecedentes Ginecológicos', 'Menarca (edad)', 'Gestas (G)', 'Sonografía endovaginal', 'Fecha próxima cita', 'Notas de estudios']],
    ['resources/js/Modules/Specialties/forms/GyneObForm.vue',
        ['産婦人科既往歴', '最終月経', '前回の診察から入力済み', '産科情報（G、P、C、A）', '経腟分娩（P）', '現在の妊娠',
            '妊娠週数の計算（最終月経から自動）', '妊娠週数（週.日）', '分娩予定日', '三半期', '婦人科に関する追加メモ'],
        ['Antecedentes Ginecobst', 'Datos Obst', 'Embarazo actual', 'Notas ginecol', 'Trimestre']],
    ['resources/js/Modules/Specialties/forms/ObForm.vue',
        ['産婦人科既往歴：', '現在の妊娠', '最終月経開始日', 'ハイリスク妊娠', '週数算定に用いた超音波検査日', '妊娠週数と分娩予定日の算出',
            '最終月経を使用', '超音波を使用', 'ネーゲレ概算法', '・第', '三半期', '確定分娩予定日：', '経妊（G）', '流産・中絶（A）',
            '最終月経と超音波検査で', '子宮底長（cm）', '胎児心拍数（回/分）', '推定胎児体重（g）', '胎盤', '羊水', '胎動', '浮腫', '妊娠経過'],
        ['Embarazo de alto riesgo', 'Usar FUM', 'Gestas (G)', 'Líquido amniótico', 'Evolución del embarazo', 'Fecha próxima cita']],
    ['resources/js/Modules/Specialties/forms/PediatricsForm.vue',
        ['小児の身体計測', '患者の月齢：', 'か月', '頭囲（cm）', '身長（cm）', '体重（kg）', '在胎週数（週）', 'パーセンタイル', '参照基準',
            '栄養', '離乳食開始日', '精神運動発達', '定頸（首のすわり）', '座位保持', '独歩', '初語', '小児科に関する追加メモ'],
        ['Somatometr', 'Perímetro cefálico', 'Percentilas', 'Desarrollo Psicomotor', 'Primeras palabras', 'Edad del paciente']],
    ['resources/js/Modules/Specialties/forms/InternalCardioForm.vue',
        ['心血管リスク因子', '喫煙', '糖尿病', '高血圧', '脂質異常症', '肥満', '運動不足', '心血管疾患の家族歴', 'Framinghamスコア',
            'リスクレベル', '脂質検査', '総コレステロール', 'HDL', '中性脂肪', '検体採取日', 'NYHA心機能分類', '常用薬', '薬剤',
            '用量', '頻度', '薬剤の追加', '循環器に関するメモ'],
        ['Factores de Riesgo', 'Tabaquismo', 'Dislipidemia', 'Colesterol total', 'Agregar medicamento']],
    ['resources/js/Modules/Specialties/forms/QuestionnaireForm.vue',
        ['下位領域ごとの粗点', '回答者（氏名）', '本人との関係', '母、父、その他…', '年齢（歳）', '全体的な推奨事項'],
        ['Solo se captura', 'Informante', 'Recomendaciones generales']],
    ['resources/js/Modules/Specialties/forms/PlaceholderForm.vue',
        ['このモジュールはまだ設計されていません。', 'メモ・追加情報', 'メモ・JSON（構想）…'],
        ['no est', 'Notas / datos adicionales']],
    ['resources/js/Modules/Specialties/forms/TraumaOrthoForm.vue',
        ['損傷の情報', '損傷の種類', '部位', '患側', '受傷機転', '受傷後の経過時間', '例：2時間、3日', '治療方針', 'VAS（痛み）',
            '安静時VAS（0〜10）', '動作時VAS（0〜10）', '分類', 'コード', '例：32-A3', '説明', '関節可動域', '関節', '例：右膝',
            '屈曲（°）', '伸展（°）', '参考可動域（屈曲）', '参考（伸展）', '関節の追加', '整形外科に関するメモ'],
        ['Datos de la Lesi', 'Mecanismo de lesi', 'Escala EVA', 'Rangos de Movilidad', 'Ej: Rodilla D', 'Agregar articulaci']],
    ['resources/js/Modules/Specialties/forms/NutritionBariatricForm.vue',
        ['インフォームド・コンセント', 'A1）受診の背景', 'A3）体重歴', 'A9）減量・代謝改善手術（該当する場合のみ）', 'A10）栄養計画',
            'B3）家族歴', '肥満の表現型', '禁忌のスクリーニング（薬物療法）', '経過記録（再診）'],
        ['A1) Contexto', 'Historia de peso', 'Plan nutricional', 'Fenotipo de Obesidad', 'Cita Subsecuente']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/AntropometriaBlock.vue',
        ['体重（kg）', '身長（m）', 'BMI（自動）', '目標体重（kg）', '腹囲（cm）', 'ウエスト・ヒップ比（自動）', '頸囲（cm）', '体脂肪率（%）',
            '前回の体重が記録されていると計算されます。'],
        ['Peso objetivo', 'Cintura (cm)', 'Grasa (%)', 'Se calcula cuando']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/HistoriaPesoBlock.vue',
        ['成人後の最大体重', 'おおよその時期', 'これまでの減量の取り組み', '食事療法', '運動', '薬剤', '減量・代謝改善手術', 'メモ'],
        ['Peso máximo adulto', 'Intentos previos', 'Ejercicio', 'Detalles, duraci']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/ConsentimientosBlock.vue',
        ['署名済みの同意書は電子カルテに保存されます。', '登録済みの署名', 'クリア・再署名', '患者の署名', '同意書のPDFを作成', 'この機能は近日公開予定です'],
        ['Los consentimientos firmados', 'Firma registrada', 'Firma del paciente', 'Generar PDF']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/MedicamentosBlock.vue',
        ['現在の処方薬', '現在のサプリメント', 'アレルギー・不耐症', 'アレルギー・不耐症の追加', '入力してEnterキーを押してください…'],
        ['Suplementos actuales', 'Alergias / intolerancias', 'Escribe y presiona']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/DietaBlock.vue',
        ['食事回数（回/日）', '水分摂取量（L/日）', '飲酒', '加糖飲料', '欲しくなる食べ物', '情動的摂食'],
        ['Comidas/día', 'Bebidas azucaradas', 'Hambre emocional']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/BariatriaPostopBlock.vue',
        ['減量・代謝改善手術の既往', '術式', '手術日', '術前体重（kg）', '超過体重減少率（%EWL）', '症状', '術後のサプリメント', '注意事項'],
        ['Antecedente de cirug', 'Tipo cirug', 'Suplementación postop', 'Alertas']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/FenotipoObesidadBlock.vue',
        ['肥満の表現型（複数選択可）', 'AIで表現型を提案', 'AIの提案', '主な表現型（自由記述）', '提案を適用', '破棄'],
        ['Fenotipo de obesidad', 'Sugerir fenotipo', 'Aplicar sugerencia', 'Descartar']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/TamizBariatricoBlock.vue',
        ['適応（ASMBS/IFSO）', 'BMI：', '相対的禁忌', '術前チェックリスト', '項目中', '項目完了'],
        ['Elegibilidad', 'Contraindicaciones relativas', 'Checklist prequir', 'completados']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/TamizFarmacologicoBlock.vue',
        ['GLP-1・GIP/GLP-1受容体作動薬', '禁忌', '件', 'ナルトレキソン・ブプロピオン', 'オルリスタット', '交感神経刺激薬・配合剤',
            '既往歴に登録済み', 'リスクに関するメモ・経過観察計画'],
        ['contraindicación', 'Ya registrado', 'Notas de riesgo', 'Simpaticomim']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/PlanNutricionalBlock.vue',
        ['プランの計算（総エネルギー量と三大栄養素）', 'たんぱく質（g/kg）', '体重あたり', '計算', '総エネルギー量：', '食物繊維', '・水分',
            '食事療法の方針', '目標エネルギー量（kcal）', '三大栄養素', 'プランのメモ'],
        ['Calcular plan', 'Por peso corporal', 'Fibra', // «Botón pendiente» no se busca: el arnés fuerza los v-if y ese aviso no se pinta en japonés (especialidadesDelDemo.test.mjs).
            'Kcal objetivo', 'Notas del plan']],
    ['resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/NotaEvolucionBlock.vue',
        ['このセクションは再診時のみ表示されます。', '内科的経過', '減量・代謝改善手術後の経過', '経過観察項目', '計画の遵守（0〜10）',
            '排便習慣', 'S：主観的情報', 'O：客観的情報', 'A：評価', 'P：計画', '心拍数（回/分）', '次回予約', '警告症状', '術式',
            '術後経過期間', '食事段階', '濃縮尿', 'ダンピング症候群（バイパス術後）', '術後メモ（S/O/A/Pの自由記述）'],
        ['Esta sección aparece', 'Evolución Médica', 'Items de seguimiento', 'S — Subjetivo', 'SEÑAL DE ALARMA', 'Fase dietaria']],
    ['resources/js/Modules/Specialties/visuals/GyneObVisual.vue',
        ['超音波検査データ', '超音波検査日', 'BPD（mm）', 'FL（mm）', 'AC（mm）', '推定胎児体重（g）', 'AFI（cm）', '胎盤', 'パルトグラム',
            '分娩経過（子宮口開大、児頭下降、胎児心拍数）を記録します。', 'パルトグラムのデータ', '時刻 | 子宮口開大（cm）'],
        ['Datos Ecogr', 'Fecha eco', 'DBP (mm)', 'Registro Partogr', 'Hora | Dilataci']],
    ['resources/js/Modules/Specialties/visuals/ObVisual.vue',
        ['超音波検査データ', '胎児の性別', '超音波検査のメモ', 'パルトグラム'],
        ['Sexo fetal', 'Notas eco', 'Datos partogr']],
    ['resources/js/Modules/Specialties/visuals/InternalCardioVisual.vue',
        ['バイタルサインの推移', '記録の追加', '心電図所見', '電気軸', '心電図検査日', 'PR（ms）', '所見'],
        ['Tendencia de Signos', 'Agregar registro', 'Notas ECG', 'Fecha ECG']],
    ['resources/js/Modules/Specialties/visuals/PediatricsVisual.vue',
        ['予防接種記録', '成長曲線', 'WHO・CDCの成長曲線のグラフは今後の段階で実装予定です。', 'ロット'],
        ['Cartilla de Vacunaci', 'Curvas de Crecimiento', 'Las gráficas de curvas']],
    ['resources/js/Modules/Specialties/visuals/TraumaOrthoVisual.vue',
        ['ボディマップ：痛みのマーカー', '表示方向', '部位は手入力で記録してください。', 'ラベル', '例：主な痛み', '種類', 'VAS', 'メモ',
            'マーカーの追加', '画像検査の参照', '例：大腿骨 正面・側面', '所見', '日付', '画像検査の追加'],
        ['Marcadores de Dolor', 'Agregar marcador', 'Referencias de Imagenolog', 'Agregar estudio de imagen', 'Ej: Dolor principal']],
    ['resources/js/Modules/Specialties/visuals/PlaceholderVisual.vue',
        ['専用の画面モジュールは準備中です。', '参考画像・簡単なメモ'],
        ['Módulo visual pendiente', 'Referencia visual']],
    ['resources/js/Pages/V2/Patients/Panel.vue',
        ['カルテに戻る', '初回：', '・最終：', '体重の推移', 'kg・診察と身体計測', '日付別のバイタルサイン', '主な臨床検査', '結果を表示',
            '最近の検査', '処方箋を表示', '患者が服用中と申告した薬剤（未確認）', '年齢・性別に応じた基準範囲'],
        ['Volver al expediente', 'Evolución del peso', 'Signos por fecha', 'Laboratorios clave', 'Estudios recientes', 'Ver recetas']],
    ['resources/js/Pages/V2/Patients/Partials/PrescriptionsTab.vue',
        ['の処方箋', '印刷', '複製', '用量：', '投与経路：', '処方箋の複製', '「処方の更新」', 'が付きます。'],
        ['Receta del', 'Imprimir', 'Duplicar receta', 'Dosis:', 'para distinguirlos del original']],
    ['resources/js/Pages/V2/Patients/Partials/QuestionnairesTab.vue',
        ['オンライン問診票', 'アカウントなしで回答できるリンク', 'アクセス回数', '有効期限', '診察を作成'],
        ['Cuestionarios a distancia', 'Genera un enlace', 'Entradas', 'Crear consulta']],
    ['resources/js/Pages/V2/Patients/Partials/ClinicalGraph.vue',
        ['タイムライン', 'マップ', '臨床マップには新しいデータが必要です。', '最初の診察を記録すると、ここに表示されます。'],
        ['Línea de tiempo', 'Recarga la página', 'Aparecerán aquí']],
    ['resources/js/Pages/V2/Patients/Consultations/Index.vue',
        ['既往歴', '新規診察', '開く', '診察の編集', '主訴', '主観的情報', '客観的情報'],
        ['Antecedentes', 'Editar consulta']],
    ['resources/js/Components/V2/Dermatomes/DermatomeMarkEditor.vue',
        ['デルマトームの記録を編集', 'デルマトームの新規記録', '記録した部位に対応するデルマトームを選択してください：', '左右', '疼痛の強さ（0〜10）', '部位を削除'],
        ['Editar marca dermatomal', 'Selecciona el dermatoma', 'Nivel de dolor', 'Quitar zona']],
    ['resources/js/Components/V2/Dermatomes/DermatomeMarkList.vue',
        ['記録した部位', '人体図の部位をクリックして所見を記録してください。'],
        ['Zonas marcadas', 'Haz clic en una zona']],
    ['resources/js/Pages/V2/Dermatomes/Alineacion.vue',
        ['デルマトームマップの位置合わせ', '輪郭は肩・肘・手首・腰・膝・足首に重なる必要があります。', '2つのレイヤーは次の同じ値を共有しているためです：'],
        ['Alineación de los mapas', 'Los contornos deben caer']],
    ['resources/js/Pages/V2/Admin/Users/Index.vue',
        ['ユーザー管理', 'カスタム', 'ロールなし', '回ログイン', '/30日', '件の診察（30日）', '残高口座なし', 'ログイン中の医師アカウントに自動で割り当てられます。'],
        ['Gestión de Usuarios', 'Sin rol', 'Sin wallet', 'Se asignará automáticamente']],
    ['resources/js/Pages/V2/Admin/Clients/Index.vue',
        ['合計', 'トライアル中', '月間MRR', '医療機関の顧客', '新規顧客', '登録された顧客はありません', '新規顧客（医療機関）', '顧客を作成'],
        ['Clientes Médicos', 'Nuevo Cliente', 'Sin clientes registrados', 'Crear Cliente']],
    ['resources/js/Pages/V2/Admin/Receipts/Show.vue',
        ['診療費の領収書', '領収書番号：', '患者情報', '発行日', '支払方法', '明細', '合計：'],
        ['Recibo de Honorarios', 'Información del Paciente', 'Fecha de Emisión', 'Forma de Pago', 'Conceptos']],
    ['resources/js/Pages/V2/Admin/Receipts/Create.vue',
        ['診療費の領収書の新規作成', '領収書の基本情報', '発行日 *', '支払方法 *', 'PDFに表示されるメモ（任意）', '領収書を発行'],
        ['Nuevo Recibo de Honorarios', 'Cabecera del Recibo', 'Generar Recibo', 'Notas que apareceran']],
    ['resources/js/Pages/V2/Admin/Receipts/Partials/ItemsTable.vue',
        ['明細の追加', '数量', '単価', '金額', '明細が追加されていません'],
        ['Agregar Concepto', 'Precio Unit.', 'Importe', 'No hay conceptos agregados']],
    ['resources/js/Pages/V2/Admin/Reports/Index.vue',
        ['会計レポート', '締め処理', '月別売上（過去6か月）', '利用の多いサービス', '最近の領収書'],
        ['Reportes Financieros', 'Corte de Caja', 'Servicios Mas Solicitados', 'Recibos Recientes']],
    ['resources/js/Pages/V2/Admin/Reports/CashCut.vue',
        ['締め処理', '印刷', '入金合計', '発行済みの領収書', '未収金', '領収書未発行の診察：', '支払方法別', '（会計状況）', 'この日の診察記録はありません'],
        ['Corte de Caja', 'Imprimir', 'Recibos emitidos', 'Por cobrar', 'sin recibo', 'Por forma de pago', 'control de cobro']],
    ['resources/js/Pages/V2/Admin/Templates/Index.vue',
        ['新規テンプレート', '処方箋', '検査オーダー', '保険会社向けの報告書', '個の要素', '更新日：'],
        ['Nueva Plantilla', 'Receta Médica', 'Orden de Estudios', 'Informe Aseguradora', 'elementos', 'Actualizada:']],
    ['resources/js/Pages/V2/Admin/Templates/Designer.vue',
        ['テンプレートデザイナー', '要素をドラッグしてキャンバス上に配置します', 'テンプレートを保存', '用紙', '調整用シートを印刷', '背景画像',
            '使用できる項目', '固定テキスト', '要素を削除', 'キャンバスは空です', 'サイズ：'],
        ['Diseñador de Plantillas', 'Arrastra los elementos', 'Guardar Plantilla', 'Imagen de Fondo', 'Lienzo vacio', 'Tamaño:']],
    ['resources/js/Pages/V2/Admin/InsuranceTemplates/Index.vue',
        ['保険会社の書式', 'PDFフィールドと臨床項目の対応付けを管理します。', '対応付けの編集'],
        ['Templates de Aseguradoras', 'Administra el mapeo', 'Editar mapeos']],
    ['resources/js/Pages/V2/Admin/InsuranceTemplates/Show.vue',
        ['書式一覧に戻る', 'フィールド', '対応付け済み', 'AIで自動対応付け', 'PDFの表示', 'ページ', '表示をリセット', '新しいタブで開く', '未対応付け'],
        ['Volver a Templates', 'Auto-mapear con IA', 'Vista del PDF', 'Resetear vista', 'Sin mapear']],
    ['resources/js/Pages/V2/Admin/AiCredits/Dashboard.vue',
        ['実コスト（USD）', '直近30日', '消費クレジット', 'リクエスト数', 'アクティブユーザー', '残高口座の合計 $', 'サービス別の消費', '上位10ユーザー', '最近のチャージ'],
        ['COSTO REAL', 'Últimos 30 días', 'CRÉDITOS CONSUMIDOS', 'USUARIOS ACTIVOS', 'Consumo por servicio', 'Top 10 usuarios', 'Recargas recientes']],
    ['resources/js/Pages/V2/Admin/AiCredits/Models.vue',
        ['モデル総数', '有効なモデル', '総使用回数', '設定済みのAIモデル', 'モデルの編集', '入力1Kトークンあたりのクレジット', 'モデルを有効にする'],
        ['TOTAL MODELOS', 'MODELOS ACTIVOS', 'Modelos IA configurados', 'Editar modelo', 'Modelo activo']],
    ['resources/js/Pages/V2/Admin/AiCredits/Profitability.vue',
        ['コスト合計（USD）', 'クレジット合計', '月別の推移', 'モデル別の収益性', 'サービス別の収益性'],
        ['COSTO TOTAL', 'TOTAL CREDITOS', 'Tendencia mensual', 'Rentabilidad por modelo']],
    ['resources/js/Pages/V2/Admin/AiCredits/Users.vue',
        ['ユーザー：AIクレジット', '一括チャージ', 'クレジットの調整（+/-）', 'この操作で、', 'のユーザーにクレジットをチャージします。', '全員にチャージ'],
        ['Usuarios — Creditos IA', 'Recarga masiva', 'Ajuste de creditos', 'Esta accion recargara', 'Recargar a todos']],
    ['resources/js/Pages/V2/Admin/Debug/Index.vue',
        ['システムのデバッグパネル', 'すべてのルート', 'ロールと権限', 'アクセスの概要', 'コントローラー', '件のルート', '保護されたルート（Auth）', '公開ルート'],
        ['Panel de Depuracion', 'Todas las Rutas', 'Roles y Permisos', 'Rutas Publicas']],
    ['resources/js/Components/V2/Admin/UserDetailDrawer.vue',
        ['専門職情報', 'アカウント', 'ログイン回数（30日）', '診察の総数', 'Exclieクレジット', '利用可能なクレジット', 'ログイン履歴（直近20件）', '資格・免許',
            'Exclieクレジットの残高口座', 'ユーザーとして代理ログイン', 'パスワードのリセット', '次のユーザーの新しい一時パスワードです：', '今すぐコピーしてください',
            '（再表示はできません）。', '調整後の残高：', '調整を適用'],
        ['Profesional', 'Créditos Exclie', 'créditos disponibles', 'Historial de inicios de sesión', 'Impersonar usuario', 'Resetear contraseña',
            'Esta es la nueva contraseña', 'Cópiala ahora', 'Saldo proyectado', 'Aplicar ajuste']],
    ['resources/js/Components/V2/Admin/UserActivityPanel.vue',
        ['アクティビティ：', '利用状況', 'ログイン状況', '利用日数（30日）', '診療実績', '診察数（30日）', 'ネットワーク内の医師'],
        ['Operaciones', 'Actividad de sesión', 'Días activos', 'Productividad clínica', 'Médicos en red']],
    ['resources/js/Pages/V2/Settings/ConsultationsAccess.vue',
        ['「診察」モジュールへのアクセス', 'この権限（', '）は医師ごとに設定し、この画面でのみ付与できます。', 'ユーザー名', '詳細な診察機能'],
        ['Acceso al módulo Consultas', 'Selecciona qué médicos', 'es individual']],
    ['resources/js/Pages/V2/Settings/Diets.vue',
        ['組織の食事管理モジュールを有効にし', '有効化', 'SMAEプレミアムカタログ', '申請済み', 'アクセスを申請'],
        ['Activa el modulo de Dietas', 'Habilitar modulo', 'Solicitar acceso']],
    ['resources/js/Pages/V2/Settings/Efirma.vue',
        ['SATの電子署名（e.firma）で処方箋や印刷文書に署名します。', 'SATで有効', '証明書のシリアル番号：', '今すぐロック', 'ロック解除', '秘密鍵（.key）', 'e.firmaの保護について', '検証して保存'],
        ['Firma tus recetas', 'Vigente en el SAT', 'Bloquear ahora', 'Llave privada', 'Validar y guardar']],
    ['resources/js/Pages/V2/Settings/Ui.vue',
        ['従来の画面と新しい画面を切り替えます。', '使用中のバージョン', '新しい画面を有効にする', 'セーフモード（不具合が起きたとき）', '切り替えを解除'],
        ['Cambia entre interfaz', 'Version activa', 'Activar interfaz nueva', 'Modo seguro', 'Limpiar override']],
    ['resources/js/Pages/V2/Settings/Specialties.vue',
        ['診療科の設定', '有効な診療科', '専用の画面モジュールあり', '既定の診療科', 'なし（手動で選択）'],
        ['Configurar Especialidades', 'Especialidades activas', 'Especialidad por defecto']],
    ['resources/js/Pages/V2/Settings/Diets/Plans.vue',
        ['保存済みの食事プラン', 'AIで食事プランを作成', '期間', 'WhatsAppで送信', 'リンクの有効期限は4日間です。', 'プランの1日平均', 'F：'],
        ['Planes nutricionales semanales', 'Generar Dieta IA', 'Enviar por WhatsApp', 'Promedio diario']],
    ['resources/js/Pages/V2/Settings/Diets/Ingredients.vue',
        ['食事管理：食材', 'AIで取り込み', '新規レシピ（手動）', '基本カタログ', '登録された分量はありません。', 'たんぱく質（g）', 'AIで食材を取り込み', 'AIで解析'],
        ['Libreria de ingredientes', 'Importar IA', 'Nueva Receta Manual', 'Catálogo base', 'Importar Ingredientes con IA']],
    ['resources/js/Pages/V2/Settings/Diets/Recipes.vue',
        ['食事管理：レシピ', 'AIレシピ', 'AI週間プラン', 'テンプレートとして保存', '最近の身体計測', '理想体重', '1日の目標エネルギー量（任意）'],
        ['Dietas - Recetas', 'Plan Semanal IA', 'Guardar como Plantilla', 'Antropometría reciente', 'Peso ideal']],
    ['resources/js/Pages/V2/Catalogs/MxPostalCodes/Index.vue',
        ['メキシコの郵便番号', '検索'],
        ['Códigos Postales de México']],
    ['resources/js/Pages/V2/SystemSettings/Index.vue',
        ['システム設定'],
        ['Configuración del Sistema']],
    ['resources/js/Pages/V2/PatientPortal/Intake.vue',
        ['この情報は「本人の申告」として担当医に表示されます。', '入力が完了しました。病歴は最新の状態です', 'マイカルテへ', '担当医による登録：', 'たばこを吸いますか？', '保存して次へ', '1〜2日', '3〜4日'],
        ['Tu médico verá estos datos', 'Ir a mi expediente', 'Registradas por tu médico', '¿Fumas?', 'Guardar y continuar']],
    ['resources/js/Pages/V2/PatientPortal/Privacy/Index.vue',
        ['カルテの閲覧者', '最近の閲覧', '私の請求（ARCO権）', '「Ley Federal de Protección de Datos Personales en Posesión de los Particulares」', '「Secretaría Anticorrupción y Buen Gobierno」', '請求を送信'],
        ['Quién vio mi expediente', 'Consultas recientes', 'Mis solicitudes (derechos ARCO)', 'Enviar solicitud', 'Si no estás de acuerdo']],
    ['resources/js/Pages/V2/PatientPortal/MyCopy.vue',
        ['あなたの健康情報はあなたのものです。', 'カルテのダウンロード', 'アレルギーの記録はありません。', '該当なし'],
        ['Tu información de salud es tuya', 'Descargar mi expediente', 'Sin alergias registradas.', 'Niega']],
    ['resources/js/Pages/V2/PatientPortal/SignedDocuments.vue',
        ['e.firma（メキシコの公的な電子署名）', '各文書にはQRコードが付いています。', '文書番号：', '検証'],
        ['Recetas, órdenes e informes', 'Cada documento trae un código QR', 'Folio ']],
    ['resources/js/Pages/V2/Portal/Shares/Index.vue',
        ['私の医療情報を共有', '利用の流れ', '注：', '診察の詳しい記録は共有されません。', '国番号を含めて入力してください（例：メキシコは52）', 'WhatsAppで共有'],
        ['Compartir mi Informacion Medica', '¿Como funciona?', 'Los datos completos de consultas NO se comparten', 'Compartir por WhatsApp']],
    ['resources/js/Pages/V2/PatientShare/Register.vue',
        ['患者情報へのアクセス', 'あなたと医療情報を共有することを希望しています', '登録して情報を見る', 'アカウントをお持ちですか？'],
        ['Accede a la Informacion del Paciente', 'Registrarme y Ver Informacion', '¿Ya tienes cuenta?']],
    ['resources/js/Pages/V2/PatientShare/DoctorIndex.vue',
        ['共有された患者情報', '未対応の招待', '有効なアクセス', '共有開始日', '期限なし'],
        ['Informacion de Pacientes Compartida', 'Invitaciones Pendientes', 'Sin expiracion']],
    ['resources/js/Pages/V2/Invitations/Index.vue',
        ['送信した招待', '新しい招待', '医師の新しい招待', '招待を作成', 'このログイン情報を招待した医師に伝えてください。'],
        ['Mis Invitaciones', 'Nueva Invitación de Médico', 'Crear Invitación', 'Comparte estas credenciales']],
    ['resources/js/Pages/V2/Invitations/Register.vue',
        ['Exclieへの招待が届いています', '登録すると、次のロールが割り当てられます：', '。登録後、専門情報のプロフィールを入力してください。', 'こちらからログイン'],
        ['¡Has sido invitado a Exclie!', 'Al registrarte, se te asignara el rol de', 'Inicia sesion aqui']],
    ['resources/js/Pages/V2/Privacy/ArcoPanel.vue',
        ['「Ley Federal de Protección de Datos Personales en Posesión de los Particulares」', '件の請求が期限を過ぎています。', '・実施期限：', '期限を延長', '回答'],
        ['Como médico titular eres responsable', 'el plazo vencido.', 'Ampliar plazo']],
    ['resources/js/Pages/V2/Privacy/MiCopia.vue',
        ['コピーの準備ができました', 'AES-256で暗号化されたZIPです。', 'を任意のブラウザで開きます。', 'の後にファイル名を入力します。', '以前のコピー'],
        ['Tu copia está lista', 'Es un ZIP cifrado con AES-256', 'seguido del nombre del archivo.', 'Copias anteriores']],
    ['resources/js/Pages/V2/Privacy/Incidents/Index.vue',
        ['セキュリティ侵害', '第19条', '最初の24時間', '件の未送信の通知'],
        ['Vulneraciones de seguridad', 'Primeras 24 horas', 'avisos por enviar']],
    ['resources/js/Pages/V2/Privacy/Incidents/Show.vue',
        ['状態の変更', '本人向け：何が起きたか', '· 機微情報', 'クリニック・病院', '通知はまだ作成されていません。'],
        ['Cambiar estado', 'Para los titulares: qué pasó', '· sensible', 'Todavía no se ha generado ningún aviso.']],
    ['resources/js/Components/V2/Privacy/IncidentForm.vue',
        ['件数と種類だけを記入してください。', '影響を受けた施設と患者', '本人への通知用'],
        ['Escribe cuentas y categorías', 'Establecimientos y pacientes afectados', 'Para el aviso a los titulares']],
    ['resources/js/Components/V2/Questionnaire/QuestionnaireResultView.vue',
        ['評価尺度：', '下位領域', '素点', '問題行動', '教育・治療上の推奨事項'],
        ['Instrumento:', 'Subdominio', 'Problemas de Conducta', 'Recomendaciones educativas y terapéuticas']],
    ['resources/js/Pages/V2/Legal/Accept.vue',
        ['の画面で、いつでも選択・変更できます。', '承諾して続ける', '承諾せずに終了'],
        ['Aceptar y continuar', 'Salir sin aceptar']],
    ['resources/js/Components/V2/Signing/BiosignalSpecialistReport.vue',
        ['専門医の報告書', 'e.firmaで署名し、QRコードが付きます。', 'この検査の署名済み報告書'],
        ['Informe del especialista', 'Tu interpretación del estudio', 'Informes firmados de este estudio']],
    ['resources/js/Components/V2/Signing/ConsultationSignedDocuments.vue',
        ['文書に署名', 'e.firmaとQRコード付き', 'この診察の署名済み文書'],
        ['Firmar documento', 'Con tu e.firma y código QR', 'Documentos firmados de esta consulta']],
    ['resources/js/Components/V2/Signing/IssuedDocumentsList.vue',
        ['検証', 'カルテのみ', '取り消し済み'],
        ['Verificar', 'Solo expediente']],
    ['resources/js/Components/V2/Signing/NarrativeDocumentDialog.vue',
        ['署名後は編集できません。', 'IMSS・ISSSTEの公式な休業証明の代わりにはなりません。', '>紹介<', '>逆紹介<'],
        ['Una vez firmado no se edita', 'La constancia no sustituye']],
    ['resources/js/Components/V2/Signing/SignDocumentButton.vue',
        ['e.firmaの設定', 'e.firmaのロック解除', 'SATのe.firmaのパスワードを入力してください。', 'ロックを解除して署名', 'QRコード付きのPDFを開きました。'],
        ['Configurar e.firma', 'Desbloquear tu e.firma', 'Escribe la contraseña', 'Desbloquear y firmar', 'Se abrió el PDF']],
    ['resources/js/Pages/V2/DoctorResources/Show.vue',
        ['医療資料の詳細', '患者に適用', '内容', 'ファイルをダウンロード', '使用回数', '最近の適用', '資料を患者に適用', '適用'],
        ['Detalle del recurso médico', 'Aplicar a Paciente', 'Descargar archivo', 'Veces utilizado', 'Últimas Aplicaciones']],
    ['resources/js/Pages/V2/DoctorResources/Index.vue',
        ['詳細を表示', 'PDFファイル', '編集できるテキスト'],
        ['Ver detalle', 'Archivo PDF', 'Texto editable']],
    ['resources/js/Pages/V2/DoctorResources/Create.vue',
        ['資料の編集', '資料の情報を変更します', '添付ファイル', '資料を更新'],
        ['Editar Recurso', 'Modifica la información del recurso', 'Actualizar Recurso']],
    ['resources/js/Pages/V2/VoiceDictation/Session.vue',
        ['患者情報', '上手に音声入力するには',
            '各診断の前に「診断」と言ってください。', '聞き取り中…', 'リアルタイムの文字起こし', 'SOAP記録', 'バイタルサイン（'],
        ['Datos del paciente', 'Cómo dictar mejor', 'Escuchando…', 'Transcripción en vivo', 'Nota SOAP']],
    ['resources/js/Components/V2/Voice/VoicePlayer.vue',
        ['一時停止中'],
        ['Pausado']],
    ['resources/js/Pages/V2/Psychology/Show.vue',
        ['心理面接の記録', '面接日', '心理士', '状態'],
        ['Nota Psicologica', 'Fecha de Consulta', 'Psicologo']],
    ['resources/js/Pages/V2/Psychology/Index.vue',
        ['心理カルテ', '主観的情報：', '心理士 '],
        ['Expediente Psicologico', 'Subjetivo:', 'Psic. ']],
    ['resources/js/Pages/V2/Psychology/Partials/HistoryForm.vue',
        ['心理的な病歴（NOM-004）', '病歴を保存'],
        ['Historia Clinica Psicologica', 'Guardar Historia']],
    ['resources/js/Pages/V2/Jobs/Show.vue',
        ['接続中…', '所要時間は', '5〜20分', '食事プランを作成しました', '保存済みの食事プランへ', 'タブを閉じる'],
        ['Conectando...', 'Esto puede tardar entre', '5 y 20 minutos', '¡Plan generado!', 'Cerrar pestaña']],
    ['resources/js/Pages/V2/Files/Index.vue',
        ['ファイル管理', 'ファイルをアップロード', '「ファイルをアップロード」ボタン', 'サイズ'],
        ['Gestion de Archivos', 'Subir Archivo', 'Arrastra, pega', 'Tamano']],
    ['resources/js/Pages/V2/AiCredits/Recharge.vue',
        ['Exclieクレジットのチャージ', '価格：', '1クレジットあたり約', '購入', '最近の残高の動き', '残高：', '受け取るクレジット'],
        ['Recargar créditos Exclie', 'Precio:', 'Aprox.', 'Últimos movimientos de saldo', 'Vas a recibir']],
    ['resources/js/Pages/V2/AiCredits/Index.vue',
        ['デモアカウント：', 'クレジットをチャージ', '利用できるモデルと料金', '入出金履歴'],
        ['Cuenta demo:', 'Recargar créditos', 'Modelos disponibles y precios', 'Movimientos']],
    ['resources/js/Components/V2/AiCredits/AiBalanceCard.vue',
        ['30日間の消費', '1日平均', 'リクエスト数（合計）', '残り日数（推定）'],
        ['Consumo 30 días', 'Promedio diario', 'Peticiones totales']],
    ['resources/js/Components/Payments/PaymentButton.vue',
        ['安全な決済を準備中…', 'お支払いが完了しました', '支払方法', 'Stripeによる暗号化された安全な決済'],
        ['Inicializando pago seguro', '¡Pago exitoso!', 'Método de pago', 'Pago seguro encriptado']],
    ['resources/js/Components/V2/Games/GameRoom.vue',
        ['ゲームルーム', '診察の合間のひと休みに', 'ベスト', 'プレイ回数', '自己ベスト更新：'],
        ['Sala de Juegos', 'Un momento de pausa entre consultas', 'Partidas', 'Nuevo record']],
    ['resources/js/Components/V2/Games/BlocksGame.vue',
        ['スコア', 'レベル', 'ライン', '次のピース', 'リスタート', '操作：矢印キー＝移動・回転'],
        ['PUNTOS', 'NIVEL', 'SIGUIENTE', 'Reiniciar', 'Controles:']],
    ['resources/js/Components/V2/Games/MemoryGame.vue',
        ['神経衰弱', '難易度を選択', 'かんたん：4×4（8ペア）', 'もう一度遊ぶ'],
        ['Juego de Memoria', 'Selecciona dificultad', 'Jugar de nuevo']],
    ['resources/js/Components/V2/Games/SolitaireGame.vue',
        ['ソリティア', '新しいゲーム', '動かせるカードがありません', 'ダブルクリック：組札へ移動'],
        ['Nuevo juego', 'Sin movimientos disponibles', 'Doble clic']],
    ['resources/js/Components/V2/Novedades/NovedadesDialog.vue',
        ['aria-label="スライド"', 'aria-label="1枚目へ移動"', '承知いたしました'],
        ['aria-label="Diapositivas"', 'aria-label="Ir a 1"']],
    ['resources/js/Pages/V2/Auth/Login.vue',
        ['ログイン', '電子カルテにログインします。', 'Googleで続行', 'メールアドレスまたはCURP', 'ログイン状態を保持', 'パスワードをお忘れですか？', '無料で登録'],
        ['Iniciar sesión', 'Entra a tu expediente clínico.', 'Continuar con Google', 'Recordarme', 'Regístrate gratis']],
    ['resources/js/Pages/V2/Auth/FirstPasswordChange.vue',
        ['ご自身のパスワードを作成してください', '新しいパスワード', '保存してポータルに入る', '担当医にも表示されません。'],
        ['Crea tu contraseña personal', 'Nueva contraseña', 'Guardar y entrar a mi portal']],
    ['resources/js/Components/V2/Auth/AuthShell.vue',
        ['電子カルテ', '電子カルテを、', '無料で。ずっと。', 'プライバシーポリシー', '利用規約', 'NOM-004 · NOM-024 · LFPDPPP 2025'],
        ['Expediente clínico electrónico', 'gratis. De por vida.', 'Condiciones del servicio']],
]

test('ja: Pages/V2/Dashboard/Widgets/Index.vue envuelve el título y el aviso de «Próximamente»', async () => {
    const codigo = compilar(path.join(RAIZ, 'resources/js/Pages/V2/Dashboard/Widgets/Index.vue'), { llavesDe })
    for (const llave of ['Widgets', 'Proximamente', 'La administracion de widgets del dashboard estara disponible en una proxima actualizacion.']) {
        assert.ok(codigo.includes(`_ctx.__exT("${llave}")`) || codigo.includes(`_ctx.__exT('${llave}')`), `sin envolver «${llave}»`)
    }
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(__exT('Proximamente'), '近日公開')
    __reiniciar()
})

test('ja: Components/V2/ResidenteDrawer.vue envuelve sus textos al compilar y salen en japonés', async () => {
    const codigo = compilar(path.join(RAIZ, 'resources/js/Components/V2/ResidenteDrawer.vue'), { llavesDe })
    for (const llave of ['Borrador de consulta', 'Crear borrador', 'Ligar a consulta', 'Adjuntar al expediente', 'pensando…']) {
        assert.ok(codigo.includes(`_ctx.__exT(" ${llave} ")`) || codigo.includes(`_ctx.__exT("${llave}")`), `sin envolver «${llave}»`)
    }
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(__exT('Borrador de consulta'), '診察の下書き')
    assert.equal(tr('El Residente tuvo un problema.'), 'AIアシスタントで問題が発生しました。', '«Residente» se dice AIアシスタント')
    assert.equal(tr`Paciente #${12}`, '患者 #12')
    __reiniciar()
    assert.equal(tr`Paciente #${12}`, 'Paciente #12', 'en español, idéntico a la plantilla original')
})

test('ja: lineaDeTiempo.js traduce los rótulos de pausa y de años plegados', async () => {
    const { armarRenglones } = await import('../../resources/js/Components/V2/Expediente/lineaDeTiempo.js')
    const ev = [
        { type: 'consultation', id: 2, date: '2026-10-14T10:05:00' },
        { type: 'consultation', id: 1, date: '2026-03-03T12:40:00' },
        { type: 'consultation', id: 0, date: '2024-05-03T12:40:00' },
    ]
    __reiniciar()
    const es = armarRenglones(ev, { anioActual: 2026 })
    assert.deepEqual(es.filter((x) => x.tipo === 'pausa' || x.tipo === 'antes').map((x) => x.texto), ['7 meses sin visitas', '2025 y antes · 1 evento'])
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    const ja = armarRenglones(ev, { anioActual: 2026 })
    assert.deepEqual(ja.filter((x) => x.tipo === 'pausa' || x.tipo === 'antes').map((x) => x.texto), ['7か月来院なし', '2025年以前・1件の記録'])
    assert.deepEqual(ja.map((x) => x.key), es.map((x) => x.key), 'las llaves de los renglones no cambian')
    __reiniciar()
})

for (const [archivo, japones, espanol] of CASOS) {
    test(`ja: ${archivo.replace(/^resources\/js\//, '')}`, async () => {
        const html = await pintarEn('ja', archivo)
        assert.doesNotMatch(html, /^ERROR/, html.slice(0, 300))
        for (const t of japones) assert.ok(html.includes(t), `falta «${t}»`)
        for (const t of espanol) assert.ok(!html.includes(t), `sigue en español «${t}»`)
        assert.doesNotMatch(html, /\{\d+\}/, 'llave cruda con huecos en pantalla')
        assert.doesNotMatch(html, /__exT|_ctx\./, 'nombre de función en pantalla')
    })

    test(`es: ${archivo.replace(/^resources\/js\//, '')} sigue en español`, async () => {
        const html = await pintarEn('es', archivo)
        for (const t of espanol) assert.ok(html.includes(t), `falta «${t}» en español`)
        for (const t of japones) if (/[぀-ヿ一-鿿]/.test(t)) assert.ok(!html.includes(t), `japonés en español: «${t}»`)
    })
}

test('ja: textos del script del tablero de inicio (Dashboard.vue)', async () => {
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    const d = 12
    assert.equal(tr`Llevas ${d} ${d === 1 ? tr('día') : tr('días')} en Exclie.`, 'Exclieをご利用いただいて12日になります。')
    assert.equal(tr`Hay ${d} ${d === 1 ? tr('día') : tr('días')} de historia.`, '12日分の記録があります。')
    assert.equal(tr`${'4'} citas hoy`, '本日の予約4件')
    assert.equal(tr`De los ${'5'} pacientes nuevos del periodo anterior, ` + tr`${'3'} ya ${tr('regresaron')} (${60} %).`,
        '前の期間の新患5人のうち、3人が再来院しました（60%）。')
    __reiniciar()
    fijarIdioma('es')
    assert.equal(tr`Llevas ${d} ${d === 1 ? tr('día') : tr('días')} en Exclie.`, 'Llevas 12 días en Exclie.')
    __reiniciar()
})

// listos en ja/specialties-raiz.js para cuando quien entrega la etiqueta la pase por tr(); en español no cambia nada.
test('ja: nombres del catálogo de especialidades', async () => {
    const fs = await import('node:fs')
    const src = fs.readFileSync(path.join(RAIZ, 'resources/js/Modules/Specialties/catalog.js'), 'utf8')
    assert.match(src, /label: 'Pediatría',/)
    assert.doesNotMatch(src, /\btr\(/)
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(tr('Pediatría'), '小児科')
    assert.equal(tr('Oftalmología'), '眼科')
    assert.equal(tr('Consulta Obstétrica'), '産科の診察')
    assert.equal(tr('Ginecología'), '婦人科')
    fijarIdioma('es')
    assert.equal(tr('Pediatría'), 'Pediatría')
})

// fenotipo_dominante: por eso el arreglo del <script> se queda en español y tr() va solo donde se pinta.
test('ja: FenotipoObesidadBlock traduce la etiqueta al pintarla y guarda la etiqueta en español', async () => {
    const fs = await import('node:fs')
    const src = fs.readFileSync(path.join(RAIZ, 'resources/js/Modules/Specialties/forms/nutrition_bariatric/blocks/FenotipoObesidadBlock.vue'), 'utf8')
    assert.match(src, /label: 'Adiposidad central\/visceral'/)
    assert.match(src, /:label="tr\(f\.label\)"/)
    assert.match(src, /\{\{ tr\(labelByKey\[key\] \|\| key\) \}\}/)
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(tr('Adiposidad central/visceral'), '中心性・内臓脂肪型')
    assert.equal(tr('cintura/RCC/grasa visceral alta'), '腹囲・ウエスト・ヒップ比・内臓脂肪が高値')
    fijarIdioma('es')
    assert.equal(tr('Adiposidad central/visceral'), 'Adiposidad central/visceral')
})

test('en inglés: lo que tiene traducción sale en inglés y lo demás en español', async () => {
    const html = await pintarEn('en', 'resources/js/Layouts/LayoutV2.vue')
    assert.ok(html.includes('Pinned patients'))
    assert.ok(html.includes('Volver a mi cuenta'), 'sin traducción al inglés, queda el español')
    assert.doesNotMatch(html, /\{\d+\}/)
})

test('TrFrase en español pinta lo mismo que la frase escrita a mano; en japonés cambia el orden', async () => {
    const pintarApp = (render) => renderToString(Vue.createSSRApp({ render }))
    const aMano = await pintarApp(() => Vue.h('small', [' Se genera un ', Vue.h('strong', 'candidato'), ' a partir de los datos. ']))
    const frase = () => Vue.h('small', [Vue.h(TrFrase, { texto: ' Se genera un {0} a partir de los datos. ' }, { 0: () => [Vue.h('strong', tr('candidato'))] })])
    __reiniciar()
    assert.equal((await pintarApp(frase)).replace(/<!--\[-->|<!--\]-->/g, ''), aMano)
    fijarIdioma('ja')
    agregarDiccionario('ja', { 'Se genera un {0} a partir de los datos.': 'データから{0}を作成します。', candidato: '候補' })
    // El espacio del principio se conserva; el del final no, porque va después de 。 (regla de espacios).
    assert.equal((await pintarApp(frase)).replace(/<!--\[-->|<!--\]-->/g, ''), '<small> データから<strong>候補</strong>を作成します。</small>')
    __reiniciar()
})

test('complemento de Vite: cambia _ctx.__exT por la función importada y registra el área', async () => {
    const { plugin, cargar } = textosInterfaz({ raiz: RAIZ })
    plugin.configResolved({ root: RAIZ })
    await cargar()
    const id = path.join(RAIZ, 'resources/js/Pages/V2/Patients/Index.vue')
    const r = plugin.transform('const a = _ctx.__exT("Guardar"); const b = _ctx.__exT`x ${1}`;', id)
    assert.match(r.code, /^import \{ __exT, __exArea \} from "@\/i18n\/interfaz\/index\.js";__exArea\("pages-patients"\);/)
    assert.doesNotMatch(r.code, /_ctx\.__exT/)
    assert.match(r.code, /const a = __exT\("Guardar"\); const b = __exT`x \$\{1\}`;/)
    // Un área sin diccionario y sin textos envueltos: no se toca. El ejemplo es un área inventada, que nunca tendrá
    // diccionario (antes eran Dashboard.vue, MemoryGame.vue y TrendChart.vue, y la prueba se rompía cada vez que su área
    // entraba). El complemento solo mira la ruta: el archivo no tiene que existir.
    assert.equal(plugin.transform('export default 1', path.join(RAIZ, 'resources/js/Components/V2/AreaDePruebaSinDiccionario/Ejemplo.vue')), null)
    // Los bloques de estilo y los archivos excluidos tampoco.
    assert.equal(plugin.transform('_ctx.__exT("x")', `${id}?vue&type=style&index=0&lang.css`), null)
    assert.equal(plugin.transform('_ctx.__exT("x")', path.join(RAIZ, 'resources/js/Pages/V2/Settings/Index.vue')), null)
    // Con <script setup lang="ts"> el script con la plantilla llega como submódulo: también se reemplaza.
    const ts = plugin.transform('_ctx.__exT("x")', `${id}?vue&type=script&setup=true&lang.ts`)
    assert.match(ts.code, /^import \{ __exT \} from/)
    // Si algo quedara sin reemplazar, la compilación se detiene.
    let error = null
    plugin.renderChunk.call({ error: (m) => { error = m } }, 'x(e.__exT("a"))', { fileName: 'assets/x.js' })
    assert.match(String(error), /quedó un «\.__exT» sin reemplazar/)
})

// arma y firma el servidor no pasa por aquí.
test('ja: firma con e.firma (Components/V2/Signing): mensajes del script', async () => {
    const fs = await import('node:fs')
    const leer = (r) => fs.readFileSync(path.join(RAIZ, r), 'utf8')
    assert.match(leer('resources/js/Components/V2/Signing/NarrativeDocumentDialog.vue'), /constancia: \{ title: tr\('Constancia médica'\), result: tr\('Constancia firmada'\) \}/)
    assert.match(leer('resources/js/Components/V2/Signing/SignDocumentButton.vue'), /firstError\(e, tr\('No se pudo firmar el documento\.'\)\)/)
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(tr('Constancia médica'), '診断書')
    assert.equal(tr('Referencia firmada'), '署名済みの紹介・逆紹介')
    assert.equal(tr('No se pudo firmar el documento.'), '文書に署名できませんでした。')
    assert.equal(tr('No se pudieron cargar los documentos firmados.'), '署名済みの文書を読み込めませんでした。')
    assert.equal(tr('Referencia'), 'Referencia', '«Referencia» tiene dos sentidos y se queda en español')
    __reiniciar()
    assert.equal(tr('Constancia médica'), 'Constancia médica')
})

test('ja: informe para aseguradora (Components/V2/Insurance): avisos del script y lo que no se traduce', async () => {
    const fs = await import('node:fs')
    const fuente = fs.readFileSync(path.join(RAIZ, 'resources/js/Components/V2/Insurance/InsuranceReportDialog.vue'), 'utf8')
    // El valor que se manda al servidor no cambia; las abreviaturas de las fichas se quedan como estaban.
    assert.match(fuente, /\{ value: 'auto', title: tr\('Según el formato'\) \}/)
    assert.match(fuente, /\{ key: 'exploracion', label: 'EF', title: tr\('Exploración física'\) \}/)
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(tr('La consulta principal no tiene signos vitales.'), 'メインの診察にバイタルサインがありません。')
    assert.equal(tr('Sin código'), 'コードなし')
    assert.equal(tr('CIE-10'), 'ICD-10')
    assert.equal(tr('No se pudo generar el informe.'), '報告書を作成できませんでした。')
    __reiniciar()
    assert.equal(tr('Sin código'), 'Sin código')
})

test('ja: aceptación de documentos: los textos que ahora elige el script (paciente o médico)', () => {
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(tr('Antes de empezar'), 'ご利用の前に')
    assert.equal(tr('He leído y acepto el aviso de privacidad y las condiciones del servicio.'), 'プライバシーポリシーと利用規約を読み、承諾します。')
    __reiniciar()
    assert.equal(tr('Antes de empezar'), 'Antes de empezar')
})

test('ja: psicología, Studio, tareas y archivos: textos del script; el mensaje de WhatsApp al paciente sigue en español', async () => {
    const fs = await import('node:fs')
    const leer = (r) => fs.readFileSync(path.join(RAIZ, r), 'utf8')
    // El mensaje que se manda al paciente no pasa por tr(): va en su idioma.
    assert.match(leer('resources/js/Pages/V2/Jobs/Show.vue'), /const text = `Hola \$\{nombre\}, te comparto tu plan nutricional` \+/)
    assert.match(leer('resources/js/Pages/V2/Psychology/Create.vue'), /label: tr\('Subjetivo'\), hint: tr\('Motivo de consulta, Padecimiento actual'\)/)
    assert.match(leer('resources/js/Pages/V2/Psychology/Create.vue'), /label: trEn\('soap'\)\('Objetivo'\)/)
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(tr('S - Subjetivo'), 'S：主観的情報')
    assert.equal(tr('Plan Nutricional Semanal'), '週間食事プラン')
    assert.equal(tr`Si aprobamos, se cobra ${'50'} USD + créditos consumidos. Tu plantilla queda activa.`, '承認後、50 USDと消費したクレジットが請求され、テンプレートが有効になります。')
    assert.equal(tr`¿Eliminar "${'informe.pdf'}"?`, '「informe.pdf」を削除しますか？')
    assert.equal(tr('Archivo subido'), 'ファイルをアップロードしました')
    __reiniciar()
    assert.equal(tr`Si aprobamos, se cobra ${'50'} USD + créditos consumidos. Tu plantilla queda activa.`, 'Si aprobamos, se cobra 50 USD + créditos consumidos. Tu plantilla queda activa.')
})

test('ja: créditos de IA y pago: etiquetas traducidas, formatos de dinero y textos guardados sin cambios', async () => {
    const fs = await import('node:fs')
    const leer = (r) => fs.readFileSync(path.join(RAIZ, r), 'utf8')
    // El formato de moneda no cambia: sigue en es-MX y MXN.
    assert.match(leer('resources/js/Pages/V2/AiCredits/Recharge.vue'), /new Intl\.NumberFormat\('es-MX', \{ style: 'currency', currency: 'MXN' \}\)/)
    assert.match(leer('resources/js/Components/Payments/PaymentButton.vue'), /new Intl\.NumberFormat\('es-MX', \{\n\s+style: 'currency',\n\s+currency: 'MXN',/)
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(tr`Te quedan ${120} cr\u00e9ditos. Recarga pronto para no interrumpir tu flujo de trabajo.`, '残りは120クレジットです。作業が中断されないよう、早めにチャージしてください。')
    assert.equal(tr`${'Paquete básico'} — ${'5,000'} créditos`, 'Paquete básico — 5,000クレジット')
    assert.equal(tr`${'1,200'} peticiones \u00b7 ${'35,000'} tokens`, '1,200件のリクエスト · 35,000トークン', 'sube a comun.js con la misma traducción')
    // PaymentButton reemplaza «{amount}» en la traducción igual que en español.
    const exito = __exT('Tu compra de {amount} se procesó correctamente. Los créditos ya están en tu saldo.')
    assert.equal(exito.replace('{amount}', '$500.00'), '$500.00のご購入が完了しました。クレジットは残高に反映済みです。')
    assert.equal(tr('Error al inicializar el pago'), '決済を開始できませんでした')
    __reiniciar()
    assert.equal(tr`Te quedan ${120} cr\u00e9ditos. Considera recargar para evitar interrupciones.`, 'Te quedan 120 créditos. Considera recargar para evitar interrupciones.')
})

// omisión; lo que pasa cada pantalla llega igual.
test('ja: useConfirmDialog traduce sus textos por omisión y respeta los que pasa quien llama', async () => {
    const { useConfirmDialog } = await import('../../resources/js/composables/useConfirmDialog.js')
    const d = useConfirmDialog()
    __reiniciar()
    d.confirmDelete('Archivo de prueba')
    assert.equal(d.title.value, 'Confirmar eliminación')
    assert.equal(d.message.value, '¿Estás seguro de eliminar "Archivo de prueba"?')
    assert.equal(d.confirmText.value, 'Sí, eliminar')
    d.handleCancel()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    d.confirmDelete('Archivo de prueba')
    assert.equal(d.title.value, '削除の確認')
    assert.equal(d.message.value, '「Archivo de prueba」を削除してもよろしいですか？')
    assert.equal(d.confirmText.value, 'はい、削除します')
    assert.equal(d.cancelText.value, 'キャンセル')
    d.handleCancel()
    d.confirm({ title: 'Título propio', message: 'Mensaje propio', confirmText: 'Seguir' })
    assert.equal(d.title.value, 'Título propio', 'lo que pasa la pantalla no pasa por tr()')
    assert.equal(d.message.value, 'Mensaje propio')
    assert.equal(d.confirmText.value, 'Seguir')
    d.handleCancel()
    __reiniciar()
})

test('ja: useConsultationSaveErrors traduce al entregar el motivo y deja la lista en español', async () => {
    const fs = await import('node:fs')
    const fuente = fs.readFileSync(path.join(RAIZ, 'resources/js/composables/useConsultationSaveErrors.js'), 'utf8')
    assert.match(fuente, /if \(STATUS_MESSAGES\[status\]\) return tr\(STATUS_MESSAGES\[status\]\)/)
    assert.match(fuente, /403: 'No tienes permiso para guardar esta consulta\.',/, 'la lista se arma al cargar el módulo, sin tr()')
    await import('../../resources/js/composables/useConsultationSaveErrors.js')
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(tr('No tienes permiso para guardar esta consulta.'), 'この診察を保存する権限がありません。')
    assert.equal(tr`El servidor rechazó el guardado (error ${tr('sin código')}). Lo capturado sigue en pantalla.`, 'サーバーが保存を受け付けませんでした（エラーコードなし）。入力した内容は画面に残っています。')
    assert.equal(tr`El servidor no pudo guardar la consulta (error ${502}). Lo capturado sigue en pantalla: vuelve a intentarlo y, si se repite, avisa a soporte.`, 'サーバーで診察を保存できませんでした（エラー502）。入力した内容は画面に残っています。もう一度お試しください。繰り返す場合はサポートにご連絡ください。')
    __reiniciar()
    assert.equal(tr`El servidor rechazó el guardado (error ${tr('sin código')}). Lo capturado sigue en pantalla.`, 'El servidor rechazó el guardado (error sin código). Lo capturado sigue en pantalla.')
})

test('ja: juegos: lo que se dibuja en el lienzo y los nombres de la sala se traducen; el id que se guarda no', async () => {
    const fs = await import('node:fs')
    const leer = (r) => fs.readFileSync(path.join(RAIZ, r), 'utf8')
    const sala = leer('resources/js/Components/V2/Games/GameRoom.vue')
    assert.match(sala, /\{\{ tr\(game\.name\) \}\}/, 'GameRoom se carga tarde: se traduce en la plantilla')
    assert.match(sala, /id: 'memoria',\n\s+name: 'Memoria',/, 'la lista y el id quedan como estaban')
    assert.match(leer('resources/js/Components/V2/Games/BlocksGame.vue'), /ctx\.fillText\(tr`Puntos: \$\{score\.value\}`/)
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(tr('Memoria'), '神経衰弱')
    assert.equal(tr`Nivel: ${3}  |  Lineas: ${12}`, 'レベル：3 | ライン：12')
    assert.equal(tr('Presiona P para continuar'), 'Pキーで再開')
    __reiniciar()
    assert.equal(tr`Nivel: ${3}  |  Lineas: ${12}`, 'Nivel: 3  |  Lineas: 12', 'en español, idéntico a la plantilla original')
})

// manda, 'medico' o 'paciente', no) y los pasos del alta inicial van en un arreglo de la plantilla.
test('ja: acceso: perfiles del registro y pasos del alta inicial', async () => {
    const fs = await import('node:fs')
    const leer = (r) => fs.readFileSync(path.join(RAIZ, r), 'utf8')
    for (const r of ['resources/js/Pages/V2/Auth/Register.vue', 'resources/js/Pages/V2/Auth/GoogleRegister.vue']) {
        const fuente = leer(r)
        assert.match(fuente, /value: 'medico',[\s\S]*?title: tr\('Soy médico'\)/, r)
        assert.match(fuente, /value: 'paciente',[\s\S]*?title: tr\('Soy paciente'\)/, r)
    }
    assert.match(leer('resources/js/Pages/V2/Auth/Onboarding.vue'), /:items="\[tr\('Contacto'\), tr\('Profesión'\), tr\('Confirmar'\)\]"/)
    __reiniciar()
    fijarIdioma('ja')
    for (const [lang, areas] of Object.entries(porIdioma)) for (const dic of Object.values(areas)) agregarDiccionario(lang, dic)
    assert.equal(tr('Soy médico'), '医師として利用')
    assert.equal(tr('Tu expediente personal, tus consultas, recetas y estudios.'), 'ご自身のカルテ、診察、処方箋、検査。')
    assert.equal(tr('Profesión'), '専門情報')
    __reiniciar()
    assert.equal(tr('Soy médico'), 'Soy médico')
})

