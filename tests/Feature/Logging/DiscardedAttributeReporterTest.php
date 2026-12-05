<?php

namespace Tests\Feature\Logging;

use App\Logging\DiscardedAttributeReporter;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * H-017: en PROD el descarte silencioso de atributos queda en laravel.log
 * (modelo + nombres, sin valores) en vez de lanzar o pasar desapercibido.
 */
class DiscardedAttributeReporterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DiscardedAttributeReporter::flush();
        Model::handleDiscardedAttributeViolationUsing(new DiscardedAttributeReporter);
    }

    protected function tearDown(): void
    {
        Model::handleDiscardedAttributeViolationUsing(null);
        DiscardedAttributeReporter::flush();
        parent::tearDown();
    }

    public function test_discard_is_logged_with_attribute_names_only_and_does_not_throw(): void
    {
        Log::spy();

        $model = (new DiscardTestModel)->fill(['name' => 'Ana', 'email_verified_at' => 'VALOR-SENSIBLE']);

        $this->assertSame('Ana', $model->name);
        $this->assertNull($model->email_verified_at);

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) {
            return $message === 'eloquent.discarded_attributes'
                && $context === ['model' => DiscardTestModel::class, 'attributes' => ['email_verified_at']]
                && ! str_contains(json_encode($context), 'VALOR-SENSIBLE');
        });
    }

    public function test_same_discard_is_logged_once_per_process(): void
    {
        Log::spy();

        (new DiscardTestModel)->fill(['name' => 'a', 'extra' => 1]);
        (new DiscardTestModel)->fill(['name' => 'b', 'extra' => 2]);

        Log::shouldHaveReceived('warning')->once();
    }

    public function test_totally_guarded_model_still_throws(): void
    {
        $this->expectException(MassAssignmentException::class);

        (new TotallyGuardedTestModel)->fill(['name' => 'x']);
    }
}

class DiscardTestModel extends Model
{
    protected $fillable = ['name'];
}

class TotallyGuardedTestModel extends Model
{
    protected $guarded = ['*'];
}
