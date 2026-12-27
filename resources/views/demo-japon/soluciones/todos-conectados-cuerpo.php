<?php

/**
 * The whole page. Plain PHP and no scripts: every button is a link, so it works with a keyboard and with a screen reader, and each
 * state has its own address. The same file serves this repository and the tab of the site that hosts it.
 *
 * $d: run (recording.json), state (State::of) · $t(key, values): text · $list(key): array of texts · $url(query): link
 */
$run = $d['run'];
$s = $d['state'];
$who = fn (string $c): string => $t('empresa', ['x' => strtoupper($c)]);
$here = array_keys($s['photo']['companies']);
$kind = fn (string $from, string $to): string => $run['companies'][$from]['sends'][0];
$go = fn (array $q): string => $url($q).'#ahora';
$keep = $s['new'] ? ['nueva' => '1'] : [];
$waitingFor = $s['off'] !== null ? array_sum(array_map(fn (array $l): int => $l['to'] === $s['off'] ? $l['waiting'] : 0, $s['photo']['links'])) : 0;
$format = fn (string $c): string => $t('formato.'.$run['companies'][$c]['format']).($run['companies'][$c]['charset'] === 'shift_jis' ? ', Shift_JIS' : '');
// The coordinates of the lines; the cards and the dots use the same ones, from style.php.
$places = ['ancho' => ['a' => [50, 15], 'c' => [13, 48], 'e' => [87, 48], 'd' => [29, 84], 'b' => [71, 84]], 'angosto' => ['a' => [50, 49], 'c' => [23.5, 15], 'e' => [76.5, 15], 'd' => [23.5, 84], 'b' => [76.5, 84]]];
$ends = fn (array $l): string => "--x1: var(--{$l['from']}x); --y1: var(--{$l['from']}y); --x2: var(--{$l['to']}x); --y2: var(--{$l['to']}y)";
// The same birth date, as each company writes it.
$birth = ['19610412', '昭和36年4月12日', '1961-04-12', '1961/04/12', '1961年04月12日'];
$marked = fn (string $text): string => str_replace($birth, array_map(fn (string $b): string => "<mark>{$b}</mark>", $birth), e($text));
$json = fn (mixed $v): string => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
?>
<div class="tc">
    <p class="lema"><?= e($t('lema')) ?></p>

    <section>
        <h2><?= e($t('mapa.titulo')) ?></h2>
        <div id="ahora" tabindex="-1" data-prueba="<?= e($s['moment']) ?>">
            <p class="ahora"><?= e($t('mapa.'.$s['moment'], ['x' => $who($s['off'] ?? 'e'), 'n' => match ($s['moment']) { 'todas', 'nueva' => $s['delivered'], 'apagada' => $s['photo']['others_delivered'], 'vuelve' => $s['photo']['caught_up'] }])) ?></p>
            <dl class="cuentas">
                <?php $figures = $s['moment'] === 'apagada'
                    ? ['siguieron' => $s['photo']['others_delivered'], 'en_espera' => $waitingFor, 'en_casa' => $s['photo']['companies'][$s['off']]['own_waiting']]
                    : ['entregados' => $s['delivered'], 'perdidos' => $s['photo']['score']['lost'], 'repetidos' => $s['photo']['score']['repeated']];
foreach ($figures as $k => $n) { ?><div<?= in_array($k, ['perdidos', 'repetidos'], true) ? ' class="cero"' : '' ?>><dt><?= e($t('cuenta.'.$k, ['x' => $s['off'] !== null ? $who($s['off']) : ''])) ?></dt><dd data-prueba="<?= $k ?>"><?= $n ?></dd></div><?php } ?>
            </dl>
        </div>

        <div class="mapa" role="group" aria-label="<?= e($t('mapa.titulo')) ?>">
            <?php foreach ($places as $size => $at) { ?>
                <svg class="<?= $size ?>" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><?php foreach ($s['photo']['links'] as $l) {
                    $cut = $s['moment'] === 'apagada' && in_array($s['off'], [$l['from'], $l['to']], true); ?><line<?= $cut ? ' class="corte"' : '' ?> x1="<?= $at[$l['from']][0] ?>" y1="<?= $at[$l['from']][1] ?>" x2="<?= $at[$l['to']][0] ?>" y2="<?= $at[$l['to']][1] ?>"/><?php } ?></svg>
            <?php } ?>
            <?php foreach ($s['photo']['links'] as $i => $l) {
                $touches = in_array($s['off'], [$l['from'], $l['to']], true);
                if ($s['moment'] === 'apagada' && $touches) {
                    if ($l['waiting'] > 0) { ?><span class="pendiente" style="<?= $ends($l) ?>" aria-hidden="true"><?= e($t('mapa.pendiente', ['n' => $l['waiting']])) ?></span><?php }
                    continue;
                }
                // When a company comes back, what was waiting for it travels together.
                for ($n = 0; $n < ($s['back'] && $touches ? 3 : 1); $n++) { ?><i class="viaja <?= e($kind($l['from'], $l['to'])) ?>" style="<?= $ends($l) ?>; --d: <?= round($i * 0.45 + $n * 0.28, 2) ?>s; --p: <?= round(0.38 + $n * 0.09, 2) ?>" aria-hidden="true"></i><?php }
            } ?>
            <ul>
                <?php foreach (['a', 'c', 'e', 'd', 'b'] as $c) {
                    if (! in_array($c, $here, true)) { ?>
                        <li class="nodo libre n-<?= $c ?>" style="--x: var(--<?= $c ?>x); --y: var(--<?= $c ?>y)"><b><?= e($who($c)) ?></b><span class="chico"><?= e($t('papel.'.$c)) ?></span><a class="interruptor lleno" href="<?= e($go(['nueva' => '1'])) ?>"><?= e($t('mapa.agregar')) ?></a></li>
                        <?php continue;
                    }
                    $on = $s['photo']['companies'][$c]['on'];
                    $owes = array_filter($s['photo']['links'], fn (array $l): bool => $l['from'] === $c && $l['waiting'] > 0); ?>
                    <li class="nodo n-<?= $c ?><?= $on ? '' : ' apagado' ?><?= $s['back'] && $c === $s['off'] ? ' vuelta' : '' ?>" style="--x: var(--<?= $c ?>x); --y: var(--<?= $c ?>y)">
                        <b><?= e($who($c)) ?></b><span class="chico"><?= e($t('papel.'.$c)) ?><br><?= e($format($c)) ?></span>
                        <span class="estado"><?= $on ? '●' : '○' ?> <?= e($t($on ? 'mapa.prendida' : 'mapa.esta_apagada')) ?></span>
                        <?php foreach ($on ? $owes : [] as $l) { ?><span class="espera"><?= e($t('mapa.guarda', ['n' => $l['waiting'], 'x' => $who($l['to'])])) ?></span><?php } ?>

                        <?php if ($s['moment'] !== 'apagada') { ?><a class="interruptor" href="<?= e($go($keep + ['apagada' => $c])) ?>"><?= e($t('mapa.apagar')) ?><span class="oculto"> <?= e($who($c)) ?></span></a>
                        <?php } elseif (! $on) { ?><a class="interruptor lleno" href="<?= e($go($keep + ['apagada' => $c, 'vuelve' => '1'])) ?>"><?= e($t('mapa.prender')) ?><span class="oculto"> <?= e($who($c)) ?></span></a><?php } ?>

                    </li>
                <?php } ?>
            </ul>
        </div>

        <div class="bajo-mapa">
            <?php foreach (['patient', 'charge', 'alert'] as $k) { ?><span><i class="figura <?= $k ?>" aria-hidden="true"></i><?= e($t('mensaje.'.$k)) ?></span><?php } ?>
            <label class="pausa"><input type="checkbox" id="pausa"> <?= e($t('mapa.pausa')) ?></label>
            <?php if ($s['new'] || $s['off'] !== null) { ?><a href="<?= e($go([])) ?>"><?= e($t('mapa.inicio')) ?></a><?php } ?>
        </div>
        <p class="chico"><?= e($t('mapa.nota')) ?></p>
        <details>
            <summary><?= e($t('mapa.tabla')) ?></summary>
            <table class="tabla">
                <thead><tr><?php foreach (['de', 'para', 'que', 'entregados', 'espera'] as $h) { ?><th scope="col"<?= in_array($h, ['entregados', 'espera'], true) ? ' class="num"' : '' ?>><?= e($t('tabla.'.$h)) ?></th><?php } ?></tr></thead>
                <tbody><?php foreach ($s['photo']['links'] as $l) { ?><tr><td class="num" style="text-align: left" data-t="<?= e($t('tabla.de')) ?>"><?= e($who($l['from'])) ?></td><td class="num" style="text-align: left" data-t="<?= e($t('tabla.para')) ?>"><?= e($who($l['to'])) ?></td><td class="num" style="text-align: left" data-t="<?= e($t('tabla.que')) ?>"><?= e($t('mensaje.'.$kind($l['from'], $l['to']))) ?></td><td class="num" data-t="<?= e($t('tabla.entregados')) ?>"><?= $l['delivered'] ?></td><td class="num" data-t="<?= e($t('tabla.espera')) ?>"><?= $l['waiting'] ?></td></tr><?php } ?></tbody>
            </table>
        </details>
    </section>

    <section>
        <h2><?= e($t('mismo.titulo')) ?></h2>
        <p><?= e($t('mismo.texto')) ?></p>
        <div class="hojas">
            <?php foreach ($run['same_patient']['native'] as $c => $text) { ?>
                <div class="hoja"><h3><?= e($who($c)) ?> <span class="chico"><?= e($format($c)) ?></span></h3><pre lang="ja"><?= $marked(preg_replace('/\r\n?/', "\n", $text)) ?></pre></div>
            <?php } ?>
            <div class="hoja comun"><h3><?= e($t('mismo.comun')) ?> <span class="chico">JSON</span></h3><pre lang="ja"><?= $marked($json($run['same_patient']['contract']['data'])) ?></pre></div>
        </div>
        <p class="chico" style="margin-top: 10px"><?= e($t('mismo.solo')) ?></p>
    </section>

    <section id="archivo">
        <h2><?= e($t('archivo.titulo')) ?></h2>
        <p><?= e($t('archivo.texto', ['n' => $run['new_company']['lines']])) ?></p>
        <div class="dos" style="margin-top: 12px">
            <div class="cuadro">
                <h3><?= e($t('archivo.parte')) ?></h3>
                <?php $fields = $run['new_company']['file']['kinds']['charge']['fields'];
                if ($s['wrong_file']) { $fields['amount'] = '薬.値段'; }
                $shown = e($json($fields)); ?>
                <pre lang="ja"><?= $s['wrong_file'] ? str_replace('薬.値段', '<mark>薬.値段</mark>', $shown) : $shown ?></pre>
            </div>
            <div>
                <h3><?= e($t('archivo.revisa')) ?></h3>
                <ul class="lista" data-prueba="<?= $s['wrong_file'] ? 'archivo-mal' : 'archivo-bien' ?>">
                    <?php foreach ($run['new_company'][$s['wrong_file'] ? 'wrong' : 'check'] as $c) { ?>
                        <li><span class="<?= $c['ok'] ? 'si' : 'no' ?>" aria-hidden="true"><?= $c['ok'] ? '✓' : '✕' ?></span><span><span class="oculto"><?= e($t($c['ok'] ? 'archivo.paso' : 'archivo.fallo')) ?> </span><?= e($t('revision.'.$c['id'])) ?><?php if (! $c['ok']) { ?><br><code><?= e($c['detail']) ?></code><?php } ?></span></li>
                    <?php } ?>
                </ul>
                <p><?= e($t($s['wrong_file'] ? 'archivo.con_error' : 'archivo.lista')) ?></p>
                <p><a class="interruptor" href="<?= e($url($s['query'] + ($s['wrong_file'] ? [] : ['archivo' => 'mal']))) ?>#archivo"><?= e($t($s['wrong_file'] ? 'archivo.corregir' : 'archivo.probar')) ?></a></p>
            </div>
        </div>
    </section>

    <section data-prueba="fallas">
        <h2><?= e($t('fallas.titulo')) ?></h2>
        <div class="pruebas">
            <?php $cuts = $run['cuts'];
            $frozen = $run['frozen'];
            // What the same company did deliver that day, besides the message that was set aside.
            $good = array_sum(array_map(fn (array $l): int => $l['from'] === $run['set_aside']['company'] ? $l['delivered'] : 0, $run['days']['five']['all']['links']));
            foreach ([
                'cortes' => ['n' => $cuts['kills'], 'rondas' => $cuts['rounds'], 'total' => number_format($cuts['expected']), 'perdidos' => $cuts['lost'], 'repetidos' => $cuts['repeated']],
                'congelada' => ['x' => $who('b'), 'n' => $frozen['others_delivered'], 'w' => $frozen['waited'], 'perdidos' => $frozen['lost'], 'repetidos' => $frozen['repeated']],
                'invalido' => ['x' => $who($run['set_aside']['company']), 'numero' => $run['set_aside']['number'], 'n' => $good],
                'version' => ['x' => $who('b')],
            ] as $k => $values) { ?>
                <div class="prueba"><h3><?= e($t('fallas.'.$k)) ?></h3><p><?= e($t('fallas.'.$k.'_texto', $values)) ?></p></div>
            <?php } ?>
        </div>
        <p class="chico" style="margin-top: 12px"><?= e($t('fallas.nota')) ?></p>
    </section>

    <section>
        <h2><?= e($t('ganan.titulo')) ?></h2>
        <table class="tabla">
            <thead><tr><th scope="col"><?= e($t('ganan.quien')) ?></th><th scope="col"><?= e($t('ganan.aporta')) ?></th><th scope="col"><?= e($t('ganan.recibe')) ?></th></tr></thead>
            <tbody><?php foreach (['empresa', 'nueva', 'hospital', 'personal', 'paciente'] as $k) { ?><tr><td class="ancha" data-t="<?= e($t('ganan.quien')) ?>"><b><?= e($t('ganan.'.$k)) ?></b></td><td class="ancha" data-t="<?= e($t('ganan.aporta')) ?>"><?= e($t('ganan.'.$k.'_aporta')) ?></td><td class="ancha" data-t="<?= e($t('ganan.recibe')) ?>"><?= e($t('ganan.'.$k.'_recibe')) ?></td></tr><?php } ?></tbody>
        </table>
    </section>

    <section>
        <h2><?= e($t('antes.titulo')) ?></h2>
        <ul><?php foreach ($list('antes.lista') as $l) { ?><li><?= e($l) ?></li><?php } ?></ul>
    </section>

    <section>
        <h2><?= e($t('limites.titulo')) ?></h2>
        <ul><?php foreach ($list('limites.lista') as $l) { ?><li><?= e($l) ?></li><?php } ?></ul>
    </section>
</div>
