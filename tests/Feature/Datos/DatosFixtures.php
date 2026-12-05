<?php

namespace Tests\Feature\Datos;

use App\Models\Doctor;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Datos ficticios compartidos por las pruebas de calidad de datos. */
trait DatosFixtures
{
    protected Organization $org;

    protected User $doctorUser;

    protected Doctor $doctor;

    /** @var list<string> */
    private array $outDirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::forceCreate(['name' => 'Org', 'slug' => 'org-'.Str::random(5), 'status' => 'active']);
        [$this->doctorUser, $this->doctor] = $this->makeDoctor();
    }

    protected function tearDown(): void
    {
        foreach ($this->outDirs as $dir) {
            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }
        parent::tearDown();
    }

    /** @return array{0: User, 1: Doctor} */
    protected function makeDoctor(?int $orgId = null): array
    {
        $orgId ??= $this->org->id;
        $user = User::factory()->create(['current_organization_id' => $orgId, 'is_active' => true, 'is_onboarding_complete' => true]);
        $user->assignRole('Médico');
        DB::table('organization_user')->insertOrIgnore(['organization_id' => $orgId, 'user_id' => $user->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);

        return [$user, Doctor::factory()->create(['organization_id' => $orgId, 'user_id' => $user->id])];
    }

    protected function makeUser(string $role, ?int $orgId = null): User
    {
        $orgId ??= $this->org->id;
        $user = User::factory()->create(['current_organization_id' => $orgId, 'is_active' => true, 'is_onboarding_complete' => true]);
        $user->assignRole($role);
        DB::table('organization_user')->insertOrIgnore(['organization_id' => $orgId, 'user_id' => $user->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    protected function patient(array $attrs = []): int
    {
        return DB::table('patients')->insertGetId($attrs + [
            'legacy_id' => null, 'organization_id' => $this->org->id, 'public_id' => (string) Str::ulid(),
            'first_name' => 'ANA', 'paternal_last_name' => 'PRUEBA', 'sex' => 'F', 'is_multiple_birth' => 0,
            'nationality' => 'Mexicana', 'preferred_language' => 'es',
            'created_by_user_id' => $this->doctorUser->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function link(int $patientId, int $userId, string $role = 'owner'): void
    {
        DB::table('doctor_patient')->insert(['patient_id' => $patientId, 'user_id' => $userId, 'role' => $role, 'access_granted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function consultation(int $patientId, array $attrs = []): int
    {
        return DB::table('consultations')->insertGetId($attrs + [
            'organization_id' => $this->org->id, 'patient_id' => $patientId, 'doctor_id' => $this->doctor->id,
            'consulted_at' => now()->subMonth(), 'created_by_user_id' => $this->doctorUser->id,
            'created_at' => now()->subMonth(), 'updated_at' => now()->subMonth(),
        ]);
    }

    protected function outDir(): string
    {
        $dir = storage_path('framework/testing/datos-'.Str::random(8));

        return $this->outDirs[] = $dir;
    }
}
