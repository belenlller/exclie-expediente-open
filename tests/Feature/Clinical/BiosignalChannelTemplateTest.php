<?php

namespace Tests\Feature\Clinical;

use App\Jobs\ProcessBiosignalJob;
use App\Models\BiosignalChannelTemplate;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

class BiosignalChannelTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
    }

    private function detect(string $processedJson, string $fileType): string
    {
        $job = new ProcessBiosignalJob(0);
        $m = new ReflectionMethod($job, 'detectSpecialty');
        $m->setAccessible(true);

        return $m->invoke($job, $processedJson, $fileType);
    }

    private function channels(array $names): string
    {
        return json_encode([
            'channels' => array_map(fn ($n) => ['name' => $n], $names),
        ]);
    }

    public function test_autodetect_eeg_by_channels_even_in_bdf_container(): void
    {
        $eeg = $this->channels(['Fp1-A1', 'F3-A1', 'C3-A1', 'O1-A1', 'Cz-']);
        $this->assertSame('neurologia', $this->detect($eeg, 'bdf'));
    }

    public function test_autodetect_ecg_by_leads_even_in_edf_container(): void
    {
        // El bug histórico: un ECG en contenedor EDF salía como neurología
        // porque la detección era por extensión.
        $ecg = $this->channels(['I', 'II', 'III', 'aVR', 'V1', 'V2', 'V5']);
        $this->assertSame('cardiologia', $this->detect($ecg, 'edf'));
    }

    public function test_autodetect_falls_back_to_extension_when_no_channels(): void
    {
        $empty = json_encode(['channels' => []]);
        $this->assertSame('cardiologia', $this->detect($empty, 'ecg'));
        $this->assertSame('neurologia', $this->detect($empty, 'edf'));
    }

    public function test_templates_are_filtered_by_signal_type_and_org(): void
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $org->id, 'password_changed_at' => now(), 'is_onboarding_complete' => true, 'is_active' => true]);

        BiosignalChannelTemplate::create([
            'user_id' => $user->id, 'organization_id' => $org->id,
            'name' => 'EEG propia', 'signal_type' => 'neurologia',
            'is_shared' => false, 'channels' => ['Fp1-A1'],
        ]);
        BiosignalChannelTemplate::create([
            'user_id' => $user->id, 'organization_id' => $org->id,
            'name' => 'ECG', 'signal_type' => 'cardiologia',
            'is_shared' => true, 'channels' => ['II'],
        ]);

        $neuro = BiosignalChannelTemplate::visibleTo($user)->forSignalType('neurologia')->get();
        $this->assertCount(1, $neuro);
        $this->assertSame('EEG propia', $neuro->first()->name);

        // Un médico de otra organización no ve ninguna
        $otherOrg = Organization::factory()->create();
        $otherUser = User::factory()->create(['current_organization_id' => $otherOrg->id]);
        $this->assertCount(0, BiosignalChannelTemplate::visibleTo($otherUser)->get());
    }

    public function test_store_and_shared_visibility_across_org(): void
    {
        $org = Organization::factory()->create();
        $author = User::factory()->create(['current_organization_id' => $org->id, 'password_changed_at' => now(), 'is_onboarding_complete' => true, 'is_active' => true]);
        $colleague = User::factory()->create(['current_organization_id' => $org->id, 'password_changed_at' => now(), 'is_onboarding_complete' => true, 'is_active' => true]);
        $org->users()->attach([$author->id, $colleague->id], ['role' => 'doctor']);

        $this->actingAs($author)
            ->postJson(route('clinical.biosignals.templates.store'), [
                'name' => 'Montaje compartido',
                'signal_type' => 'neurologia',
                'is_shared' => true,
                'channels' => ['Fp1-A1', 'O2-A2'],
                'filters' => ['enabled' => ['notch' => true], 'sensitivity' => 60],
            ])
            ->assertCreated();

        // El colega ve la compartida y puede borrarla (decisión de producto)
        $template = BiosignalChannelTemplate::first();
        $this->actingAs($colleague)
            ->getJson(route('clinical.biosignals.templates.index', ['signal_type' => 'neurologia']))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Montaje compartido']);

        $this->actingAs($colleague)
            ->deleteJson(route('clinical.biosignals.templates.destroy', ['template' => $template->id]))
            ->assertOk();

        $this->assertSoftDeleted('biosignal_channel_templates', ['id' => $template->id]);
    }

    public function test_private_template_not_deletable_by_others(): void
    {
        $org = Organization::factory()->create();
        $author = User::factory()->create(['current_organization_id' => $org->id, 'password_changed_at' => now(), 'is_onboarding_complete' => true, 'is_active' => true]);
        $colleague = User::factory()->create(['current_organization_id' => $org->id, 'password_changed_at' => now(), 'is_onboarding_complete' => true, 'is_active' => true]);
        $org->users()->attach([$author->id, $colleague->id], ['role' => 'doctor']);

        $priv = BiosignalChannelTemplate::create([
            'user_id' => $author->id, 'organization_id' => $org->id,
            'name' => 'Privada', 'signal_type' => 'neurologia',
            'is_shared' => false, 'channels' => ['Cz-'],
        ]);

        $this->actingAs($colleague)
            ->deleteJson(route('clinical.biosignals.templates.destroy', ['template' => $priv->id]))
            ->assertForbidden();
    }
}
