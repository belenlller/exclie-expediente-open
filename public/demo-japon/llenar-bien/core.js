// The two entry screens, without any page: what each one asks, what it already knows, what it doubts and what it lets through.
// The page (ui.js), the scripted measurement (measure/run.js) and the tests all use this same file.

/** An EXAMPLE range so the screen has something to doubt. It is not a clinical limit. */
export const CONTRAST_ML = [20, 150];

/**
 * `known`: the system already has it (order, scanner, front desk, record), so the new screen shows it and asks to confirm.
 * `required`: the only fields the usual screen insists on. `shown`: the usual screen prints it in the heading and nobody types it.
 * `options` against `usual`: the answers each screen offers. The usual one has no way to say "not known" or "not examined".
 * `blocks`: the order of the new screen. Easy first; the identity pause goes right before what only this person can answer.
 */
export const ROLES = {
  tech: {
    fields: {
      number: { known: true, required: true },
      name: { known: true, required: true },
      birth: { known: true },
      exam: { known: true, required: true },
      side: { known: true, options: ['right', 'left'] },
      doctor: { known: true },
      start: { known: true },
      dose: { known: true, number: true },
      reaction: { options: ['no', 'yes', 'unknown'], usual: ['no', 'yes'] },
      contrast: { number: true, unknown: true },
    },
    blocks: { study: ['exam', 'side', 'doctor'], machine: ['start', 'dose'], identity: ['number', 'name', 'birth'], reaction: ['reaction'], contrast: ['contrast'] },
  },
  doctor: {
    fields: {
      name: { known: true, shown: true },
      birth: { known: true, shown: true },
      reason: { known: true, required: true },
      pressure: { known: true },
      temperature: { known: true, number: true },
      allergies: { known: true },
      diagnosis: { known: true, required: true },
      evolution: { options: ['better', 'same', 'worse'] },
      lungs: { options: ['normal', 'abnormal', 'unexplored'], usual: ['normal', 'abnormal'] },
      abdomen: { options: ['normal', 'abnormal', 'unexplored'], usual: ['normal', 'abnormal'] },
      next: { options: ['2w', '1m', '3m', 'none'] },
      plan: { required: true, long: true },
    },
    blocks: { today: ['reason', 'pressure', 'temperature'], record: ['allergies', 'diagnosis'], evolution: ['evolution'], exam: ['lungs', 'abdomen'], next: ['next'], identity: ['name', 'birth'], plan: ['plan'] },
  },
};

const plain = (v) => String(v ?? '').normalize('NFKC').toLowerCase().replace(/[\s.,:;、。・]/g, '');

/** Same answer? Case, spaces and full-width digits do not count as mistakes. */
export function same(field, a, b) {
  if (field === 'birth') return String(a ?? '').normalize('NFKC').replace(/\D/g, '') === String(b ?? '').replace(/\D/g, '');
  const [x, y] = [a, b].map((v) => Number(String(v ?? '').normalize('NFKC').trim() || NaN));
  return Number.isNaN(x) || Number.isNaN(y) ? plain(a) === plain(b) : x === y;
}

/** Three birth dates that look alike; the right one is not always in the same place. */
export function birthOptions(birth) {
  const [y, m, d] = birth.split('-');
  const others = [`${y.slice(0, 2)}${y[3]}${y[2]}-${m}-${d}`, `${y}-${m}-${String((Number(d) % 28) + 1).padStart(2, '0')}`, `${y}-${String((Number(m) % 12) + 1).padStart(2, '0')}-${d}`];
  const list = [...new Set(others)].filter((x) => x !== birth).slice(0, 2);
  list.splice(Number(d) % 3, 0, birth);
  return list;
}

export class Entry {
  /** @param known what the system has for this person; `{}` if the order has not arrived: then nothing is filled and progress starts at zero. */
  constructor(role, screen, known = {}) {
    Object.assign(this, { role, screen, fields: ROLES[role].fields, blocks: ROLES[role].blocks, values: {}, state: {}, typed: new Set(), accepted: {}, retyped: new Set(), identityMisses: 0 });
    for (const [id, f] of Object.entries(this.fields)) {
      const has = f.known && known[id] !== undefined && (screen === 'new' || f.shown);
      this.values[id] = has ? known[id] : '';
      this.state[id] = !has ? 'empty' : screen === 'usual' ? 'done' : 'known';
    }
    this.had = new Set(Object.keys(this.fields).filter((id) => known[id] !== undefined));
  }

  set(id, value) {
    this.values[id] = value;
    this.state[id] = String(value).trim() === '' ? 'empty' : 'done';
    if (this.had.has(id) && !this.fields[id].options) this.retyped.add(id);
  }

  /** The person has looked at what the system filled and says it is right. */
  confirm(block) {
    for (const id of this.blocks[block]) if (this.state[id] === 'known') this.state[id] = 'done';
  }

  /** The pause: the birth date read from the wristband, or heard from the patient, against the one in the system. */
  identify(birth) {
    const ok = same('birth', birth, this.values.birth);
    if (ok) this.confirm('identity'); else this.identityMisses++;
    return ok;
  }

  /** Something unusual, said at once and never decided by the screen: the person corrects it or says it is right. */
  doubt(id) {
    const v = this.values[id];
    if (this.screen === 'usual' || this.state[id] !== 'done' || this.accepted[id] === v) return null;
    if (id === 'contrast' && v !== 'unknown') {
      const n = Number(String(v).normalize('NFKC'));
      if (Number.isNaN(n)) return 'not_a_number';
      if (n < CONTRAST_ML[0] || n > CONTRAST_ML[1]) return 'range';
    }
    if (id === 'next' && v === '3m' && this.values.evolution === 'worse') return 'worse_late';
    return null;
  }

  accept(id) { this.accepted[id] = this.values[id]; }

  finished(block) { return this.blocks[block].every((id) => this.state[id] === 'done' && !this.doubt(id)); }

  /** Nothing about the patient is written before knowing whose record it is. */
  locked(block) {
    const order = Object.keys(this.blocks);
    return order.indexOf(block) > order.indexOf('identity') && !this.finished('identity');
  }

  pending() { return Object.keys(this.blocks).filter((b) => !this.finished(b)); }

  /** How one field counts. An answer still in doubt is not done. */
  counts(id) { return this.doubt(id) ? 'known' : this.state[id]; }

  /** What is there is counted as there, what is confirmed as confirmed. The three always add up to the total. */
  progress() {
    const count = (s) => Object.keys(this.fields).filter((id) => this.counts(id) === s).length;
    return { total: Object.keys(this.fields).length, done: count('done'), known: count('known'), missing: count('empty') };
  }

  /** The fields still in the way; an empty list means it can be closed. */
  missing() {
    if (this.screen === 'usual') return Object.keys(this.fields).filter((id) => this.fields[id].required && this.state[id] === 'empty');
    return this.pending().flatMap((b) => this.blocks[b].filter((id) => this.state[id] !== 'done' || this.doubt(id)));
  }

  /** Against what really happened. The plan is free text: only whether it is there. */
  check(truth) {
    const ids = Object.keys(this.fields);
    const blank = ids.filter((id) => this.state[id] === 'empty');
    return { blank, wrong: ids.filter((id) => !blank.includes(id) && id !== 'plan' && !same(id, this.values[id], truth[id])) };
  }

  /** What is ready thanks to what was entered; nothing is claimed about a field that turned out wrong. */
  gains(wrong = []) {
    const v = this.values, unknown = (id, yes, no) => (v[id] === 'unknown' ? yes : no);
    const list = this.role === 'tech'
      ? [['filed', 'number', 'name', 'birth'], ['dose', 'dose'], [unknown('reaction', 'reaction_unknown', 'reaction_known'), 'reaction'], [unknown('contrast', 'contrast_unknown', 'contrast_known'), 'contrast']]
      : [['plan', 'plan', 'name', 'birth'], [v.next === 'none' ? 'next_none' : 'next_date', 'next'], [[v.lungs, v.abdomen].includes('unexplored') ? 'unexplored' : 'explored', 'lungs', 'abdomen'], ['allergies', 'allergies']];
    return list.filter(([, ...ids]) => !ids.some((id) => wrong.includes(id))).map(([gain]) => gain);
  }
}

/** Your own mark: first fewer mistakes and blanks, only then less time. */
export function better(a, b) {
  const faults = (r) => r.wrong.length + r.blank.length;
  return !b || faults(a) < faults(b) || (faults(a) === faults(b) && a.seconds < b.seconds);
}
