<?php

namespace Tests\Feature\Eloquent;

use Illuminate\Database\Eloquent\Model;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Tests\TestCase;

/**
 * Familia H-012: `Model::create([...])` / `$modelo->update([...])` con una llave
 * literal fuera de `$fillable`. En PROD el atributo se descarta (solo queda un warning,
 * H-017) y el flujo responde éxito sin guardar el dato.
 *
 * El guard en tiempo de ejecución solo caza los flujos que tienen prueba; este escaneo
 * estático cubre también los que no la tienen. Heurístico: identifica el modelo por el
 * nombre de clase (`User::create`) o de variable (`$user->update` → User).
 *
 * KNOWN: casos ya reportados, pendientes de decisión. No agregar entradas para silenciar un caso nuevo:
 * corregirlo (o justificarlo).
 */
class LiteralMassAssignmentScanTest extends TestCase
{
    private const KNOWN = [
        // Verificar el correo sin prueba de control (invitación por WhatsApp / registro abierto): decisión D-EXCLIE-VERIF.
        'app/Domain/Identity/Actions/CreateInvitationAction.php|User|email_verified_at',
        'app/Http/Controllers/InvitationController.php|User|email_verified_at',
        'app/Http/Controllers/PatientShareController.php|User|email_verified_at',
        // Sin columna en ninguna migración: hacerlo asignable daría error SQL.
        'app/Domain/Scheduling/Actions/CreateInstantTeleconsultationAction.php|Appointment|telemedicine_status',
        // FHIR fuera del alcance de certificación vigente; columnas existen.
        'app/Domain/Clinical/Services/GoogleHealthcareService.php|Patient|fhir_id',
        'app/Domain/Clinical/Services/GoogleHealthcareService.php|Patient|fhir_synced_at',
        // Comando de datos demo, no corre en flujos clínicos.
        'app/Console/Commands/SeedHealthcareData.php|Patient|*',
    ];

    public function test_no_new_literal_mass_assignment_discards_in_app(): void
    {
        $models = $this->modelAttributeRules();
        $this->assertArrayHasKey('User', $models);

        $found = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $path = 'app/'.ltrim(substr($file->getPathname(), strlen(app_path())), '/');
            foreach ($this->literalAssignments(file_get_contents($file->getPathname())) as [$model, $line, $keys]) {
                if (! isset($models[$model])) {
                    continue;
                }
                foreach ($keys as $key) {
                    if ($this->isDiscarded($models[$model], $key)
                        && ! in_array("{$path}|{$model}|{$key}", self::KNOWN, true)
                        && ! in_array("{$path}|{$model}|*", self::KNOWN, true)) {
                        $found[] = "{$path}:{$line} {$model} → {$key}";
                    }
                }
            }
        }

        $this->assertSame([], $found, "Atributos que el modelo descartaría en silencio:\n".implode("\n", $found));
    }

    public function test_scanner_detects_a_discarded_literal_key(): void
    {
        $src = <<<'PHP'
        <?php
        $user = User::create(['name' => 'x', 'email_verified_at' => now()]);
        $user->update(['nested' => ['inner' => 1], 'is_active' => true]);
        PHP;

        $this->assertSame([
            ['User', 2, ['name', 'email_verified_at']],
            ['User', 3, ['nested', 'is_active']],
        ], $this->literalAssignments($src));

        $user = $this->modelAttributeRules()['User'];
        $this->assertTrue($this->isDiscarded($user, 'email_verified_at'));
        $this->assertFalse($this->isDiscarded($user, 'name'));
    }

    /** @return array<string, array{fillable: array<int,string>, guarded: array<int,string>}> */
    private function modelAttributeRules(): array
    {
        $models = [];
        foreach (glob(app_path('Models/{,*/,*/*/}*.php'), GLOB_BRACE) as $f) {
            $class = 'App\\'.str_replace('/', '\\', substr($f, strlen(app_path()) + 1, -4));
            if (! class_exists($class)) {
                continue;
            }
            $r = new ReflectionClass($class);
            if ($r->isAbstract() || ! $r->isSubclassOf(Model::class)) {
                continue;
            }
            $m = $r->newInstanceWithoutConstructor();
            $models[$r->getShortName()] = [
                'fillable' => (fn () => $this->fillable)->call($m),
                'guarded' => (fn () => $this->guarded)->call($m),
            ];
        }

        return $models;
    }

    /** Misma regla que `Model::isFillable()` sin instanciar el modelo. */
    private function isDiscarded(array $rules, string $key): bool
    {
        if (in_array($key, $rules['fillable'], true)) {
            return false;
        }
        if ($rules['fillable'] === []) {
            return $rules['guarded'] === ['*'] || in_array($key, $rules['guarded'], true);
        }

        return true;
    }

    /** @return array<int, array{0: string, 1: int, 2: array<int, string>}> modelo, línea, llaves de primer nivel */
    private function literalAssignments(string $src): array
    {
        $re = '/(?:\b([A-Z]\w+)::(?:create|firstOrCreate|updateOrCreate|make|firstOrNew)\(|\$(?:this->)?(\w+)->(?:update|fill)\()\s*\[/';
        preg_match_all($re, $src, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        $out = [];
        foreach ($matches as $m) {
            $model = ($m[1][0] ?? '') !== '' ? $m[1][0] : ucfirst($m[2][0]);
            $start = $m[0][1] + strlen($m[0][0]) - 1;
            $depth = 0;
            $top = '';
            for ($i = $start, $n = strlen($src); $i < $n; $i++) {
                $c = $src[$i];
                if ($c === '[' || $c === '(') {
                    $depth++;
                } elseif ($c === ']' || $c === ')') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                }
                $top .= ($depth === 1 && $i > $start) ? $c : ' ';
            }
            preg_match_all("/['\"]([a-z_][a-z0-9_]*)['\"]\s*=>/i", $top, $km);
            $out[] = [$model, substr_count(substr($src, 0, $m[0][1]), "\n") + 1, $km[1]];
        }

        return $out;
    }
}
