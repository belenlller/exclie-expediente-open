<?php
/**
 * The page of `llenar-bien`, in its two views. The same file is used here (web/public/index.php) and inside the demonstration site.
 *
 * @var array $d       view, run (run/measure.json), cases, hidden (extra form fields), month and rule (Rewards::month), filled, right
 * @var Closure $t     text by key, with values
 * @var array $textos  the texts the browser needs (`js`)
 * @var Closure $url   address of this page with a query
 */
use App\Domain\Demo\Soluciones\LlenarBien\Rewards;

$idioma ??= $language;
$todos = fn (string $grupo): array => $d['texts'][$grupo];
$comillas = $idioma === 'ja' ? '「%s」' : ($idioma === 'en' ? '“%s”' : '«%s»');
?>
<div class="lb" data-llenar-bien data-texts="<?= e(json_encode($textos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>" data-cases="<?= e(json_encode($d['cases'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
<p class="lema"><?= e($t('lema')) ?></p>
<nav class="control" aria-label="<?= e($t('vista.etiqueta')) ?>">
    <a href="<?= e($url([])) ?>"<?= $d['view'] === 'probar' ? ' aria-current="page"' : '' ?>><?= e($t('vista.probar')) ?></a>
    <a href="<?= e($url(['vista' => 'ganan'])) ?>"<?= $d['view'] === 'ganan' ? ' aria-current="page"' : '' ?>><?= e($t('vista.ganan')) ?></a>
</nav>
<?php if ($d['view'] === 'probar') {
    $run = $d['run'];
    $medida = $run['work'];
    $par = function (string $k) use ($medida, $idioma, $t): string {
        $n = fn (string $screen): int => array_sum(array_map(fn (array $rol): int => $rol[$idioma][$screen][$k], $medida));

        return '<div class="lb-par"><div><b>'.$n('usual').'</b><span>'.e($t('medido.usual')).'</span></div><div class="nueva"><b>'.$n('new').'</b><span>'.e($t('medido.new')).'</span></div></div>';
    };
    $total = $run['totals']['planted'];
    ?>
<section>
    <h2><?= e($t('probar.titulo')) ?></h2>
    <p><?= e($t('probar.texto')) ?></p>
    <p class="suave"><?= e($t('probar.privado')) ?></p>
    <noscript><p class="mal"><?= e($t('probar.sin_js')) ?></p></noscript>
    <div data-stage style="margin-top: 16px"></div>
</section>
<section>
    <h2><?= e($t('medido.titulo')) ?></h2>
    <p><?= e($t('medido.texto', ['casos' => $run['cases'], 'total' => $total])) ?></p>
    <div class="lb-numeros">
        <div class="grande"><strong><?= e($t('medido.errores')) ?></strong>
            <div class="lb-par"><div><b data-prueba="pasan-usual"><?= e($t('medido.de', ['n' => $run['totals']['usual'], 'total' => $total])) ?></b><span><?= e($t('medido.usual')) ?></span></div><div class="nueva"><b data-prueba="pasan-nueva"><?= e($t('medido.de', ['n' => $run['totals']['new'], 'total' => $total])) ?></b><span><?= e($t('medido.new')) ?></span></div></div>
        </div>
        <?php foreach (['characters' => 'caracteres', 'typed_again' => 'otra_vez', 'blank' => 'vacios', 'choices' => 'elecciones'] as $k => $clave) { ?>
        <div><strong><?= e($t('medido.'.$clave)) ?></strong><?= $par($k) ?></div>
        <?php } ?>
    </div>
    <p><strong><?= e($t('medido.nuevo_riesgo')) ?></strong></p>
    <p><?= e($t('medido.pausa')) ?></p>
    <p class="suave"><?= e($t('medido.aviso')) ?></p>
    <details><summary><?= e($t('medido.lista', ['total' => $total])) ?></summary>
        <table class="tabla">
            <thead><tr><th><?= e($t('medido.error')) ?></th><th><?= e($t('medido.usual')) ?></th><th><?= e($t('medido.new')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($run['planted'] as $rol => $errores) {
                foreach ($errores as $cual => $pasa) { ?>
                <tr><td class="ancha"><?= e($t('planted.'.$cual)) ?></td><?php foreach (['usual', 'new'] as $screen) { ?><td data-t="<?= e($t('medido.'.$screen)) ?>" class="<?= $pasa[$screen] === 'passes' ? 'mal' : 'bien' ?>"><?= e($t('medido.'.$pasa[$screen])) ?></td><?php } ?></tr>
            <?php }
                } ?>
            </tbody>
        </table>
    </details>
</section>
<section>
    <h2><?= e($t('ideas.titulo')) ?></h2>
    <ol class="lb-ideas">
        <?php foreach ($todos('ideas')['lista'] as [$que, $porque]) { ?><li><strong><?= e($que) ?></strong><?= e($porque) ?></li><?php } ?>
    </ol>
    <details class="fuentes"><summary><?= e($t('ideas.fuentes_titulo')) ?></summary>
        <ul><?php foreach ($todos('ideas')['fuentes'] as $f) { ?><li><?= e($f) ?></li><?php } ?></ul>
        <p class="suave"><?= e($t('ideas.fuentes_nota')) ?></p>
    </details>
</section>
<section>
    <h2><?= e($t('limites.titulo')) ?></h2>
    <ul><?php foreach ($todos('limites')['lista'] as $l) { ?><li><?= e($l) ?></li><?php } ?></ul>
</section>
<?php } else {
    $mes = $d['month'];
    $sin = $d['rule'];
    $quien = fn (string $p): string => sprintf($comillas, $t('ganan.persona.'.$p));
    $con = fn (array $q): string => $url(['vista' => 'ganan', 'llenados' => $d['filled'], 'bien' => $d['right'], ...$q]);
    $barra = function (string $p, ?int $valor, int $tope, string $texto) use ($t): string {
        $ancho = $valor === null ? 0 : max(0, $valor) / max(1, $tope) * 100;

        return '<div class="lb-persona'.($p === 'hurry' ? ' prisa' : '').'" data-prueba="'.$p.'"><span'.($valor === null ? ' class="ausente"' : '').'>'.e($t('ganan.persona.'.$p)).'</span><div><i style="--w: '.number_format($ancho, 1, '.', '').'%"></i><b>'.e($texto).'</b></div></div>';
    };
    ?>
<section>
    <p><span class="lb-propuesta"><?= e($t('ganan.propuesta')) ?></span></p>
    <h2><?= e($t('ganan.titulo')) ?></h2>
    <p><?= e($t('ganan.texto')) ?></p>
    <div class="lb-quien">
        <?php foreach ($todos('ganan')['quien'] as [$nombre, $gana, $pone]) { ?>
        <div><h3><?= e($nombre) ?></h3><small><?= e($t('ganan.gana')) ?></small><?= e($gana) ?><small><?= e($t('ganan.pone')) ?></small><?= e($pone) ?></div>
        <?php } ?>
    </div>
</section>
<section class="lb-regla" id="regla" data-rule>
    <p><span class="lb-propuesta"><?= e($t('ganan.propuesta')) ?></span></p>
    <h2><?= e($t('ganan.regla_titulo')) ?></h2>
    <p><?= e($t('ganan.regla_texto')) ?></p>
    <form method="get" action="<?= e(explode('?', $url([]))[0]) ?>">
        <?php foreach ([...$d['hidden'], 'vista' => 'ganan', ...($sin === null ? [] : ['quitar' => $sin])] as $k => $v) { ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php } ?>
        <label><?= e($t('ganan.llenados')) ?><input type="number" name="llenados" min="<?= Rewards::FILLED[0] ?>" max="<?= Rewards::FILLED[1] ?>" step="1" required value="<?= e($d['filled']) ?>"></label>
        <label><?= e($t('ganan.bien', ['n' => Rewards::REVIEWED])) ?><input type="number" name="bien" min="0" max="<?= Rewards::REVIEWED ?>" step="1" required value="<?= e($d['right']) ?>"></label>
        <button class="boton" type="submit"><?= e($t('ganan.calcular')) ?></button>
    </form>
    <div class="lb-barras" aria-live="polite">
        <div><h3><?= e($t('ganan.cantidad')) ?></h3>
            <?php foreach ($mes['people'] as $p => $x) {
                echo $barra($p, $x['filled'], max(array_column($mes['people'], 'filled')), $t('ganan.cantidad_unidad', ['n' => $x['filled']]));
            } ?>
            <p><?= e($t('ganan.primero_cantidad', ['quien' => $quien($mes['by_quantity'])])) ?></p>
        </div>
        <div data-prueba="regla"><h3><?= e($t('ganan.propuesta_titulo')) ?><?php if ($sin !== null) { ?> <small class="mal"><?= e($t('ganan.quitada', ['regla' => $todos('ganan')['reglas'][$sin][0]])) ?></small><?php } ?></h3>
            <?php
            $tope = $sin === 'checked' ? max(array_column($mes['people'], 'filled')) : Rewards::REVIEWED;
            $personas = $mes['people'];
            if ($sin === 'team') {
                uasort($personas, fn (array $a, array $b): int => $b['points'] <=> $a['points']);
            }
            foreach ($personas as $p => $x) {
                $texto = $x['points'] === null ? $t('ganan.no_participa') : $t('ganan.puntos', ['n' => $x['points']]);
                if ($sin === 'team' && $x['points'] !== null) {
                    $texto = $t('ganan.lugar', ['n' => 1 + count(array_filter($personas, fn (array $o): bool => $o['points'] > $x['points']))]).' '.$texto;
                }
                echo $barra($p, $x['points'], $tope, $texto);
            } ?>
            <?php if (! in_array($sin, ['checked', 'team'], true)) { ?><p data-prueba="equipo"><strong><?= e($t('ganan.equipo', ['puntos' => $mes['team']['points'], 'total' => $mes['team']['reviewed']])) ?></strong></p><?php } ?>
            <?php if ($sin !== 'checked') { ?><p><?= e($mes['first'] === 'hurry' ? $t('ganan.primero_igual', ['quien' => $quien('hurry')]) : $t('ganan.primero_regla', ['n' => Rewards::REVIEWED])) ?></p><?php } ?>
        </div>
    </div>
    <p class="suave"><?= e($t('ganan.explicar')) ?></p>
    <h3 style="margin-top: 20px"><?= e($t('ganan.reglas_titulo')) ?></h3>
    <ul class="lb-reglas">
        <?php foreach (Rewards::RULES as $r) {
            $fuera = $sin === $r;
            [$nombre, $pasa] = $todos('ganan')['reglas'][$r]; ?>
        <li<?= $fuera ? ' class="fuera"' : '' ?>><a href="<?= e($con($fuera ? [] : ['quitar' => $r])) ?>#regla" data-keep="<?= $r ?>" aria-label="<?= e($t($fuera ? 'ganan.devolver' : 'ganan.quitar').': '.$nombre) ?>"><?= e($t($fuera ? 'ganan.devolver' : 'ganan.quitar')) ?></a><strong><?= e($nombre) ?></strong><?php if ($fuera) { ?><p role="status"><?= e(strtr($pasa, [':n' => (string) Rewards::REPORTED])) ?></p><?php } ?></li>
        <?php } ?>
    </ul>
</section>
<section>
    <h2><?= e($t('ganan.dudas_titulo')) ?></h2>
    <ul><?php foreach ($todos('ganan')['dudas'] as $l) { ?><li><?= e($l) ?></li><?php } ?></ul>
</section>
<?php } ?>
</div>
