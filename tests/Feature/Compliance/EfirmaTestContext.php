<?php

namespace Tests\Feature\Compliance;

use App\Domain\Signing\Services\OcspChecker;
use App\Models\UserCustomization;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\Feature\Clinical\Quality\QualityTestContext;

/**
 * Médico con e.firma de PRUEBA del SAT (AAA010101AAA, tests/fixtures/efirma) subida y desbloqueada. Los certificados
 * vencieron en 2021: la fecha se fija en 2019. OCSP sustituido por un doble ($this->ocspResult).
 */
trait EfirmaTestContext
{
    use QualityTestContext;

    public string $ocspResult = 'good';

    protected string $fx;

    protected function setUpEfirma(): void
    {
        Carbon::setTestNow('2019-06-01 10:00:00');
        $this->setUpQualityContext();
        Role::findOrCreate('Paciente', 'web');
        config(['signing.custodian' => 'local', 'signing.verify_chain' => false, 'signing.bind_session' => false]);
        $this->fx = base_path('tests/fixtures/efirma');
        $test = $this;
        $this->app->instance(OcspChecker::class, new class($test) extends OcspChecker
        {
            public function __construct(private $t) {}

            public function check(string $certPem, ?string $issuerPem): string
            {
                return $this->t->ocspResult;
            }
        });
        $this->doctor->update(['rfc' => 'AAA010101AAA', 'professional_license' => '1234567', 'institution' => 'UNAM',
            'consultory_address' => 'Av. Prueba 100, Chihuahua', 'specialty' => null]);
        UserCustomization::create(['user_id' => $this->doctor->id, 'ux_overrides' => ['compliance_2026' => true]]);
        $this->doctor->unsetRelation('customization');
    }

    protected function uploadEfirma(): void
    {
        $this->actingAs($this->doctor)->post(route('v2.settings.efirma.store'), [
            'cer' => UploadedFile::fake()->createWithContent('e.cer', file_get_contents("{$this->fx}/FIEL_AAA010101AAA_certificate.cer")),
            'key' => UploadedFile::fake()->createWithContent('e.key', file_get_contents("{$this->fx}/FIEL_AAA010101AAA_private_key.key")),
            'password' => '12345678a',
            'acepta_custodia' => '1',
        ])->assertSessionHasNoErrors();
    }

    /** Sube y desbloquea; devuelve el valor de la cookie de la ventana de firma. */
    protected function unlockEfirma(): string
    {
        $this->uploadEfirma();
        $res = $this->actingAs($this->doctor)->post(route('v2.settings.efirma.unlock'), ['password' => '12345678a']);
        $res->assertSessionHasNoErrors();

        return $res->getCookie(config('signing.unlock_cookie'), false)->getValue();
    }

    /** Cliente con la ventana de firma abierta. */
    protected function signing(string $cookie, $user = null)
    {
        return $this->withCredentials()->withUnencryptedCookie(config('signing.unlock_cookie'), $cookie)->actingAs($user ?? $this->doctor);
    }
}
