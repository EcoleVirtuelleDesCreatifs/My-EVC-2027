<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** SQLite prend une colonne inconnue entre guillemets pour du texte : seul MySQL s'en plaint, donc en ligne. */
class ColonnesReellesTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_pages_de_chiffres_ne_lisent_que_des_colonnes_existantes(): void
    {
        $this->seedBase();
        $this->actingAs($this->makeStaff('Super Administrateur'));
        $connues = collect(Schema::getTables())->pluck('name')->flatMap(fn ($t) => [$t, ...Schema::getColumnListing($t)])->flip();
        $inconnues = [];
        DB::listen(function ($q) use (&$inconnues, $connues) {
            preg_match_all('/ as "([^"]+)"/', $q->sql, $alias);
            preg_match_all('/"([^"]+)" (?:is (?:not )?null|in \(|[=<>!]+ )/', $q->sql, $m);
            foreach (array_diff($m[1], $alias[1]) as $c) {
                $connues->has($c) || $c === 'latestOfMany' || $c === 'id_aggregate' ?: $inconnues[$c] = $q->sql;
            }
        });
        foreach (['admin.dashboard', 'admin.chiffres', 'admin.contacts'] as $r) {
            $this->get(route($r))->assertOk();
        }
        $this->assertSame([], $inconnues);
    }
}
