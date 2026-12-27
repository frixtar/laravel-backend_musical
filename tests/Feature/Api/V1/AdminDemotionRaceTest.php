<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Regresión: dos administradores que se quitan autoridad mutuamente a la vez no
 * pueden dejar el sistema sin administradores activos.
 *
 * Necesita concurrencia real: el fallo dependía de cómo PostgreSQL reevalúa una
 * consulta bloqueante en READ COMMITTED. Cada petición corre en su propio proceso
 * PHP (tests/Support/concurrent-request.php). Un disparador de prueba pausa la
 * primera transacción después de su escritura y antes del commit, para que la
 * segunda petición se solape con ella.
 *
 * Sin DatabaseTransactions: los procesos solo ven datos confirmados. Todo lo que
 * crea el test se borra en tearDown.
 */
#[Group('concurrency')]
class AdminDemotionRaceTest extends TestCase
{
    private const EMAIL_DOMAIN = '@carrera-admin.test';

    private const PAUSE_SECONDS = 3;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql' || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requiere PostgreSQL y proc_open.');
        }

        $this->seed(RoleAndPermissionSeeder::class);
        $this->cleanUp();
        DB::unprepared(sprintf(<<<'SQL'
            CREATE SEQUENCE test_race_once;
            CREATE FUNCTION test_race_pause() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              IF nextval('test_race_once') = 1 THEN
                PERFORM pg_sleep(%d);
              END IF;
              RETURN NULL;
            END $$;
            CREATE TRIGGER test_race_pause_roles AFTER DELETE ON model_has_roles
              FOR EACH STATEMENT EXECUTE FUNCTION test_race_pause();
            SQL, self::PAUSE_SECONDS));
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->cleanUp();
        }

        parent::tearDown();
    }

    public function test_overlapping_demotions_keep_one_active_admin(): void
    {
        [$first, $second] = $this->overlap(
            ['PUT', 'roles', '{"roles":["reader"]}'],
            ['PUT', 'roles', '{"roles":["reader"]}'],
        );

        $this->assertSame([200, 422], [$first, $second]);
        $this->assertSame(1, $this->activeAdmins());
    }

    public function test_deactivation_overlapping_a_demotion_keeps_one_active_admin(): void
    {
        [$first, $second] = $this->overlap(
            ['PUT', 'roles', '{"roles":["reader"]}'],
            ['PATCH', 'status', '{"is_active":false}'],
        );

        $this->assertSame([200, 422], [$first, $second]);
        $this->assertSame(1, $this->activeAdmins());
    }

    /**
     * A ejecuta $firstOp sobre B (se pausa antes del commit) y, mientras tanto,
     * B ejecuta $secondOp sobre A.
     *
     * @param  array{string, string, string}  $firstOp
     * @param  array{string, string, string}  $secondOp
     * @return array{int, int}
     */
    private function overlap(array $firstOp, array $secondOp): array
    {
        $this->skipIfOtherActiveAdminsExist();

        $a = User::factory()->withRole(RoleName::Admin)->create(['email' => 'a'.self::EMAIL_DOMAIN]);
        $b = User::factory()->withRole(RoleName::Admin)->create(['email' => 'b'.self::EMAIL_DOMAIN]);
        $tokenA = $a->createToken('carrera')->plainTextToken;
        $tokenB = $b->createToken('carrera')->plainTextToken;

        $one = $this->start($firstOp, $b, $tokenA);
        $this->assertTrue($this->waitFor("wait_event = 'PgSleep'"), 'La primera petición no llegó a la pausa.');

        $two = $this->start($secondOp, $a, $tokenB);
        $this->assertTrue($this->waitFor("wait_event_type = 'Lock'"), 'La segunda petición no esperó al candado.');

        return [$this->finish($one), $this->finish($two)];
    }

    /**
     * @param  array{string, string, string}  $op
     * @return array{resource, array<int, resource>}
     */
    private function start(array $op, User $target, string $token): array
    {
        [$method, $path, $body] = $op;
        $process = proc_open(
            [PHP_BINARY, base_path('tests/Support/concurrent-request.php'), $method, "/api/v1/admin/users/{$target->id}/{$path}", $token, $body],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);

        return [$process, $pipes];
    }

    /**
     * @param  array{resource, array<int, resource>}  $handle
     */
    private function finish(array $handle): int
    {
        [$process, $pipes] = $handle;
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        proc_close($process);

        $this->assertMatchesRegularExpression('/^\d{3}$/', $stdout, 'Salida del proceso: '.$stdout.$stderr);

        return (int) $stdout;
    }

    private function waitFor(string $condition): bool
    {
        for ($i = 0; $i < 100; $i++) {
            $found = DB::selectOne(
                "SELECT count(*) AS c FROM pg_stat_activity WHERE datname = current_database() AND {$condition}"
            );

            if ($found !== null && (int) $found->c > 0) {
                return true;
            }

            usleep(50_000);
        }

        return false;
    }

    private function activeAdmins(): int
    {
        return User::query()
            ->where('email', 'like', '%'.self::EMAIL_DOMAIN)
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', RoleName::Admin->value))
            ->count();
    }

    /**
     * Con otro administrador activo en la base de datos ambas peticiones serían
     * válidas y el test no probaría nada.
     */
    private function skipIfOtherActiveAdminsExist(): void
    {
        $others = User::query()
            ->where('email', 'not like', '%'.self::EMAIL_DOMAIN)
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', RoleName::Admin->value))
            ->exists();

        if ($others) {
            $this->markTestSkipped('La base de datos de pruebas ya tiene administradores activos confirmados.');
        }
    }

    private function cleanUp(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS test_race_pause_roles ON model_has_roles;
            DROP FUNCTION IF EXISTS test_race_pause();
            DROP SEQUENCE IF EXISTS test_race_once;
            SQL);

        $ids = User::query()->where('email', 'like', '%'.self::EMAIL_DOMAIN)->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $ids)->delete();
            DB::table('model_has_roles')->where('model_type', User::class)->whereIn('model_id', $ids)->delete();
            DB::table('users')->whereIn('id', $ids)->delete();
        }
    }
}
