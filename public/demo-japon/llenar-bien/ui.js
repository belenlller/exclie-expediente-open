// The page around core.js. Nothing is stored and nothing is sent: tries live in memory and disappear with the page.
// core.js is loaded with the same `?v=` as this file, so a browser never mixes two versions.
const { Entry, ROLES, CONTRAST_ML, birthOptions, better } = await import(`./core.js${new URL(import.meta.url).search}`);

const root = document.querySelector('[data-llenar-bien]');
if (root) {
  const T = JSON.parse(root.dataset.texts), CASES = JSON.parse(root.dataset.cases), LANG = document.documentElement.lang;
  const stage = root.querySelector('[data-stage]');
  const mine = { role: 'tech', compare: true, noOrder: false, tries: { tech: 0, doctor: 0 }, last: { tech: {}, doctor: {} }, best: { tech: {}, doctor: {} } };

  const say = (text, values = {}) => text.replace(/\{(\w+)\}/g, (_, k) => values[k] ?? '');
  /** `condition && element` leaves false or undefined behind, and the browser would write it as a word. */
  const present = (children) => children.flat().filter((c) => c !== null && c !== undefined && c !== false);
  /** Small element maker. Text always goes in as text, never as HTML. */
  function h(tag, props = {}, ...children) {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(props)) {
      if (v === undefined || v === false || v === null) continue;
      if (k.startsWith('on')) el.addEventListener(k.slice(2), v); else el.setAttribute(k, v === true ? '' : v);
    }
    el.append(...present(children));
    return el;
  }
  const button = (text, onclick, kind = 'boton', props = {}) => h('button', { type: 'button', class: kind, onclick, ...props }, text);
  const tick = () => h('span', { class: 'lb-ok', 'aria-hidden': 'true' });

  const localised = (values) => Object.fromEntries(Object.entries(values).map(([k, v]) => [k, typeof v === 'object' ? v[LANG] : v]));
  const date = (iso) => (LANG === 'ja' ? iso.replaceAll('-', '/') : iso);
  const shown = (id, v) => (v === '' ? '' : T.opcion[v] && (v === 'unknown' || Object.values(ROLES).some((r) => r.fields[id]?.options)) ? T.opcion[v] : id === 'birth' && /^\d{4}-\d\d-\d\d$/.test(v) ? date(v) : v);
  const time = (s) => (s < 60 ? say(T.segundos, { n: Math.round(s) }) : say(T.minutos, { m: Math.floor(s / 60), s: Math.round(s % 60) }));
  const list = (items) => items.join(LANG === 'ja' ? '、' : ', ');

  const SHEET = {
    tech: { wristband: ['name', 'birth', 'number'], slip: ['exam', 'side', 'doctor'], screen: ['start', 'dose'], notes: ['contrast', 'reaction'] },
    doctor: { talk: ['name', 'birth', 'reason', 'evolution', 'allergies'], devices: ['pressure', 'temperature'], visit: ['diagnosis', 'lungs', 'abdomen', 'next', 'plan'] },
  };

  // The site has a notice fixed at the top, and its height depends on the language and the width: it is measured, so it covers nothing.
  const notice = document.getElementById('franja-demo');
  const measureNotice = () => document.documentElement.style.setProperty('--franja', `${['sticky', 'fixed'].includes(getComputedStyle(notice).position) ? notice.offsetHeight : 0}px`);
  if (notice) { measureNotice(); new ResizeObserver(measureNotice).observe(notice); }

  function show(...content) { stage.replaceChildren(...present(content)); }
  function focus(el, block = matchMedia('(max-width: 760px)').matches ? 'start' : 'nearest') { if (!el) return; if (!el.matches('button, input, textarea, select')) el.tabIndex = -1; el.focus({ preventScroll: true }); stage.style.setProperty('--tablero', `${stage.querySelector('.lb-tablero')?.offsetHeight ?? 0}px`); (el.closest('[data-step]') ?? el).scrollIntoView({ block, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); }

  // ---- Start -------------------------------------------------------------------------------------------------------------------

  function start(moved = false) {
    const pick = (role) => button(T[role], () => { mine.role = role; start(); stage.querySelector(`[data-role="${role}"]`).focus(); }, 'lb-rol', { 'data-role': role, 'aria-pressed': String(mine.role === role) });
    const card = (screen) => {
      const r = mine.last[mine.role][screen];
      return h('div', { class: `lb-tarjeta lb-${screen}` },
        h('div', { class: 'lb-mini', 'aria-hidden': 'true' }, ...Array.from({ length: 5 }, () => h('i'))),
        h('h3', {}, T[screen]), h('p', {}, T[`${screen}_texto`]),
        r && h('p', { class: 'suave' }, `${T.resultado}: ${time(r.seconds)}, ${T.medida.blank} ${r.blank.length}, ${T.medida.wrong} ${r.wrong.length}`),
        button(r ? T.repetir : T.empezar, () => run(screen), 'boton', { 'data-start': screen, 'aria-label': `${r ? T.repetir : T.empezar}: ${T[screen]}` }));
    };
    const noOrder = h('input', { type: 'checkbox', 'data-no-order': true, onchange: (e) => { mine.noOrder = e.target.checked; } });
    noOrder.checked = mine.noOrder;
    const heading = h('h3', { class: 'lb-pregunta' }, T.quien);
    show(heading, h('div', { class: 'lb-roles', role: 'group', 'aria-label': T.quien }, pick('tech'), pick('doctor')),
      h('div', { class: 'lb-dos' }, card('usual'), card('new')),
      h('label', { class: 'lb-opcion' }, noOrder, h('span', {}, T.sin_orden, ' ', h('small', { class: 'suave' }, T.sin_orden_nota))));
    if (moved) focus(heading, 'start');
  }

  // ---- One try -----------------------------------------------------------------------------------------------------------------

  function run(screen) {
    const role = mine.role, { sheet, record } = CASES[role][mine.tries[role]++ % CASES[role].length];
    const truth = localised(sheet), old = localised(record), has = (id) => ROLES[role].fields[id].known && !(mine.noOrder && screen === 'new');
    const entry = new Entry(role, screen, Object.fromEntries(Object.keys(ROLES[role].fields).filter(has).map((id) => [id, old[id] ?? truth[id]])));

    // The clock starts with the first touch, not when the page appears, and it is never on show: hurry is part of the problem.
    const work = { keys: 0, taps: 0 };
    let began = 0, away = 0, left = 0;
    const touch = () => { began ||= performance.now(); };
    const hidden = () => { if (document.hidden) left = performance.now(); else if (left) { away += began ? performance.now() - Math.max(left, began) : 0; left = 0; } };
    document.addEventListener('visibilitychange', hidden);
    const leave = () => document.removeEventListener('visibilitychange', hidden);

    const finish = () => {
      leave();
      const result = { screen, seconds: (performance.now() - began - away) / 1000, ...work, ...entry.check(truth), entry, truth, noOrder: mine.noOrder && screen === 'new' };
      const before = mine.best[role][screen];
      mine.last[role][screen] = result;
      if (better(result, before)) mine.best[role][screen] = result;
      ending(result, before);
    };
    const heading = h('h3', { class: 'lb-pregunta' }, `${T[role]} · ${T[screen]}`);
    const form = h('form', { class: `lb-form lb-form-${screen}`, novalidate: true, autocomplete: 'off', onsubmit: (e) => e.preventDefault(), onfocusin: touch, onpointerdown: touch,
      oninput: (e) => { if (e.target.matches('input, textarea')) { touch(); work.keys++; } },
      onchange: (e) => { if (e.target.matches('select')) work.taps++; },
    });
    // Captured on the way down: many of these buttons are replaced while they are being handled.
    form.addEventListener('click', (e) => { if (e.target.closest('button')) { touch(); work.taps++; } }, true);
    (screen === 'usual' ? usualScreen : newScreen)(form, entry, role, finish);
    show(h('div', { class: 'lb-barra' }, heading, button(T.salir, () => { leave(); start(true); }, 'lb-enlace')), h('div', { class: 'lb-mesa' }, caseSheet(role, truth), form));
    focus(heading, 'start');
  }

  function caseSheet(role, truth) {
    return h('details', { class: 'lb-hoja', open: true }, h('summary', {}, T.hoja), h('p', { class: 'suave' }, T.hoja_nota),
      Object.entries(SHEET[role]).map(([group, ids]) => h('div', { class: 'lb-papel' }, h('strong', {}, T.grupo[group]),
        h('dl', {}, ids.map((id) => h('div', {}, h('dt', {}, T.campo[id]), h('dd', {}, ['unknown', 'unexplored'].includes(truth[id]) ? T.hoja_valor[id] : shown(id, truth[id]))))))));
  }

  const inputFor = (id, field, props) => h(field.long ? 'textarea' : 'input', { id: `lb-${id}`, name: `lb-${id}`, autocomplete: 'off', spellcheck: 'false', maxlength: 120,
    ...(field.long ? { rows: 2 } : { type: 'text' }), inputmode: field.number ? 'decimal' : undefined, placeholder: id === 'birth' ? T.fecha : undefined, ...props });

  /** The usual screen: everything blank, in the order of the database, and one complaint at the end. */
  function usualScreen(form, entry, role, finish) {
    const head = Object.keys(entry.fields).filter((id) => entry.fields[id].shown);
    if (head.length) form.append(h('p', { class: 'lb-cabeza' }, head.map((id) => shown(id, entry.values[id])).join(' · ')));
    for (const [id, field] of Object.entries(entry.fields)) {
      if (field.shown) continue;
      const change = (e) => entry.set(id, e.target.value), required = field.required || undefined;
      const control = field.options
        ? h('select', { id: `lb-${id}`, name: `lb-${id}`, onchange: change, 'aria-required': required && 'true' }, h('option', { value: '' }, T.elegir), (field.usual ?? field.options).map((o) => h('option', { value: o }, T.opcion[o])))
        : inputFor(id, field, { oninput: change, 'aria-required': required && 'true' });
      form.append(h('div', { class: 'lb-campo' }, h('label', { for: `lb-${id}` }, T.campo[id], required && h('small', {}, ` (${T.obligatorio})`)), control));
    }
    const error = h('p', { class: 'lb-error', role: 'alert' });
    form.append(error, button(T.guardar, () => {
      const missing = entry.missing();
      if (!missing.length) return finish();
      error.textContent = say(T.faltan_usual, { campos: list(missing.map((id) => T.campo[id])) });
      form.querySelector(`#lb-${missing[0]}`).focus();
    }, 'boton', { 'data-close': true }));
  }

  /** The new screen: one step per block. Only the step that changes is drawn again, so the place is never lost. */
  function newScreen(form, entry, role, finish) {
    const names = Object.keys(entry.blocks), editing = new Set(), wrongDate = { value: null }, drawn = {}, timers = {};
    const segments = h('div', { class: 'lb-avance', 'aria-hidden': 'true' }), summary = h('p', { class: 'lb-cuenta' });
    const todo = h('ul', { class: 'lb-faltan' }), next = h('strong', { class: 'lb-siguiente' }), voice = h('p', { class: 'lb-oculto', role: 'status' });
    const order = names.flatMap((b) => entry.blocks[b]);
    segments.append(...order.map((id) => h('i', { 'data-field': id })));
    todo.append(...names.map((b) => h('li', { 'data-todo': b }, T.corto[b])));
    const steps = Object.fromEntries(names.map((b) => [b, h('section', { class: 'lb-paso', 'data-step': b, 'aria-labelledby': `lb-t-${b}` })]));
    const close = button(T.cerrar[role], () => {
      const pending = entry.pending();
      if (!pending.length) return finish();
      voice.textContent = say(T.faltan_nuevo, { x: list(pending.map((b) => T.corto[b])) });
      next.textContent = voice.textContent;
      go(pending[0]);
    }, 'boton', { 'data-close': true });

    const go = (b) => focus(steps[b].querySelector('[data-first]') ?? steps[b].querySelector('input, textarea, button'));
    /** After a step is finished: say so, let the list empty itself, and move to the next thing. */
    function advance(b) {
      editing.delete(b);
      paint();
      if (!entry.finished(b)) return go(b);
      const pending = entry.pending();
      voice.textContent = `${say(T.anuncio, { x: T.corto[b] })} ${next.textContent}`;
      if (pending.length) go(pending.find((x) => names.indexOf(x) > names.indexOf(b)) ?? pending[0]); else focus(close);
    }

    function doubt(id, b) {
      const why = entry.doubt(id);
      if (!why) return null;
      const text = say(T.duda[why], { v: entry.values[id], min: CONTRAST_ML[0], max: CONTRAST_ML[1] });
      return [h('span', {}, text), why !== 'not_a_number' && button(T.duda_si, () => { entry.accept(id); advance(b); }, 'boton lb-claro')];
    }

    function control(id, b) {
      const field = entry.fields[id], value = entry.values[id], first = entry.blocks[b][0] === id || undefined, sole = entry.blocks[b].length === 1;
      const doubts = h('div', { class: 'lb-duda', role: 'alert', 'data-doubt': id }, doubt(id, b) ?? []);
      if (field.options) {
        const choose = (o) => {
          entry.set(id, o);
          if (entry.finished(b)) return advance(b);
          paint(b);
          const rest = entry.blocks[b].find((x) => entry.state[x] === 'empty');
          focus(steps[b].querySelector(rest ? `[data-choice="${rest}"]` : `[data-doubt="${id}"] button`) ?? steps[b].querySelector(`[data-choice="${id}"][aria-pressed="true"]`));
        };
        return h('div', { class: 'lb-campo' }, h('span', { id: `lb-l-${id}`, class: sole ? 'lb-oculto' : undefined }, T.campo[id]),
          h('div', { class: 'lb-botones', role: 'group', 'aria-labelledby': `lb-l-${id}` }, field.options.map((o, i) => button(T.opcion[o], () => choose(o), `lb-elige${o.startsWith('un') ? ' lb-nose' : ''}`, { 'aria-pressed': String(value === o), 'data-choice': id, 'data-value': o, 'data-first': (first && i === 0) || undefined }))), doubts);
      }
      const commit = () => { clearTimeout(timers[id]); if (input.value !== shown(id, value) || entry.state[id] !== 'known') entry.set(id, input.value); doubts.replaceChildren(...(doubt(id, b) ?? []).filter(Boolean)); progress(); };
      const ready = () => { commit(); if (entry.finished(b)) return advance(b); const rest = entry.blocks[b].find((x) => entry.state[x] !== 'done'); if (rest) focus(form.querySelector(`#lb-${rest}`)); else focus(doubts.querySelector('button') ?? input); };
      const input = inputFor(id, field, { 'data-first': first, 'aria-describedby': b === 'plan' ? 'lb-nota-plan' : undefined,
        // Said as soon as there is a short rest in the typing, not at every key: «9» on the way to «92» is not a mistake.
        oninput: () => { clearTimeout(timers[id]); timers[id] = setTimeout(commit, 500); },
        onblur: () => { if (input.isConnected && input.value !== String(entry.values[id])) commit(); },
        onkeydown: (e) => { if (e.key === 'Enter' && !e.isComposing && !e.shiftKey) { e.preventDefault(); ready(); } } });
      input.value = value === 'unknown' ? '' : shown(id, value);
      const last = entry.blocks[b].at(-1) === id;
      return h('div', { class: 'lb-campo' }, h('label', { for: `lb-${id}`, class: sole ? 'lb-oculto' : undefined }, T.campo[id]),
        h('div', { class: 'lb-linea' }, input, last && button(T.listo, ready, 'boton lb-claro', { 'data-ready': b }), field.unknown && button(T.opcion.unknown, () => { entry.set(id, 'unknown'); advance(b); }, 'lb-elige lb-nose', { 'data-value': 'unknown' })), doubts);
    }

    const values = (ids) => h('dl', { class: 'lb-datos' }, ids.map((id) => h('div', {}, h('dt', {}, T.campo[id]), h('dd', {}, shown(id, entry.values[id])))));

    function draw(b) {
      const ids = entry.blocks[b], done = entry.finished(b) && !editing.has(b), locked = entry.locked(b), known = ids.some((id) => entry.state[id] === 'known') && !editing.has(b);
      const kind = locked ? 'cerrado' : done ? 'listo' : known ? 'sabido' : 'falta';
      if (drawn[b] === kind && !['falta', 'sabido'].includes(kind)) return;
      drawn[b] = kind;
      steps[b].dataset.state = kind;
      const edit = () => { if (b === 'identity' && entry.had.has('birth')) { ids.forEach((id) => { entry.state[id] = 'known'; }); wrongDate.value = null; } else editing.add(b); drawn[b] = null; paint(b); go(b); };
      const title = h('h4', { id: `lb-t-${b}` }, done && tick(), T.bloque[b], known && T.origen[b] && h('small', {}, T.origen[b]));
      if (locked) return steps[b].replaceChildren(title, h('p', { class: 'suave' }, T.bloqueado));
      if (done) return steps[b].replaceChildren(title, values(ids), button(T.cambiar, edit, 'lb-enlace', { 'aria-label': `${T.cambiar}: ${T.bloque[b]}` }));
      if (known && b === 'identity') {
        return steps[b].replaceChildren(title, values(ids.filter((id) => id !== 'birth')), wrongDate.value ? h('div', { id: 'lb-pausa', class: 'lb-duda', role: 'alert' }, T.pausa_no) : h('p', { id: 'lb-pausa', class: 'lb-pausa' }, T.pausa[role]),
          h('div', { class: 'lb-botones', role: 'group', 'aria-labelledby': 'lb-pausa' }, birthOptions(entry.values.birth).map((d, i) => button(date(d), () => {
            if (entry.identify(d)) return advance(b);
            wrongDate.value = d; paint(b); focus(steps[b].querySelector(`[data-value="${d}"]`));
          }, `lb-elige${wrongDate.value === d ? ' lb-no' : ''}`, { 'data-value': d, 'data-first': i === 0 || undefined }))));
      }
      if (known) {
        return steps[b].replaceChildren(title, values(ids), h('p', { class: 'suave' }, T.compara),
          h('div', { class: 'lb-linea' }, button(T.confirmar, () => { entry.confirm(b); advance(b); }, 'boton', { 'data-first': true, 'aria-label': `${T.confirmar}: ${T.bloque[b]}` }), button(T.corregir, edit, 'boton lb-claro', { 'data-edit': b, 'aria-label': `${T.corregir}: ${T.bloque[b]}` })));
      }
      const fields = ids.map((id) => control(id, b));
      const note = b === 'plan' ? h('p', { id: 'lb-nota-plan', class: 'suave' }, T.plan_nota) : b === 'identity' ? h('p', { class: 'suave' }, role === 'tech' ? T.pausa_sin : T.pausa_sin_doctor) : null;
      const choices = editing.has(b) && ids.every((id) => entry.fields[id].options);
      steps[b].replaceChildren(title, ...[note, ...fields, choices && button(T.listo, () => advance(b), 'boton lb-claro', { 'data-ready': b })].filter(Boolean));
    }

    function progress() {
      const p = entry.progress(), pending = entry.pending();
      for (const s of segments.children) s.dataset.state = entry.counts(s.dataset.field);
      summary.textContent = say(T.avance, p);
      next.textContent = pending.length === 0 ? T.nada : pending.length === 1 ? say(T.falta_uno, { x: T.corto[pending[0]] }) : say(T.faltan, { n: pending.length });
      for (const li of todo.children) li.toggleAttribute('data-gone', !pending.includes(li.dataset.todo));
      form.toggleAttribute('data-complete', !pending.length);
    }

    function paint(only) { for (const b of names) if (!only || only === b || entry.locked(b) !== (drawn[b] === 'cerrado')) draw(b); progress(); }

    form.append(h('div', { class: 'lb-tablero' }, h('div', { class: 'lb-fila' }, next, summary), segments, todo, voice), ...names.map((b) => steps[b]), close);
    // Pressing «Done» in a step being corrected confirms the rest of that step too: it was on screen, next to the sheet.
    form.addEventListener('click', (e) => { const b = e.target.closest?.('[data-ready]')?.dataset.ready; if (b && editing.has(b)) entry.confirm(b); }, true);
    form.addEventListener('keydown', (e) => { const b = e.target.closest?.('[data-step]')?.dataset.step; if (e.key === 'Enter' && !e.isComposing && e.target.matches('input') && editing.has(b) && entry.blocks[b].at(-1) === e.target.name.slice(3)) entry.confirm(b); }, true);
    paint();
  }

  // ---- The end of a try --------------------------------------------------------------------------------------------------------

  function ending(r, before) {
    const other = r.screen === 'usual' ? 'new' : 'usual', both = mine.last[mine.role][other];
    const heading = h('h3', { class: 'lb-pregunta' }, T.cerrado[r.screen]);
    const faults = [...r.wrong.map((id) => say(T.detalle_mal, { campo: T.campo[id], v: shown(id, r.entry.values[id]), r: shown(id, r.truth[id]) })), ...r.blank.map((id) => say(T.detalle_vacio, { campo: T.campo[id] }))];
    const mark = h('p', { class: 'suave', 'data-mark': true }), toggle = h('input', { type: 'checkbox', onchange: (e) => { mine.compare = e.target.checked; paintMark(); } });
    toggle.checked = mine.compare;
    const paintMark = () => { mark.textContent = !mine.compare ? '' : !before ? T.marca_primera : better(r, before) ? T.marca_mejor : say(T.marca_igual, { fallos: before.wrong.length + before.blank.length, tiempo: time(before.seconds) }); };
    paintMark();
    show(heading,
      r.screen === 'new' && h('ul', { class: 'lb-gana' }, r.entry.gains(r.wrong).map((g) => h('li', {}, tick(), T.gana[g]))),
      h('div', { class: 'lb-fallos' }, faults.length ? h('ul', {}, faults.map((f) => h('li', {}, f))) : h('p', {}, tick(), T.sin_fallos)),
      h('h4', {}, both ? T.comparar : T.resultado), measures(both ? { usual: mine.last[mine.role].usual, new: mine.last[mine.role].new } : { [r.screen]: r }),
      both && h('p', { class: 'suave' }, T.prueba_nota),
      h('div', { class: 'lb-marca' }, h('label', { class: 'lb-opcion' }, toggle, h('span', {}, T.marca, ' ', h('small', { class: 'suave' }, T.marca_nota))), mark),
      h('div', { class: 'lb-linea' }, button(both ? T.otra_vez : say(T.ahora, { otra: T[other] }), () => run(both ? r.screen : other), 'boton', { 'data-again': true }), button(both ? T.inicio : T.otra_vez, () => (both ? start(true) : run(r.screen)), 'boton lb-claro'), !both && button(T.inicio, () => start(true), 'lb-enlace')));
    focus(heading, 'start');
  }

  /** One group per measure, one bar per screen. Few is good in all of them. */
  function measures(results) {
    const number = (r, k) => (Array.isArray(r[k]) ? r[k].length : r[k]);
    return h('div', { class: 'lb-medidas' }, ['wrong', 'blank', 'seconds', 'keys', 'taps'].map((k) => {
      const top = Math.max(1, ...Object.values(results).map((r) => number(r, k)));
      return h('div', {}, h('strong', {}, T.medida[k]), Object.entries(results).map(([screen, r]) => h('div', { class: `lb-medida lb-de-${screen}` },
        h('span', {}, T[screen]), h('i', { style: `--w: ${(number(r, k) / top * 100).toFixed(1)}%`, 'aria-hidden': 'true' }), h('b', { 'data-measure': `${screen}-${k}` }, k === 'seconds' ? time(r.seconds) : String(number(r, k))))));
    }));
  }

  if (stage) start();

  // ---- «Everybody wins»: the server does the sums; here only that part of the page is replaced, without jumping to the top. ------

  async function replace(url, back) {
    const old = root.querySelector('[data-rule]');
    try {
      const answer = await fetch(url, { headers: { Accept: 'text/html' } });
      const fresh = new DOMParser().parseFromString(await answer.text(), 'text/html').querySelector('[data-rule]');
      if (!answer.ok || !fresh) throw new Error(String(answer.status));
      old.replaceWith(fresh);
      history.replaceState(null, '', url);
      root.querySelector(back)?.focus({ preventScroll: true });
    } catch { location.assign(url); }
  }
  root.addEventListener('click', (e) => {
    const a = e.target.closest('[data-rule] a[data-keep]');
    if (!a || e.metaKey || e.ctrlKey || e.shiftKey) return;
    e.preventDefault();
    replace(a.href, `[data-keep="${a.dataset.keep}"]`);
  });
  const send = (f, back) => { if (f.reportValidity()) replace(Object.assign(new URL(f.action), { search: String(new URLSearchParams(new FormData(f))) }).href, back); };
  root.addEventListener('submit', (e) => { if (e.target.matches('[data-rule] form')) { e.preventDefault(); send(e.target, '[data-rule] form button'); } });
  root.addEventListener('change', (e) => { const f = e.target.closest('[data-rule] form'); if (f) send(f, `[data-rule] form [name="${e.target.name}"]`); });
}
