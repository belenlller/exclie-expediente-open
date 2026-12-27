<?php

/**
 * The two views. Plain PHP, no scripts: the form goes by GET and each request recalculates. The same file serves the page of
 * this repository and the tab of the site that hosts it.
 *
 * $d: view, criteria, options, hidden (form fields to keep), run (result.json), people and numbers (Cohort::funnel) · $t(key, values): text · $url(query): link
 */
$run = $d['run'];
$c = $d['criteria'];
$funnel = $d['people'];
$pct = fn (int $n, int $of): string => $of > 0 ? round(100 * $n / $of).'%' : '0%';
$width = fn (int $n, int $of): string => $of > 0 ? round(100 * $n / $of, 2).'%' : '0%';
$alone = $run['score']['number_alone'];
$story = $run['story'];
// The digits that differ, marked one by one.
$marked = function (string $typed, string $real): string {
    $out = '';
    foreach (mb_str_split($typed) as $i => $digit) {
        $out .= $digit === mb_substr($real, $i, 1) ? e($digit) : '<mark>'.e($digit).'</mark>';
    }

    return $out;
};
?>
<div class="du">
    <nav class="pestanas">
        <?php foreach (['error', 'embudo'] as $view) { ?>
            <a href="<?= e($url(['view' => $view] + ($view === 'embudo' ? $c : []))) ?>"<?= $view === $d['view'] ? ' aria-current="page"' : '' ?>><?= e($t('vista.'.$view)) ?></a>
        <?php } ?>
    </nav>

<?php if ($d['view'] === 'error') { ?>
    <p class="lema"><?= e($t('error.lema')) ?></p>
    <div class="dos">
        <?php foreach (['typed' => ['mano', 'rojo'], 'worklist' => ['lista', 'verde']] as $how => [$key, $colour]) {
            $n = $alone[$how]['someone_else'];
            $total = $alone[$how]['total'];
            // Spread over the picture: which squares are red means nothing, how many are red is the measure.
            $red = array_flip(array_map(fn (int $k): int => (int) floor(($k + 0.5) * $total / $n), $n > 0 ? range(0, $n - 1) : [])); ?>
            <section>
                <h2><?= e($t('error.'.$key)) ?></h2>
                <div class="grande <?= $colour ?>" data-prueba="<?= $how ?>"><?= $n ?></div>
                <p><?= e($t('error.'.$key.'_dato', ['n' => $n, 'total' => $total])) ?></p>
                <div class="cuadros" aria-hidden="true"><?php for ($i = 0; $i < $total; $i++) { ?><i<?= isset($red[$i]) ? ' class="x"' : '' ?>></i><?php } ?></div>
            </section>
        <?php } ?>
    </div>
    <p class="clave" style="margin: 8px 2px 18px"><span style="--c: var(--wrong)"><?= e($t('error.mal')) ?></span><span style="--c: var(--lost)"><?= e($t('error.bien')) ?></span><?= e($t('error.cuadros')) ?></p>

    <section>
        <h2><?= e($t('error.mismo')) ?></h2>
        <?php foreach (['typed' => ['mano', 'teclea', 'otro', 'espera', 'mal-fin', '--wrong', '✕'], 'worklist' => ['lista', 'recibe', 'suyo', 'unido', 'bien-fin', '--kept', '✓']] as $how => [$title, $verb, $whose, $end, $class, $colour, $sign]) {
            $s = $story[$how];
            $real = $story['worklist']['holder']; ?>
            <h3><?= e($t('error.'.$title)) ?></h3>
            <div class="camino" style="--c: var(<?= $colour ?>)">
                <div class="paso"><span class="chico"><?= e($t('error.paciente')) ?></span><b><?= e($real['name']) ?></b><span class="chico"><?= e($real['kana']) ?></span><span class="num-grande"><?= e($real['number']) ?></span></div>
                <div class="flecha" aria-hidden="true"></div>
                <div class="paso"><span class="chico"><?= e($t('error.'.$verb)) ?></span><b><?= e($t('error.numero')) ?></b><span class="num-grande"><?= $marked($s['header']['number'], $real['number']) ?></span><?php if ($how === 'worklist') { ?><span class="chico"><?= e($t('error.sin_teclear')) ?></span><?php } ?></div>
                <div class="flecha" aria-hidden="true"></div>
                <div class="paso <?= $class ?>"><span class="chico"><?= e($t('error.cae')) ?></span><b><?= $sign ?> <?= e($t('error.'.$whose)) ?><br><?= e($s['holder']['name']) ?></b><span class="chico"><?= e($s['holder']['kana']) ?></span><span class="chico"><?= e($t('error.'.$end)) ?></span></div>
            </div>
        <?php } ?>
    </section>

    <?php $typed = $run['studies']['typed'];
    $waiting = array_sum($typed['review']); ?>
    <section>
        <h2><?= e($t('historia.titulo')) ?></h2>
        <p><?= e($t('historia.texto', ['total' => $typed['total'], 'placed' => $typed['placed'], 'review' => $waiting])) ?></p>
        <?php $known = ['number_of_someone_else', 'number_unknown', 'number_reused', 'name_missing', 'latin_only', 'day_month_swapped'];
        $reasons = array_intersect_key($typed['review'], array_flip($known));
        $others = $waiting - array_sum($reasons);
        arsort($reasons);
        foreach ($reasons + ($others > 0 ? ['otros' => $others] : []) as $why => $n) { ?>
            <div class="barra-fila" style="--c: var(--wait)"><span><?= e($t('historia.'.$why)) ?></span><div class="barra"><i style="width: <?= $width($n, max($typed['review'])) ?>"></i></div><span><?= $n ?></span></div>
        <?php } ?>
    </section>

    <h2 style="margin: 18px 0 8px"><?= e($t('reglas.titulo')) ?></h2>
    <div class="tres">
        <?php foreach (['same' => ['--kept', '✓'], 'different' => ['--lost', '≠'], 'review' => ['--wait', '?']] as $answer => [$colour, $sign]) { ?>
            <section style="--c: var(<?= $colour ?>)">
                <p><span class="sello"><?= $sign ?> <?= e($t('reglas.'.$answer)) ?></span></p>
                <?php foreach (['a', 'b'] as $side) {
                    $p = $run['examples'][$answer][$side]; ?>
                    <div class="ficha"><span class="chico"><?= e($t('reglas.hospital', ['h' => $p['hospital']])) ?> · <?= e($p['number']) ?></span><br><b><?= e($p['name']) ?></b> <span class="chico"><?= e($p['kana']) ?></span><br><?= e($t('reglas.nacimiento')) ?> <?= e($p['birth']) ?><br><?= e($t('reglas.telefono')) ?> <?= e($p['phone']) ?></div>
                <?php } ?>
                <p class="chico"><?= e($t('reglas.'.$answer.'_texto')) ?></p>
            </section>
        <?php } ?>
    </div>
    <p class="chico" style="margin: 14px 2px"><?= e($t('limite')) ?></p>

<?php } else { ?>
    <p class="lema"><?= e($t('embudo.pregunta')) ?></p>
    <section>
        <form class="filtros" method="get" action="<?= e($url([])) ?>">
            <?php foreach (['view' => 'embudo'] + $d['hidden'] as $name => $value) { ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php } ?>

            <?php foreach ($d['options'] as $name => $values) { ?>
                <label><?= e($t('embudo.'.$name)) ?><select name="<?= e($name) ?>">
                    <?php foreach ($values as $v) {
                        $label = match ($name) { 'tumour' => $t('tumor.'.$v), 'outcome' => $t($v === 'known' ? 'embudo.known' : 'embudo.cualquiera'), default => $t('embudo.dias', ['n' => $v]) }; ?>
                        <option value="<?= e((string) $v) ?>"<?= $v === $c[$name] ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php } ?>
                </select></label>
            <?php } ?>
            <button class="boton"><?= e($t('embudo.calcular')) ?></button>
        </form>
    </section>

    <div class="dos" style="margin-bottom: 14px">
        <section>
            <span class="grande verde" data-prueba="confirmados"><?= $funnel['confirmed'] ?></span> <?= e($t('embudo.confirmados')) ?>
            <?php if ($funnel['waiting'] > 0) { ?><p style="--c: var(--wait)"><span class="sello"><?= e($t('embudo.espera', ['n' => $funnel['waiting']])) ?></span></p><?php } ?>
            <p class="chico"><?= e($t('embudo.por_numero', ['n' => $d['numbers']['confirmed']])) ?></p>
        </section>
        <section>
            <?php $who = $run['identity']; ?>
            <span class="grande rango"><?= $who['numbers'] ?> → <?= $who['at_least'] ?>–<?= $who['people'] ?></span>
            <p><?= e($t('embudo.personas', ['numbers' => $who['numbers'], 'min' => $who['at_least'], 'max' => $who['people'], 'pairs' => array_sum($who['doubts'])])) ?></p>
        </section>
    </div>

    <section>
        <h2><?= e($t('embudo.titulo')) ?></h2>
        <p class="clave"><span style="--c: var(--kept)"><?= e($t('embudo.queda')) ?></span><span style="--c: var(--wait)"><?= e($t('embudo.revision')) ?></span><span style="--c: var(--lost)"><?= e($t('embudo.perdido')) ?></span></p>
        <div class="embudo">
            <div><?= e($t('embudo.inicio')) ?> <span class="cuantos"><?= $funnel['start'] ?></span></div>
            <div class="tramo"><i style="width: 100%; background: var(--kept)"></i></div>
            <?php foreach ($funnel['steps'] as $s) {
                $review = $s['lost']['waiting_review'] ?? 0;
                $lost = array_sum($s['lost']) - $review; ?>
                <div><?= e($t('paso.'.$s['step'])) ?> <span class="cuantos" data-prueba="<?= e($s['step']) ?>"><?= $s['left'] ?></span></div>
                <div class="tramo"><?php foreach ([[$s['left'], '--kept'], [$review, '--wait'], [$lost, '--lost']] as [$n, $colour]) {
                    if ($n > 0) { ?><i title="<?= $n ?>" style="width: <?= $width($n, $funnel['start']) ?>; background: var(<?= $colour ?>)"></i><?php }
                } ?></div>
                <?php if ($s['lost'] !== []) { ?><div class="nota"><?= e(implode(' · ', array_map(fn (string $why, int $n): string => '−'.$n.' '.$t('causa.'.$why), array_keys($s['lost']), $s['lost']))) ?></div><?php } ?>
            <?php } ?>
        </div>
        <?php if ($c === $run['options']) { ?><p class="chico"><?= e($t('embudo.verdad', ['real' => $run['score']['cohort']['real']])) ?></p><?php } ?>
    </section>

    <section>
        <h2><?= e($t('faltantes.titulo')) ?></h2>
        <?php $of = $funnel['missing']['of']; ?>
        <p class="chico"><?= e($of > 0 ? $t('faltantes.texto', ['n' => $of]) : $t('faltantes.nadie')) ?></p>
        <?php $missing = $funnel['missing']['fields'];
        arsort($missing);
        foreach ($of > 0 ? $missing : [] as $field => $n) { ?>
            <div class="barra-fila" style="--c: var(--wait)"><span><?= e($t('faltantes.'.$field)) ?></span><div class="barra"><?php if ($n > 0) { ?><i style="width: <?= $width($n, $of) ?>"></i><?php } ?></div><span><?= $pct($n, $of) ?></span></div>
        <?php } ?>
    </section>

    <section>
        <h2><?= e($t('muestra.titulo')) ?></h2>
        <?php if ($funnel['sample'] === []) { ?><p><?= e($t('muestra.pocos', ['n' => $d['sample_from']])) ?></p><?php } else { ?>
            <p class="chico"><?= e($t('muestra.texto')) ?></p>
            <p class="clave"><span style="--c: var(--kept)"><?= e($t('muestra.tc')) ?></span><span style="--c: var(--texto)"><?= e($t('muestra.dia')) ?></span></p>
            <?php foreach ($funnel['sample'] as $i => $f) {
                // Day −90 to 365 on a line of 600 points; what falls outside stays at the edge.
                $x = fn (int $day): float => round(20 + (max(-90, min(365, $day)) + 90) * 560 / 455, 1); ?>
                <div class="caso-fila">
                    <b><?= e($t('muestra.caso', ['n' => $i + 1])) ?></b> <span class="chico"><?= e(implode(' · ', array_filter([$f['sex'] !== '' ? $t('sexo.'.$f['sex']) : '', $f['age'], $t('tumor.'.$f['tumours'][0]),
                        $f['stage'] !== '' ? $t('muestra.etapa', ['e' => $f['stage']]) : $t('muestra.sin_etapa'), $t('tratamiento.'.$f['treatment']), $t('desenlace.'.($f['outcome'] ?: 'nada'))]))) ?></span>
                    <svg viewBox="0 0 600 44" role="img" aria-label="<?= e($t('muestra.tc').': '.implode(', ', $f['ct'])) ?>">
                        <line x1="20" x2="580" y1="16" y2="16" stroke="var(--linea)" stroke-width="2"/>
                        <line x1="<?= $x(0) ?>" x2="<?= $x(0) ?>" y1="4" y2="28" stroke="var(--texto)" stroke-width="3"/>
                        <text x="<?= $x(0) ?>" y="41" text-anchor="middle">0</text>
                        <?php foreach ($f['ct'] as $day) { ?><circle cx="<?= $x($day) ?>" cy="16" r="7" fill="var(--kept)" stroke="var(--hoja)" stroke-width="2"/><text x="<?= $x($day) ?>" y="41" text-anchor="<?= $day < 0 && $day > -14 ? 'end' : 'middle' ?>"><?= $day > 0 ? '+' : '−' ?><?= abs($day) ?></text><?php } ?>
                    </svg>
                </div>
            <?php }
        } ?>
    </section>
<?php } ?>

    <section>
        <h2><?= e($t('prueba.titulo')) ?></h2>
        <?php $score = $run['score']; ?>
        <p><b class="verde"><?= $score['unions']['wrong'] ?></b> <?= e($t('prueba.uniones', ['n' => $score['unions']['right']])) ?><br>
            <b class="verde"><?= $score['studies']['wrong'] ?></b> <?= e($t('prueba.estudios', ['n' => $score['studies']['right']])) ?><br>
            <b class="verde"><?= $score['cohort']['confirmed_wrong'] ?></b> <?= e($t('prueba.casos', ['n' => $score['cohort']['confirmed']])) ?></p>
        <p class="chico"><?= e($t('prueba.texto')) ?> <?= e($t('grabada')) ?></p>
    </section>
</div>
