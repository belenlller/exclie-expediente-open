<?php

namespace Tests\Feature;

use App\Models\QuestionnaireInstrument;
use App\Models\QuestionnaireItem;
use App\Models\QuestionnaireSubdomain;
use Database\Seeders\QuestionnaireDemoInstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El instrumento ficticio de demostración carga la estructura que usa el motor de cuestionarios
 * (subdominios adaptativos, reactivos Sí/No y secciones de conducta como índice separado).
 */
class QuestionnaireDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private function instrumentSubdomainIds()
    {
        $instrument = QuestionnaireInstrument::where('code', 'demo_adaptativo')->firstOrFail();

        return QuestionnaireSubdomain::where('instrument_id', $instrument->id)->pluck('id');
    }

    public function test_carga_el_instrumento_de_demostracion(): void
    {
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);

        $instrument = QuestionnaireInstrument::where('code', 'demo_adaptativo')->firstOrFail();
        $subIds = $this->instrumentSubdomainIds();

        // 3 subdominios adaptativos + 2 secciones de conducta = 5.
        $this->assertSame(5, $subIds->count());
        $this->assertSame(29, QuestionnaireItem::whereIn('subdomain_id', $subIds)->count());
        $this->assertSame(1, QuestionnaireItem::whereIn('subdomain_id', $subIds)->where('scale', 'yes_no')->count());

        $this->assertSame(3, QuestionnaireSubdomain::whereIn('id', $subIds)->where('kind', 'adaptive')->count());
        $this->assertSame(2, QuestionnaireSubdomain::whereIn('id', $subIds)->where('kind', 'problem_behavior')->count());

        $pb = QuestionnaireSubdomain::whereIn('id', $subIds)->where('kind', 'problem_behavior')->get();
        foreach ($pb as $section) {
            $this->assertTrue($section->is_problem_behavior);
            $this->assertTrue($section->separate_index);
            $this->assertTrue($section->reverse_meaning);
            $this->assertTrue($section->excluded_from_abc);
        }

        $this->assertSame(2, $instrument->basal_pre_start_value);
        $this->assertTrue($instrument->basal_pre_start_pending_validation);
        $this->assertSame(5, $instrument->ceiling_consecutive_zeros);
        $this->assertSame('raw_scores_only', $instrument->license_boundary);
    }

    public function test_los_textos_son_de_demostracion(): void
    {
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);

        $textos = QuestionnaireItem::whereIn('subdomain_id', $this->instrumentSubdomainIds())->pluck('text');
        $this->assertNotEmpty($textos);
        foreach ($textos as $texto) {
            $this->assertMatchesRegularExpression('/^(Reactivo|Conducta) de demostración [A-Z]+-\d+\.$/u', $texto);
        }
    }

    public function test_el_seeder_es_idempotente(): void
    {
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);

        $subIds = $this->instrumentSubdomainIds();

        $this->assertSame(1, QuestionnaireInstrument::where('code', 'demo_adaptativo')->count());
        $this->assertSame(5, $subIds->count());
        $this->assertSame(29, QuestionnaireItem::whereIn('subdomain_id', $subIds)->count());
    }
}
