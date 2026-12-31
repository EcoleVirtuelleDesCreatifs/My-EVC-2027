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
        $colonnes = collect(Schema::getTables())->pluck('name')->mapWithKeys(fn ($t) => [$t => Schema::getColumnListing($t)]);
        $inconnues = [];
        DB::listen(function ($q) use (&$inconnues, $colonnes) {
            // Requêtes simples, sur une seule table : chaque colonne citée dans le filtre doit lui appartenir.
            if (substr_count($q->sql, 'from ') !== 1 || str_contains($q->sql, ' join ') || ! preg_match('/from "(\w+)" where (.*)$/', $q->sql, $m)) {
                return;
            }
            $filtre = preg_split('/ (?:group|order) by /', $m[2])[0];
            preg_match_all('/(?<!\.)"(\w+)"(?!\.)/', $filtre, $c);
            foreach (array_diff($c[1], $colonnes[$m[1]] ?? []) as $absente) {
                $inconnues[] = $m[1].'.'.$absente;
            }
        });
        foreach (['admin.dashboard', 'admin.chiffres', 'admin.contacts'] as $r) {
            $this->get(route($r))->assertOk();
        }
        $this->assertSame([], $inconnues);
    }
}
