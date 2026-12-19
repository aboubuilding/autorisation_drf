<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Process;
use Tests\{Donnees, TestCase};

/** Plusieurs processus réels numérotent en même temps : ni doublon ni trou (RG02). */
class ConcurrenceTest extends TestCase
{
    use DatabaseMigrations, Donnees;

    public function test_numerotation_concurrente(): void
    {
        $this->seed(DatabaseSeeder::class);
        $type = $this->type();
        $env = ['APP_ENV' => 'testing', 'DB_DATABASE' => 'autorisation_drf_test', 'DB_CONNECTION' => 'mysql'];
        $pool = Process::pool(function ($pool) use ($type, $env) {
            foreach (range(1, 6) as $i) {
                $pool->path(base_path())->env($env)->timeout(90)->command([PHP_BINARY, 'tests/concurrence.php', (string) $type->id, '10']);
            }
        })->start()->wait();

        $numeros = [];
        foreach (range(0, 5) as $i) {
            $this->assertTrue($pool[$i]->successful(), $pool[$i]->errorOutput().$pool[$i]->output());
            $numeros = array_merge($numeros, array_map('intval', array_filter(explode("\n", $pool[$i]->output()))));
        }
        sort($numeros);
        $this->assertSame(range(1, 60), $numeros);
    }
}
