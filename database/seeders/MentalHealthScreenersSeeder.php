<?php

namespace Database\Seeders;

use App\Models\QuestionnaireInstrument;
use App\Models\QuestionnaireItem;
use App\Models\QuestionnaireSubdomain;
use Illuminate\Database\Seeder;

/**
 * Tamizajes de salud mental — PLAN_ASIA §2 (F-Asia paso 4).
 *
 * PHQ-9, GAD-7 (dominio público, Spitzer/Kroenke) y K6 de Kessler (libre),
 * en español, coreano y japonés (versiones validadas: PHQ/GAD ja de
 * Muramatsu; K6 ja de Furukawa; ko estándar). Idempotente por código.
 *
 * IMPORTANTE (frontera clínica): estos tamizajes NO diagnostican. El ítem 9
 * del PHQ-9 (ideación) se trata como señal de crisis en el flujo del portal.
 * Los textos ko/ja requieren validación final por hablante nativo antes de
 * usarse con pacientes reales de esos mercados.
 *
 * Correr: php artisan db:seed --class=MentalHealthScreenersSeeder --force
 */
class MentalHealthScreenersSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->instruments() as $def) {
            $instrument = QuestionnaireInstrument::updateOrCreate(
                ['code' => $def['code']],
                [
                    'name' => $def['name'],
                    'short_name' => $def['short'],
                    'version' => '1.0',
                    'form' => 'self',
                    'language' => $def['lang'],
                    'source' => $def['source'],
                    'license_boundary' => 'public_domain',
                    'metadata' => ['scoring' => $def['scoring'], 'crisis_item' => $def['crisis_item'] ?? null],
                    'is_active' => true,
                ]
            );

            $sub = QuestionnaireSubdomain::updateOrCreate(
                ['instrument_id' => $instrument->id, 'code' => $def['code'].'_main'],
                [
                    'domain_code' => 'mh',
                    'domain_name' => $def['domain'],
                    'name' => $def['name'],
                    'label' => $def['label'],
                    'kind' => 'general',
                    'item_count' => count($def['items']),
                    'sort_order' => 1,
                    'start_points' => [['age_min' => 0, 'age_max' => null, 'start_item' => 1]],
                    'is_problem_behavior' => false,
                    'separate_index' => false,
                ]
            );

            foreach ($def['items'] as $i => $text) {
                QuestionnaireItem::updateOrCreate(
                    ['subdomain_id' => $sub->id, 'number' => $i + 1],
                    ['text' => $text, 'scale' => $def['scale'], 'help' => null, 'sort_order' => $i + 1]
                );
            }

            $this->command?->info("✓ {$def['code']} ({$def['lang']}) — ".count($def['items']).' ítems');
        }
    }

    private function instruments(): array
    {
        $phq9 = [
            'es' => [
                'Poco interés o placer en hacer las cosas',
                'Se ha sentido decaído(a), deprimido(a) o sin esperanzas',
                'Dificultad para quedarse dormido(a), permanecer dormido(a), o ha dormido demasiado',
                'Se ha sentido cansado(a) o con poca energía',
                'Sin apetito o ha comido en exceso',
                'Se ha sentido mal con usted mismo(a) — o que es un fracaso o que ha quedado mal con usted o con su familia',
                'Dificultad para concentrarse en cosas como leer el periódico o ver televisión',
                'Se ha movido o hablado tan lento que otras personas podrían notarlo — o lo contrario: tan inquieto(a) o agitado(a) que se ha estado moviendo mucho más de lo normal',
                'Pensamientos de que estaría mejor muerto(a) o de lastimarse de alguna manera',
            ],
            'ko' => [
                '일 또는 여가 활동을 하는 데 흥미나 즐거움을 느끼지 못함',
                '기분이 가라앉거나, 우울하거나, 희망이 없다고 느낌',
                '잠들기 어렵거나 자주 깸, 혹은 잠을 너무 많이 잠',
                '피곤하다고 느끼거나 기운이 거의 없음',
                '입맛이 없거나 과식을 함',
                '내 자신이 나쁜 사람이라고 느끼거나, 실패자라고 느끼거나, 나 또는 내 가족을 실망시켰다고 느낌',
                '신문을 읽거나 텔레비전을 보는 것과 같은 일에 집중하기 어려움',
                '다른 사람들이 눈치챌 정도로 말과 행동이 느려짐 — 또는 반대로 너무 안절부절못해서 평소보다 많이 돌아다니고 서성거림',
                '차라리 죽는 것이 낫겠다고 생각하거나, 어떤 식으로든 자신을 해칠 것 같다는 생각을 함',
            ],
            'ja' => [
                '物事に対してほとんど興味がない、または楽しめない',
                '気分が落ち込む、憂うつになる、または絶望的な気持ちになる',
                '寝つきが悪い、途中で目がさめる、または逆に眠り過ぎる',
                '疲れた感じがする、または気力がない',
                'あまり食欲がない、または食べ過ぎる',
                '自分はダメな人間だ、人生の敗北者だと気に病む、または自分自身あるいは家族に申し訳がないと感じる',
                '新聞を読む、またはテレビを見ることなどに集中することが難しい',
                '他人が気づくぐらいに動きや話し方が遅くなる、あるいは反対に、そわそわしたり落ちつかず、ふだんよりも動き回ることがある',
                '死んだ方がましだ、あるいは自分を何らかの方法で傷つけようと思ったことがある',
            ],
        ];

        $gad7 = [
            'es' => [
                'Sentirse nervioso(a), intranquilo(a) o con los nervios de punta',
                'No poder dejar de preocuparse o no poder controlar la preocupación',
                'Preocuparse demasiado por diferentes cosas',
                'Dificultad para relajarse',
                'Estar tan inquieto(a) que es difícil permanecer sentado(a) tranquilamente',
                'Molestarse o ponerse irritable fácilmente',
                'Sentir miedo como si algo terrible fuera a pasar',
            ],
            'ko' => [
                '초조하거나 불안하거나 조마조마하게 느낀다',
                '걱정하는 것을 멈추거나 조절할 수가 없다',
                '여러 가지 것들에 대해 걱정을 너무 많이 한다',
                '편하게 있기가 어렵다',
                '너무 안절부절못해서 가만히 있기가 힘들다',
                '쉽게 짜증이 나거나 쉽게 성을 내게 된다',
                '마치 끔찍한 일이 생길 것처럼 두려움을 느낀다',
            ],
            'ja' => [
                '緊張感、不安感または神経過敏を感じる',
                '心配することを止められない、または心配をコントロールできない',
                'いろいろなことを心配しすぎる',
                'くつろぐことが難しい',
                'じっとしていることができないほど落ち着かない',
                'いらいらしがちであり、怒りっぽい',
                '何か恐ろしいことが起こるのではないかと恐れを感じる',
            ],
        ];

        $k6 = [
            'es' => [
                '¿Se sintió nervioso(a)?',
                '¿Se sintió sin esperanza?',
                '¿Se sintió inquieto(a) o impaciente?',
                '¿Se sintió tan deprimido(a) que nada podía animarle?',
                '¿Sintió que todo le costaba mucho esfuerzo?',
                '¿Se sintió que no valía nada?',
            ],
            'ko' => [
                '신경이 예민하다고 느꼈습니까?',
                '절망적이라고 느꼈습니까?',
                '안절부절못하거나 초조하다고 느꼈습니까?',
                '기분이 너무 가라앉아서 무엇을 해도 나아지지 않는다고 느꼈습니까?',
                '모든 일이 힘들게 느껴졌습니까?',
                '자신이 가치 없는 존재라고 느꼈습니까?',
            ],
            'ja' => [
                '神経過敏に感じましたか',
                '絶望的だと感じましたか',
                'そわそわ、落ち着かなく感じましたか',
                '気分が沈み込んで、何が起こっても気が晴れないように感じましたか',
                '何をするのも骨折りだと感じましたか',
                '自分は価値のない人間だと感じましたか',
            ],
        ];

        $names = [
            'phq9' => ['es' => 'Cuestionario de Salud del Paciente (PHQ-9)', 'ko' => '건강 설문지 (PHQ-9)', 'ja' => 'こころとからだの質問票 (PHQ-9)'],
            'gad7' => ['es' => 'Escala de Ansiedad Generalizada (GAD-7)', 'ko' => '범불안장애 척도 (GAD-7)', 'ja' => '全般性不安障害の質問票 (GAD-7)'],
            'k6' => ['es' => 'Escala de Malestar Psicológico (K6)', 'ko' => '심리적 고통 척도 (K6)', 'ja' => 'こころの状態チェック (K6)'],
        ];
        $domains = ['es' => 'Salud mental', 'ko' => '정신 건강', 'ja' => 'こころの健康'];
        $labels = [
            'phq9' => ['es' => 'Últimas 2 semanas', 'ko' => '지난 2주 동안', 'ja' => 'この2週間'],
            'gad7' => ['es' => 'Últimas 2 semanas', 'ko' => '지난 2주 동안', 'ja' => 'この2週間'],
            'k6' => ['es' => 'Últimos 30 días', 'ko' => '지난 30일 동안', 'ja' => '過去30日間'],
        ];

        $defs = [];
        foreach (['es', 'ko', 'ja'] as $lang) {
            $defs[] = ['code' => "phq9_{$lang}", 'lang' => $lang, 'name' => $names['phq9'][$lang], 'short' => 'PHQ-9',
                'domain' => $domains[$lang], 'label' => $labels['phq9'][$lang], 'items' => $phq9[$lang], 'scale' => 'freq4',
                'source' => 'Spitzer/Kroenke — dominio público', 'scoring' => 'sum_0_27_cut_5_10_15_20', 'crisis_item' => 9];
            $defs[] = ['code' => "gad7_{$lang}", 'lang' => $lang, 'name' => $names['gad7'][$lang], 'short' => 'GAD-7',
                'domain' => $domains[$lang], 'label' => $labels['gad7'][$lang], 'items' => $gad7[$lang], 'scale' => 'freq4',
                'source' => 'Spitzer — dominio público', 'scoring' => 'sum_0_21_cut_5_10_15'];
            $defs[] = ['code' => "k6_{$lang}", 'lang' => $lang, 'name' => $names['k6'][$lang], 'short' => 'K6',
                'domain' => $domains[$lang], 'label' => $labels['k6'][$lang], 'items' => $k6[$lang], 'scale' => 'k6',
                'source' => 'Kessler — libre', 'scoring' => 'sum_0_24_cut_13'];
        }

        return $defs;
    }
}
