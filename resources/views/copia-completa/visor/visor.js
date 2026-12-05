/*
 * Visor de la copia del expediente de Exclie. Funciona sin conexión y sin servidor: se abre `index.html` desde la
 * carpeta extraída. Los datos llegan por <script> (visor/indice.js y pacientes/<carpeta>/expediente.js) porque los
 * navegadores no dejan leer archivos locales con fetch. Nunca inserta HTML de los datos sin limpiarlo: el texto con
 * formato de las notas pasa por una lista blanca de etiquetas y sin atributos.
 */
(function () {
  'use strict';

  var estado = { indice: null, pacientes: {}, actual: null, pestana: 'resumen', pendiente: null };

  // ── utilidades ───────────────────────────────────────────────────────────────────────────────────────────
  function $(id) { return document.getElementById(id); }

  function el(tag, props, hijos) {
    var n = document.createElement(tag);
    if (props) {
      Object.keys(props).forEach(function (k) {
        if (k === 'texto') { n.textContent = props[k]; }
        else if (k === 'clase') { n.className = props[k]; }
        else if (k === 'onclick') { n.addEventListener('click', props[k]); }
        else if (props[k] !== null && props[k] !== undefined && props[k] !== false) { n.setAttribute(k, props[k]); }
      });
    }
    (hijos || []).forEach(function (h) { if (h !== null && h !== undefined && h !== false) { n.appendChild(typeof h === 'string' ? document.createTextNode(h) : h); } });
    return n;
  }

  function vacio(v) { return v === null || v === undefined || v === '' || (Array.isArray(v) && v.length === 0); }

  function texto(v) {
    if (vacio(v)) { return '—'; }
    if (v === true) { return 'Sí'; }
    if (v === false) { return 'No'; }
    if (typeof v === 'object') { return JSON.stringify(v); }
    return String(v);
  }

  var MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
  function fecha(v, conHora) {
    if (vacio(v)) { return '—'; }
    var m = String(v).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    if (!m) { return String(v); }
    var s = parseInt(m[3], 10) + ' ' + MESES[parseInt(m[2], 10) - 1] + ' ' + m[1];
    return conHora && m[4] ? s + ' · ' + m[4] + ':' + m[5] : s;
  }

  function edad(nacimiento) {
    var m = String(nacimiento || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!m) { return null; }
    var hoy = new Date();
    var a = hoy.getFullYear() - parseInt(m[1], 10);
    if (hoy.getMonth() + 1 < parseInt(m[2], 10) || (hoy.getMonth() + 1 === parseInt(m[2], 10) && hoy.getDate() < parseInt(m[3], 10))) { a--; }
    return a >= 0 ? a : null;
  }

  function bytes(b) {
    if (!b) { return ''; }
    if (b >= 1073741824) { return (b / 1073741824).toFixed(1) + ' GB'; }
    if (b >= 1048576) { return (b / 1048576).toFixed(1) + ' MB'; }
    return Math.max(1, Math.ceil(b / 1024)) + ' KB';
  }

  function normal(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }

  function etiqueta(clave) { return String(clave).replace(/_/g, ' ').replace(/^./, function (c) { return c.toUpperCase(); }); }

  // Texto con formato (notas del editor): solo estas etiquetas, sin ningún atributo. Lo demás se desenvuelve o se tira.
  var PERMITIDAS = { P: 1, BR: 1, B: 1, STRONG: 1, I: 1, EM: 1, U: 1, UL: 1, OL: 1, LI: 1, H1: 1, H2: 1, H3: 1, H4: 1, H5: 1, H6: 1,
    TABLE: 1, THEAD: 1, TBODY: 1, TR: 1, TD: 1, TH: 1, SPAN: 1, DIV: 1, BLOCKQUOTE: 1, SUB: 1, SUP: 1, HR: 1, PRE: 1, CODE: 1, SMALL: 1 };
  var TIRAR = { SCRIPT: 1, STYLE: 1, IFRAME: 1, OBJECT: 1, EMBED: 1, LINK: 1, META: 1, TEMPLATE: 1, SVG: 1, MATH: 1, FORM: 1,
    INPUT: 1, BUTTON: 1, TEXTAREA: 1, SELECT: 1, NOSCRIPT: 1, IMG: 1, VIDEO: 1, AUDIO: 1, SOURCE: 1, BASE: 1, FRAME: 1, FRAMESET: 1 };

  function limpiarNodo(origen, destino) {
    Array.prototype.forEach.call(origen.childNodes, function (n) {
      if (n.nodeType === 3) { destino.appendChild(document.createTextNode(n.nodeValue)); return; }
      if (n.nodeType !== 1) { return; }
      var tag = n.tagName.toUpperCase();
      if (TIRAR[tag]) { return; }
      if (PERMITIDAS[tag]) {
        var copia = document.createElement(tag.toLowerCase());
        limpiarNodo(n, copia);
        destino.appendChild(copia);
      } else {
        limpiarNodo(n, destino);
      }
    });
  }

  function htmlSeguro(valor) {
    var caja = el('div', { clase: 'texto-rico' });
    if (vacio(valor)) { return caja; }
    var s = String(valor);
    if (!/[<&]/.test(s)) { caja.style.whiteSpace = 'pre-wrap'; caja.textContent = s; return caja; }
    var doc = new DOMParser().parseFromString(s, 'text/html');
    limpiarNodo(doc.body, caja);
    return caja;
  }

  function enlaceArchivo(ref, rotulo) {
    if (!ref) { return null; }
    if (!ref.disponible || !ref.ruta) {
      return el('span', { clase: 'falta', texto: (rotulo || ref.nombre_original || 'Archivo') + ' (no disponible: ' + (ref.motivo || 'falta') + ')' });
    }
    // Imágenes, PDF, audio, video y texto se abren en otra pestaña; todo lo demás (incluidos los `.bin`, que son los
    // tipos activos neutralizados) se descarga: nunca se abre un adjunto como página dentro del visor.
    var ext = String(ref.ruta).split('.').pop().toLowerCase();
    var verEnNavegador = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'mp4', 'webm', 'mov', 'm4v', 'mp3', 'm4a', 'ogg', 'wav', 'txt'].indexOf(ext) !== -1;
    return el('a', { href: ref.ruta, target: verEnNavegador ? '_blank' : null, download: verEnNavegador ? null : '', rel: 'noopener noreferrer',
      texto: (rotulo || ref.nombre_original || ref.ruta.split('/').pop()) + (ref.bytes ? ' · ' + bytes(ref.bytes) : '') + (verEnNavegador ? '' : ' (descargar)') });
  }

  function lista(items, render) {
    if (!items || !items.length) { return el('p', { clase: 'meta', texto: 'Sin registros.' }); }
    return el('ul', { clase: 'simple' }, items.map(function (i) { return el('li', null, [render(i)]); }));
  }

  // ── índice y lista de pacientes ──────────────────────────────────────────────────────────────────────────
  function pintarIndice() {
    var d = estado.indice;
    $('aviso-extraer').hidden = true;
    var t = d.totales || {};
    $('barra-datos').textContent = [d.usuario, d.establecimiento, 'generada el ' + fecha(d.generado_en, true), (t.pacientes || 0) + ' pacientes',
      d.partes > 1 ? 'parte ' + d.parte + ' de ' + d.partes : null].filter(Boolean).join(' · ');
    pintarLista('');
    var m = String(location.hash).match(/p=([0-9]+)/);
    if (m) { abrir(m[1]); }
  }

  function pintarLista(filtro) {
    var ul = $('lista');
    ul.textContent = '';
    var f = normal(filtro);
    var pacientes = (estado.indice.pacientes || []).filter(function (p) { return !f || normal(p.nombre + ' ' + (p.curp || '')).indexOf(f) !== -1; });
    $('contador').textContent = pacientes.length + ' de ' + (estado.indice.pacientes || []).length + ' pacientes';
    pacientes.forEach(function (p) {
      var b = el('button', { type: 'button', 'aria-current': estado.actual === p.carpeta ? 'true' : 'false', onclick: function () { location.hash = 'p=' + p.carpeta; } }, [
        p.nombre || 'Paciente sin nombre',
        el('small', { texto: [p.nacimiento ? fecha(p.nacimiento) : null, (p.consultas || 0) + ' consultas', p.ultima_consulta ? 'última ' + fecha(p.ultima_consulta) : null].filter(Boolean).join(' · ') }),
      ]);
      ul.appendChild(el('li', null, [b]));
    });
  }

  function abrir(carpeta) {
    if (!/^[0-9]+$/.test(carpeta)) { return; }
    estado.actual = carpeta;
    pintarLista($('buscar').value);
    document.body.classList.add('con-paciente');
    if (estado.pacientes[carpeta]) { pintarPaciente(); return; }
    estado.pendiente = carpeta;
    var cont = $('paciente');
    cont.hidden = false;
    $('bienvenida').hidden = true;
    cont.textContent = '';
    cont.appendChild(el('p', { clase: 'meta', texto: 'Abriendo expediente…' }));
    var s = document.createElement('script');
    s.src = 'pacientes/' + carpeta + '/expediente.js';
    s.onerror = function () { cont.textContent = ''; cont.appendChild(el('p', { clase: 'aviso', texto: 'No se encontró el expediente de esta carpeta. Revisa que la copia esté completa.' })); };
    document.body.appendChild(s);
  }

  // ── expediente de un paciente ────────────────────────────────────────────────────────────────────────────
  var PESTANAS = [
    ['resumen', 'Resumen'], ['consultas', 'Consultas'], ['resultados', 'Resultados'], ['documentos', 'Documentos emitidos'],
    ['archivos', 'Archivos'], ['agenda', 'Citas y recibos'], ['bitacora', 'Bitácora'], ['todo', 'Todo el expediente'],
  ];

  function pintarPaciente() {
    var d = estado.pacientes[estado.actual];
    if (!d) { return; }
    var p = d.paciente || {};
    var cont = $('paciente');
    cont.textContent = '';
    cont.hidden = false;
    $('bienvenida').hidden = true;

    var nombre = [p.first_name, p.paternal_last_name, p.maternal_last_name].filter(Boolean).join(' ') || 'Paciente sin nombre';
    var anios = edad(p.birth_date);
    cont.appendChild(el('button', { type: 'button', clase: 'boton-sec volver', onclick: function () { document.body.classList.remove('con-paciente'); history.replaceState(null, '', '#'); estado.actual = null; $('paciente').hidden = true; $('bienvenida').hidden = false; pintarLista($('buscar').value); } }, ['‹ Pacientes']));
    cont.appendChild(el('div', { clase: 'cabeza' }, [
      el('span', { clase: 'iniciales', texto: nombre.split(' ').slice(0, 2).map(function (x) { return x.charAt(0); }).join('').toUpperCase() }),
      el('div', null, [
        el('h1', { texto: nombre }),
        el('p', { texto: [p.birth_date ? fecha(p.birth_date) : null, anios !== null ? anios + ' años' : null, p.sex === 'F' ? 'Mujer' : (p.sex === 'M' ? 'Hombre' : p.sex), p.curp, p.mobile_phone].filter(Boolean).join(' · ') }),
      ]),
    ]));

    var hc = d.historia_clinica || {};
    var chips = el('div', { clase: 'chips' });
    (hc.alergias || []).filter(function (a) { return a.is_active !== 0 && a.is_active !== false; }).forEach(function (a) {
      chips.appendChild(el('span', { clase: 'chip alerta', texto: 'Alergia: ' + (a.allergen || 'sin especificar') + (a.severity ? ' (' + a.severity + ')' : '') }));
    });
    if (p.no_known_allergies) { chips.appendChild(el('span', { clase: 'chip', texto: 'Niega alergias' })); }
    if (p.blood_type) { chips.appendChild(el('span', { clase: 'chip', texto: 'Sangre ' + p.blood_type })); }
    cont.appendChild(chips);

    var conteos = {
      consultas: (d.consultas || []).length, resultados: (d.resultados || []).length,
      documentos: (d.documentos_emitidos || []).length, archivos: (d.archivos || []).length,
    };
    var barra = el('div', { clase: 'pestanas', role: 'tablist' });
    PESTANAS.forEach(function (t) {
      barra.appendChild(el('button', { type: 'button', clase: 'pestana', role: 'tab', 'aria-selected': estado.pestana === t[0] ? 'true' : 'false',
        onclick: function () { estado.pestana = t[0]; pintarPaciente(); } }, [t[1] + (conteos[t[0]] !== undefined ? ' · ' + conteos[t[0]] : '')]));
    });
    cont.appendChild(barra);

    var panel = el('div', { 'data-panel': estado.pestana });
    ({ resumen: panelResumen, consultas: panelConsultas, resultados: panelResultados, documentos: panelDocumentos,
      archivos: panelArchivos, agenda: panelAgenda, bitacora: panelBitacora, todo: panelTodo })[estado.pestana](d, panel);
    cont.appendChild(panel);
  }

  function tarjeta(titulo, hijos, meta) {
    return el('div', { clase: 'tarjeta' }, [el('h2', { texto: titulo }), meta ? el('p', { clase: 'meta', texto: meta }) : null].concat(hijos));
  }

  function panelResumen(d, panel) {
    var hc = d.historia_clinica || {};
    panel.appendChild(tarjeta('Alergias', [lista(hc.alergias, function (a) { return (a.allergen || '—') + (a.severity ? ' · ' + a.severity : '') + (a.reaction_description ? ' · ' + a.reaction_description : ''); })]));
    panel.appendChild(tarjeta('Antecedentes', [lista(hc.antecedentes, function (a) { return etiqueta(a.antecedent_type || 'antecedente') + ': ' + (a.is_denied ? 'Niega' : texto(a.description)); })]));
    panel.appendChild(tarjeta('Medicamentos', [lista(hc.medicamentos, function (m) { return [m.name, m.strength, m.frequency, m.active === 0 || m.active === false ? '(suspendido)' : null].filter(Boolean).join(' · '); })]));
    panel.appendChild(tarjeta('Vacunas', [lista(hc.vacunas, function (v) { return [v.vaccine_name, v.dose_label, fecha(v.applied_on), v.lot_number ? 'Lote ' + v.lot_number : null, v.manufacturer].filter(Boolean).join(' · '); })]));
    panel.appendChild(tarjeta('Procedimientos', [lista(hc.procedimientos, function (x) { return [x.name, fecha(x.performed_at), x.hospital].filter(Boolean).join(' · '); })]));
    // Aquí solo los campos con dato; «Todo el expediente» muestra también los vacíos.
    var conDato = {};
    Object.keys(d.paciente || {}).forEach(function (k) { if (!vacio(d.paciente[k]) && d.paciente[k] !== 0) { conDato[k] = d.paciente[k]; } });
    panel.appendChild(tarjeta('Datos del paciente', [datos(conDato, 0)]));
  }

  function signos(c) {
    var s = [['Presión', c.bp_systolic && c.bp_diastolic ? c.bp_systolic + '/' + c.bp_diastolic : null], ['Pulso', c.pulse], ['Resp.', c.respiratory_rate],
      ['Temp.', c.temperature_c ? c.temperature_c + ' °C' : null], ['SatO₂', c.oxygen_saturation ? c.oxygen_saturation + ' %' : null],
      ['Glucosa', c.glucose_mg_dl], ['Peso', c.weight_kg ? c.weight_kg + ' kg' : null], ['Talla', c.height_m ? c.height_m + ' m' : null], ['IMC', c.bmi]]
      .filter(function (x) { return !vacio(x[1]); });
    if (!s.length) { return null; }
    return el('div', { clase: 'signos' }, s.map(function (x) { return el('span', { clase: 'signo' }, [el('b', { texto: String(x[1]) }), x[0]]); }));
  }

  var NOTAS = [['reason', 'Motivo de consulta'], ['subjective', 'Subjetivo / interrogatorio'], ['review_of_systems', 'Interrogatorio por aparatos y sistemas'],
    ['objective', 'Objetivo'], ['physical_exam', 'Exploración física'], ['assessment', 'Análisis'], ['plan', 'Plan'], ['extra_notes', 'Notas'],
    ['legacy_html_raw', 'Nota del sistema anterior']];

  function panelConsultas(d, panel) {
    var cs = (d.consultas || []).slice().sort(function (a, b) { return String(b.consulted_at || '').localeCompare(String(a.consulted_at || '')); });
    if (!cs.length) { panel.appendChild(el('p', { clase: 'meta', texto: 'Sin consultas en esta copia.' })); return; }
    cs.forEach(function (c) {
      var hijos = [signos(c)];
      NOTAS.forEach(function (n) {
        if (vacio(c[n[0]])) { return; }
        hijos.push(el('h3', { texto: n[1] }));
        hijos.push(typeof c[n[0]] === 'object' ? datos(c[n[0]], 1) : htmlSeguro(c[n[0]]));
      });
      var dx = c.diagnosticos || {};
      var dxs = [].concat((dx.cie10 || []).map(function (x) { return (x.code ? x.code + ' ' : '') + (x.description || ''); }),
        (dx.cie11 || []).map(function (x) { return (x.cie11_code ? x.cie11_code + ' ' : '') + (x.cie11_title || ''); }),
        (dx.personalizados || []).map(function (x) { return x.title; }), (dx.catalogo || []).map(function (x) { return x.catalogo; }));
      if (dxs.length) { hijos.push(el('h3', { texto: 'Diagnósticos' }), lista(dxs, function (x) { return x; })); }
      if ((c.recetas || []).length) { hijos.push(el('h3', { texto: 'Receta' }), lista(c.recetas, function (r) { return [r.medication, r.presentation, r.dosage, r.frequency, r.duration, r.route, r.notes].filter(Boolean).join(' · '); })); }
      if ((c.ordenes || []).length) { hijos.push(el('h3', { texto: 'Órdenes médicas' })); c.ordenes.forEach(function (o) { hijos.push(htmlSeguro(o.content)); }); }
      if ((c.ordenes_de_estudio || []).length) { hijos.push(el('h3', { texto: 'Órdenes de estudio' }), lista(c.ordenes_de_estudio, function (o) { return [o.study_name, o.instructions].filter(Boolean).join(' · '); })); }
      if ((c.vacunas || []).length) { hijos.push(el('h3', { texto: 'Vacunas aplicadas' }), lista(c.vacunas, function (v) { return [v.vaccine_name, v.dose_type, fecha(v.application_date), v.lot_number ? 'Lote ' + v.lot_number : null, v.manufacturer].filter(Boolean).join(' · '); })); }
      (c.nota_quirurgica || []).forEach(function (q) { hijos.push(el('h3', { texto: 'Nota quirúrgica' }), datos(q, 1)); });
      if ((c.notas_aclaratorias || []).length) { hijos.push(el('h3', { texto: 'Notas aclaratorias' })); c.notas_aclaratorias.forEach(function (a) { hijos.push(el('p', { clase: 'meta', texto: fecha(a.created_at, true) }), htmlSeguro(a.content)); }); }
      var adjuntos = [].concat((c.imagenes || []).map(function (i) { return i.archivo; }), (c.informes_aseguradora || []).map(function (r) { return r.pdf; })).filter(Boolean);
      if (adjuntos.length) { hijos.push(el('h3', { texto: 'Imágenes e informes' }), lista(adjuntos, function (a) { return enlaceArchivo(a); })); }
      if ((c.versiones || []).length) {
        hijos.push(el('details', { clase: 'bloque' }, [el('summary', { texto: 'Historial de cambios · ' + c.versiones.length + ' versiones anteriores' }),
          el('div', null, c.versiones.map(function (v) { return el('div', { clase: 'registro' }, [el('p', { clase: 'meta', texto: 'Versión ' + v.version + ' · ' + fecha(v.created_at, true) + (v.edito ? ' · ' + v.edito : '') + (v.edit_reason ? ' · Motivo: ' + v.edit_reason : '') }), datos(v.snapshot || {}, 2)]); }))]));
      }
      var card = tarjeta(fecha(c.consulted_at, true) + (c.reason ? ' · ' + String(c.reason).replace(/<[^>]*>/g, '').slice(0, 90) : ''), hijos,
        [c.medico && c.medico.nombre ? c.medico.nombre + (c.medico.cedula ? ' (cédula ' + c.medico.cedula + ')' : '') : null, c.elaboro ? 'Elaboró: ' + c.elaboro : null, c.visit_kind].filter(Boolean).join(' · '));
      var imprimir = el('button', { type: 'button', clase: 'boton-sec solo-pantalla', onclick: function () {
        card.classList.add('a-imprimir'); document.body.classList.add('imprimir-una'); window.print();
        setTimeout(function () { card.classList.remove('a-imprimir'); document.body.classList.remove('imprimir-una'); }, 500);
      } }, ['Imprimir esta consulta']);
      card.appendChild(imprimir);
      panel.appendChild(card);
    });
  }

  function panelResultados(d, panel) {
    var rs = d.resultados || [];
    if (!rs.length) { panel.appendChild(el('p', { clase: 'meta', texto: 'Sin resultados en esta copia.' })); return; }
    var tabla = el('table', { clase: 'tabla' }, [el('thead', null, [el('tr', null, ['Fecha', 'Estudio', 'Valor', 'Archivo'].map(function (h) { return el('th', { texto: h }); }))])]);
    var cuerpo = el('tbody');
    rs.forEach(function (r) {
      var archivos = el('div', null, [enlaceArchivo(r.archivo), enlaceArchivo(r.archivo_sistema_anterior), enlaceArchivo(r.archivo_resumen_ia, 'Resumen de IA')].filter(Boolean).map(function (a) { return el('div', null, [a]); }));
      cuerpo.appendChild(el('tr', null, [
        el('td', { texto: fecha(r.observed_at || r.created_at) }),
        el('td', null, [el('div', { texto: r.title || 'Resultado' }), vacio(r.result_text) ? null : htmlSeguro(r.result_text)]),
        el('td', { texto: [r.numeric_value, r.unit, r.reference_range ? '(ref. ' + r.reference_range + ')' : null].filter(function (x) { return !vacio(x); }).join(' ') || '—' }),
        el('td', null, [archivos]),
      ]));
    });
    tabla.appendChild(cuerpo);
    panel.appendChild(el('div', { clase: 'tarjeta' }, [tabla]));
  }

  function panelDocumentos(d, panel) {
    var ds = d.documentos_emitidos || [];
    if (!ds.length) { panel.appendChild(el('p', { clase: 'meta', texto: 'Sin documentos emitidos en esta copia.' })); return; }
    ds.forEach(function (x) {
      panel.appendChild(tarjeta((x.tipo_legible || 'Documento') + ' · ' + (x.folio_display || ''), [
        el('p', null, [enlaceArchivo(x.pdf, 'Ver PDF')]),
        x.status === 'cancelled' ? el('p', { clase: 'falta', texto: 'Cancelado el ' + fecha(x.cancelled_at, true) + (x.cancellation_reason ? ': ' + x.cancellation_reason : '') }) : null,
        el('p', { clase: 'meta', texto: 'Huella del contenido firmado (SHA-256): ' + (x.content_sha256 || '—') }),
      ], [fecha(x.issued_at, true), x.emisor, x.status === 'cancelled' ? 'Cancelado' : 'Vigente'].filter(Boolean).join(' · ')));
    });
  }

  function panelArchivos(d, panel) {
    var as = d.archivos || [];
    if (!as.length) { panel.appendChild(el('p', { clase: 'meta', texto: 'Este paciente no tiene archivos en la copia.' })); return; }
    var grupos = {};
    as.forEach(function (a) { (grupos[a.categoria || 'otros'] = grupos[a.categoria || 'otros'] || []).push(a); });
    Object.keys(grupos).sort().forEach(function (g) {
      panel.appendChild(tarjeta(etiqueta(g.replace(/-/g, '_')), [lista(grupos[g], function (a) { return enlaceArchivo(a); })], grupos[g].length + ' archivos'));
    });
  }

  function panelAgenda(d, panel) {
    panel.appendChild(tarjeta('Citas', [lista((d.citas || []).slice().sort(function (a, b) { return String(b.start).localeCompare(String(a.start)); }), function (c) {
      return [fecha(c.start, true), c.tipo_de_cita || c.title, c.status, c.medico && c.medico.nombre, c.cancellation_reason ? 'Cancelada: ' + c.cancellation_reason : null].filter(Boolean).join(' · ');
    })]));
    panel.appendChild(tarjeta('Recibos', [lista(d.recibos, function (r) {
      return [r.folio, fecha(r.issued_at), r.total_amount ? '$' + r.total_amount : null, r.payment_method, (r.conceptos || []).map(function (i) { return i.description; }).join(', ')].filter(Boolean).join(' · ');
    })]));
    panel.appendChild(tarjeta('Pagos', [lista(d.pagos, function (p) { return [fecha(p.paid_at || p.created_at), p.amount ? '$' + p.amount + ' ' + (p.currency || '') : null, p.status, p.description].filter(Boolean).join(' · '); })]));
  }

  function panelBitacora(d, panel) {
    var b = d.bitacora || {};
    panel.appendChild(tarjeta('Lecturas del expediente', [lista((b.lecturas || []).slice().reverse(), function (l) { return [fecha(l.created_at, true), l.usuario || 'Usuario dado de baja', l.action].filter(Boolean).join(' · '); })]));
    panel.appendChild(tarjeta('Cambios de acceso', [lista(b.cambios_de_acceso, function (l) { return [fecha(l.created_at, true), l.medico, l.action, l.role, l.realizo ? 'por ' + l.realizo : null].filter(Boolean).join(' · '); })]));
    panel.appendChild(tarjeta('Quién tiene acceso', [lista(b.acceso_actual, function (a) { return [a.usuario, a.role, a.access_expires_at ? 'hasta ' + fecha(a.access_expires_at) : null].filter(Boolean).join(' · '); })]));
    panel.appendChild(tarjeta('Registro de cambios', [lista((b.escrituras || []).slice().reverse(), function (l) { return [fecha(l.created_at, true), l.usuario, l.action, l.entity_type + ' ' + l.entity_id].filter(Boolean).join(' · '); })]));
  }

  // Todo el expediente: cada sección del JSON, completa, sin interpretar. Nada queda fuera de la vista.
  function panelTodo(d, panel) {
    panel.appendChild(el('p', { clase: 'meta', texto: 'Cada sección del archivo expediente.json de este paciente, tal como viene. Ábrela para ver todos sus campos.' }));
    Object.keys(d).forEach(function (k) {
      if (['formato', 'version_formato', 'carpeta'].indexOf(k) !== -1) { return; }
      panel.appendChild(bloque(etiqueta(k), d[k], 0));
    });
  }

  function cuenta(v) {
    if (Array.isArray(v)) { return v.length; }
    if (v && typeof v === 'object') { return Object.keys(v).length; }
    return null;
  }

  function bloque(titulo, valor, nivel) {
    var n = cuenta(valor);
    var det = el('details', { clase: 'bloque' }, [el('summary', { texto: titulo + (n !== null ? ' · ' + n : '') })]);
    var cuerpo = el('div');
    det.appendChild(cuerpo);
    det.addEventListener('toggle', function () {
      if (det.open && !cuerpo.childNodes.length) { cuerpo.appendChild(datos(valor, nivel + 1)); }
    });
    return det;
  }

  function datos(valor, nivel) {
    if (Array.isArray(valor)) {
      if (!valor.length) { return el('p', { clase: 'meta', texto: 'Sin registros.' }); }
      if (valor.every(function (v) { return v === null || typeof v !== 'object'; })) { return el('p', { texto: valor.map(texto).join(', ') }); }
      return el('div', null, valor.map(function (v, i) { return el('div', { clase: 'registro' }, [el('p', { clase: 'meta', texto: 'Registro ' + (i + 1) }), datos(v, nivel + 1)]); }));
    }
    if (valor && typeof valor === 'object') {
      if (valor.ruta !== undefined && valor.disponible !== undefined) { return enlaceArchivo(valor); }
      if (nivel > 5) { return el('pre', { clase: 'json', texto: JSON.stringify(valor, null, 2) }); }
      var dl = el('dl', { clase: 'datos' });
      Object.keys(valor).forEach(function (k) {
        var v = valor[k];
        dl.appendChild(el('dt', { texto: etiqueta(k) }));
        var dd = el('dd');
        if (v && typeof v === 'object') { dd.appendChild(cuenta(v) ? bloque(etiqueta(k), v, nivel) : document.createTextNode('—')); }
        else { dd.textContent = texto(v); }
        dl.appendChild(dd);
      });
      return dl;
    }
    return el('p', { texto: texto(valor) });
  }

  // ── arranque ─────────────────────────────────────────────────────────────────────────────────────────────
  window.ExclieCopia = {
    indice: function (datosIndice) { estado.indice = datosIndice; if (document.readyState !== 'loading') { pintarIndice(); } else { document.addEventListener('DOMContentLoaded', pintarIndice); } },
    cargar: function (carpeta, expediente) {
      estado.pacientes[carpeta] = expediente;
      if (estado.pendiente === carpeta) { estado.pendiente = null; estado.pestana = 'resumen'; pintarPaciente(); }
    },
  };

  window.addEventListener('hashchange', function () {
    var m = String(location.hash).match(/p=([0-9]+)/);
    if (m && m[1] !== estado.actual && estado.indice) { estado.pestana = 'resumen'; abrir(m[1]); }
  });
  document.addEventListener('DOMContentLoaded', function () {
    $('buscar').addEventListener('input', function (e) { if (estado.indice) { pintarLista(e.target.value); } });
    $('boton-imprimir').addEventListener('click', function () { window.print(); });
  });
  window.addEventListener('load', function () { if (!estado.indice) { $('aviso-extraer').hidden = false; } });
})();
