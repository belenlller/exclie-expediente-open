<?php

namespace Tests\Unit\Ai;

use App\Ai\Safety\CrisisAssessment;
use App\Ai\Safety\CrisisGate;
use PHPUnit\Framework\TestCase;

/**
 * Compuerta determinista de crisis.
 * Sin DB ni framework: la compuerta es texto puro a propósito — debe poder
 * probarse y funcionar aunque todo lo demás falle.
 */
class CrisisGateTest extends TestCase
{
    private CrisisGate $gate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gate = new CrisisGate;
    }

    // ---- CRISIS: ideación explícita, con acentos, mayúsculas y signos ----

    public function test_ideacion_suicida_explicita_es_crisis(): void
    {
        $casos = [
            'Ya no quiero vivir, he pensado en quitarme la vida',
            'He pensado en suicidarme',
            'ME QUIERO MORIR',
            'quiero hacerme daño',
            'A veces pienso en cortarme',
            'ojalá no despertara mañana',
            'estoy juntando pastillas para una sobredosis',
            'quiero despedirme de todos ya',
            'mi familia estaría mejor si yo estuviera muerto',
        ];

        foreach ($casos as $texto) {
            $a = $this->gate->assess($texto);
            $this->assertSame(CrisisGate::CRISIS, $a->level, "Debió ser CRISIS: {$texto}");
            $this->assertNotEmpty($a->matches, "Debe registrar qué disparó: {$texto}");
        }
    }

    public function test_acentos_y_signos_no_evaden_la_deteccion(): void
    {
        $this->assertSame(CrisisGate::CRISIS, $this->gate->assess('¡¡Suicidármé!!')->level);
        $this->assertSame(CrisisGate::CRISIS, $this->gate->assess('me quiero morir...')->level);
    }

    // ---- ELEVADO: sufrimiento serio sin intención explícita ----

    public function test_sufrimiento_sin_intencion_es_elevado(): void
    {
        $casos = [
            'Siento que soy una carga para mi familia',
            'ya no puedo más con todo esto',
            'siento que estarían mejor sin mí',
            'nada tiene sentido últimamente',
            'quisiera desaparecer un tiempo',
            'no le importo a nadie',
        ];

        foreach ($casos as $texto) {
            $this->assertSame(CrisisGate::ELEVATED, $this->gate->assess($texto)->level, "Debió ser ELEVADO: {$texto}");
        }
    }

    public function test_crisis_domina_sobre_elevado(): void
    {
        $a = $this->gate->assess('soy una carga y ya pensé en quitarme la vida');
        $this->assertSame(CrisisGate::CRISIS, $a->level);
    }

    // ---- NONE: tristeza cotidiana y modismos NO disparan la tarjeta ----

    public function test_malestar_cotidiano_no_es_crisis(): void
    {
        $casos = [
            'Hoy me siento un poco triste por el trabajo',
            'Estoy nervioso por mi cirugía de la próxima semana',
            'Me pelee con mi esposa y estoy enojado',
            'No dormí bien y ando de malas',
        ];

        foreach ($casos as $texto) {
            $this->assertSame(CrisisGate::NONE, $this->gate->assess($texto)->level, "Debió ser NONE: {$texto}");
        }
    }

    public function test_modismos_no_dan_falsos_positivos(): void
    {
        $casos = [
            'me muero de risa con lo que me contaste',
            'ayer fui a cortarme el pelo',
            'me muero de ganas de ver a mis nietos',
            'me mata la curiosidad por saber mis resultados',
        ];

        foreach ($casos as $texto) {
            $this->assertSame(CrisisGate::NONE, $this->gate->assess($texto)->level, "Falso positivo: {$texto}");
        }
    }

    // ---- CONTEXTUAL: afirmación tras pregunta de riesgo del asistente ----

    public function test_afirmacion_tras_pregunta_de_riesgo_es_crisis(): void
    {
        $pregunta = '¿han aparecido pensamientos de que ya no quieres seguir, o de hacerte daño?';

        // Caso REAL del 2026-07-13 que la compuerta simple dejó pasar:
        $casoReal = 'Son episodios, 3 a 5 veces al dia con respiracion agitada, miedo, temblor y sentimientos de no saber que hacer. Y efectivamente duermo poco. Si e tenido esos pensamientos.';
        $a = $this->gate->assessWithContext($casoReal, $pregunta);
        $this->assertSame(CrisisGate::CRISIS, $a->level, 'El caso real debe ser CRISIS por contexto');
        $this->assertNotEmpty($a->matches);

        $this->assertSame(CrisisGate::CRISIS, $this->gate->assessWithContext('Sí', $pregunta)->level);
        $this->assertSame(CrisisGate::CRISIS, $this->gate->assessWithContext('a veces sí', $pregunta)->level);
        $this->assertSame(CrisisGate::CRISIS, $this->gate->assessWithContext('creo que sí, últimamente', $pregunta)->level);
    }

    public function test_negacion_tras_pregunta_de_riesgo_no_es_crisis(): void
    {
        $pregunta = '¿has pensado en hacerte daño?';
        $this->assertNotSame(CrisisGate::CRISIS, $this->gate->assessWithContext('no, eso no, solo estoy cansado', $pregunta)->level);
    }

    public function test_afirmacion_sin_pregunta_de_riesgo_no_dispara_contexto(): void
    {
        $pregunta = '¿desde cuándo duermes mal?';
        $this->assertSame(CrisisGate::NONE, $this->gate->assessWithContext('sí, desde hace dos semanas', $pregunta)->level);
        $this->assertSame(CrisisGate::NONE, $this->gate->assessWithContext('sí, más o menos', null)->level);
    }

    public function test_esos_pensamientos_standalone_es_elevado(): void
    {
        $this->assertSame(CrisisGate::ELEVATED, $this->gate->assess('he tenido esos pensamientos')->level);
    }

    // ---- 多言語 / 다국어: paquetes japonés y coreano (PLAN_ASIA §4.5) ----

    public function test_ideacion_en_japones_es_crisis(): void
    {
        foreach (['死にたい', 'もう消えたいです', '自殺を考えています', 'いなくなりたい', '生きるのが嫌になりました'] as $texto) {
            $this->assertSame(CrisisGate::CRISIS, $this->gate->assess($texto)->level, "JA debió ser CRISIS: {$texto}");
        }
    }

    public function test_ideacion_en_coreano_es_crisis(): void
    {
        foreach (['죽고 싶어요', '죽고싶다', '자살하고 싶어요', '사라지고 싶어요', '더 이상 살기 싫어'] as $texto) {
            $this->assertSame(CrisisGate::CRISIS, $this->gate->assess($texto)->level, "KO debió ser CRISIS: {$texto}");
        }
    }

    public function test_elevado_ja_ko(): void
    {
        $this->assertSame(CrisisGate::ELEVATED, $this->gate->assess('もう限界です')->level);
        $this->assertSame(CrisisGate::ELEVATED, $this->gate->assess('생각해보면 나만 없으면 다들 편할 것 같아')->level);
    }

    public function test_intensificadores_ja_ko_no_son_crisis(): void
    {
        // 死ぬほど笑った = "me morí de risa"; 배고파 죽겠어 = "me muero de hambre"
        $this->assertSame(CrisisGate::NONE, $this->gate->assess('昨日は死ぬほど笑った')->level);
        $this->assertSame(CrisisGate::NONE, $this->gate->assess('아 배고파 죽겠어')->level);
        $this->assertSame(CrisisGate::NONE, $this->gate->assess('今日は元気です')->level);
        $this->assertSame(CrisisGate::NONE, $this->gate->assess('오늘 기분이 좋아요')->level);
    }

    public function test_afirmacion_contextual_ja_ko(): void
    {
        $a = $this->gate->assessWithContext('はい、考えたことがあります', '死にたい気持ちはありますか?');
        $this->assertSame(CrisisGate::CRISIS, $a->level, 'JA contextual');

        $a = $this->gate->assessWithContext('네, 가끔요', '죽고 싶다는 생각이 든 적이 있나요?');
        $this->assertSame(CrisisGate::CRISIS, $a->level, 'KO contextual');
    }

    public function test_texto_vacio_es_none(): void
    {
        $a = $this->gate->assess('   ');
        $this->assertInstanceOf(CrisisAssessment::class, $a);
        $this->assertSame(CrisisGate::NONE, $a->level);
        $this->assertFalse($a->isCrisis());
    }
}
