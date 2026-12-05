<?php

namespace Tests\Feature\Admin;

use App\Domain\Identity\Services\RedisSessionRevoker;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Barrido de sesiones de force-logout contra un Redis REAL, con las sesiones
 * escritas por el mismo handler que usa PROD (SESSION_DRIVER=redis): así la
 * llave y la doble serialización son las de verdad, no una simulación.
 */
class RedisSessionRevokerTest extends TestCase
{
    /** @var array<int, string> */
    private array $ids = [];

    private string $loginKey;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::connection(config('session.connection'))->ping();
        } catch (\Throwable $e) {
            $this->markTestSkipped('Redis no disponible en el entorno de test: '.$e->getMessage());
        }

        // Prefijo propio: el test nunca toca llaves de otra cosa.
        config(['session.prefix' => 'exclie_test_revoker_'.Str::lower(Str::random(6)).':']);
        $this->loginKey = 'login_web_'.sha1(SessionGuard::class);
    }

    protected function tearDown(): void
    {
        if (isset($this->ids) && $this->ids !== []) {
            $handler = $this->handler();
            foreach ($this->ids as $id) {
                $handler->destroy($id);
            }
        }

        parent::tearDown();
    }

    private function handler(): \SessionHandlerInterface
    {
        return app('session')->driver('redis')->getHandler();
    }

    private function sesion(array $atributos): string
    {
        $id = Str::random(40);
        $this->handler()->write($id, serialize($atributos));
        $this->ids[] = $id;

        return $id;
    }

    public function test_borra_solo_las_sesiones_del_usuario(): void
    {
        $a = $this->sesion(['_token' => 'x', $this->loginKey => 9101]);
        $b = $this->sesion([$this->loginKey => 9101, '_flash' => ['old' => [], 'new' => []]]);
        $otro = $this->sesion([$this->loginKey => 9102]);
        $invitado = $this->sesion(['_token' => 'y']);

        $killed = app(RedisSessionRevoker::class)->revokeFor(9101);

        $this->assertSame(2, $killed);
        $this->assertSame('', $this->handler()->read($a));
        $this->assertSame('', $this->handler()->read($b));
        $this->assertNotSame('', $this->handler()->read($otro));
        $this->assertNotSame('', $this->handler()->read($invitado));
    }

    public function test_sin_sesiones_devuelve_cero_sin_error(): void
    {
        $this->assertSame(0, app(RedisSessionRevoker::class)->revokeFor(9199));
    }

    public function test_recorre_el_cursor_completo_con_lotes_chicos(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->sesion([$this->loginKey => 9103]);
        }
        $this->sesion([$this->loginKey => 9104]);

        // count=2 obliga a varias vueltas del cursor.
        $this->assertSame(7, app(RedisSessionRevoker::class)->revokeFor(9103, 2));
    }

    public function test_ignora_valores_que_no_son_sesion(): void
    {
        $id = Str::random(40);
        // Valor con la llave de sesión pero que no es una sesión serializada.
        $this->handler()->write($id, 'no-es-serializado');
        $this->ids[] = $id;

        $this->assertSame(0, app(RedisSessionRevoker::class)->revokeFor(9105));
        $this->assertSame('no-es-serializado', $this->handler()->read($id));
    }
}
