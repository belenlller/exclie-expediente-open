<?php

namespace Tests\Feature;

use App\Domain\Clinical\Actions\FlattenConsultationForSinbaAction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * M-005 — CURPPRESTADOR (var 3 GIIS-B015). El export SINBA lee la CURP del
 * médico de `users.curp`; antes solo se capturaba en el onboarding, así que los
 * médicos existentes no tenían forma de registrarla. Ahora se edita en /v2/profile.
 */
class DoctorCurpProfileTest extends TestCase
{
    use DatabaseTransactions;

    private const CURP = 'XXXX800101HCHXXX04';

    private function doctor(array $attrs = []): User
    {
        return User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true] + $attrs);
    }

    private function patchProfile(User $user, array $data)
    {
        return $this->actingAs($user)->patch(route('v2.profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
        ] + $data);
    }

    public function test_el_medico_captura_su_curp_normalizada_y_llega_al_export_sinba(): void
    {
        $user = $this->doctor();

        $this->patchProfile($user, ['curp' => '  '.strtolower(self::CURP).' '])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame(self::CURP, $user->curp);

        $consultation = (object) ['doctor' => (object) ['user' => $user]];
        $row = app(FlattenConsultationForSinbaAction::class)->execute($consultation);
        $this->assertSame(self::CURP, $row['prestador']['curp']);
    }

    public function test_rechaza_curp_con_formato_invalido(): void
    {
        $user = $this->doctor();

        // El último: estructura correcta pero dígito verificador equivocado (el correcto es 4).
        foreach (['ABC', 'XXXX800101HCHXXX0', 'XXXX800101ZCHXXX09', '1XXX800101HCHXXX09', 'XXXX800101HCHXXX09'] as $bad) {
            $this->patchProfile($user, ['curp' => $bad])->assertSessionHasErrors('curp');
        }

        $this->assertNull($user->fresh()->curp);
    }

    public function test_un_update_sin_curp_conserva_la_existente_y_su_verificacion(): void
    {
        $user = $this->doctor();
        $user->forceFill(['curp' => self::CURP, 'curp_verified_at' => now()])->save();

        $this->patchProfile($user, ['institution' => 'Hospital X'])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame(self::CURP, $user->curp);
        $this->assertNotNull($user->curp_verified_at);
    }

    public function test_cambiar_la_curp_invalida_la_verificacion_previa(): void
    {
        $user = $this->doctor();
        $user->forceFill(['curp' => self::CURP, 'curp_verified_at' => now()])->save();

        $this->patchProfile($user, ['curp' => 'XXXX800101MCHXXX04'])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('XXXX800101MCHXXX04', $user->curp);
        $this->assertNull($user->curp_verified_at);
    }

    public function test_el_perfil_expone_la_curp(): void
    {
        $user = $this->doctor();
        $user->forceFill(['curp' => self::CURP])->save();

        $this->actingAs($user)->get(route('v2.profile.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('profileData.curp', self::CURP));
    }
}
