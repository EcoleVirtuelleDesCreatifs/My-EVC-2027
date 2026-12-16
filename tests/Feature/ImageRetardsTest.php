<?php

namespace Tests\Feature;

use App\Livewire\Admin\Disponibilite;
use App\Models\Assignment;
use App\Models\Formation;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ImageRetardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_retards_classes_dans_la_formation_du_projet(): void
    {
        $s = $this->makeStudent(['DG', 'CM']);
        $aJour = $this->makeStudent(['DG']);
        $project = fn ($code, $title) => Project::create(['formation_id' => Formation::where('code', $code)->value('id'), 'title' => $title, 'type' => 'Projet', 'brief' => 'x', 'published' => true]);
        $dg = $project('DG', 'Logo');
        $give = fn ($p, $st, $days, $status = 'afaire') => Assignment::create(['project_id' => $p->id, 'student_id' => $st->id, 'due_on' => now()->addDays($days), 'status' => $status]);
        $give($dg, $s, -5);
        $give($project('DG', 'Affiche'), $s, -2);
        $give($project('CM', 'Calendrier'), $s, -1, 'valide')->submissions()->create(['message' => 'Rendu']);
        $give($dg, $aJour, 3);

        Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(Disponibilite::class)
            ->assertViewHas('retards', [])->set('imageRetards', true)->assertSee('evcLateImage', false)
            ->assertViewHas('retards', function ($r) use ($s) {
                $r = collect($r)->keyBy('code');

                return count($r['DG']['etudiants']) === 1 && $r['CM']['etudiants'] === []
                    && array_diff_key($r['DG']['etudiants'][0], ['photo' => 1]) === ['nom' => $s->user->name, 'projet' => 'Logo', 'autres' => 1, 'jours' => 5];
            });
    }

    public function test_liste_reservee_aux_comptes_actives_ayant_publie_un_projet(): void
    {
        $p = Project::create(['formation_id' => Formation::where('code', 'DG')->value('id'), 'title' => 'Logo', 'type' => 'Projet', 'brief' => 'x', 'published' => true]);
        $make = function (string $name, bool $publie, array $user = []) use ($p) {
            $s = $this->makeStudent(['DG']);
            $s->user->forceFill(['name' => $name] + $user)->save();
            $a = Assignment::create(['project_id' => $p->id, 'student_id' => $s->id, 'due_on' => now()->subDay(), 'status' => $publie ? 'reprendre' : 'afaire']);
            if ($publie) {
                $a->submissions()->create(['message' => 'Rendu']);
            }
        };
        $make('Awa Publie', true);
        $make('Koffi SansProjet', false);
        $make('Yao NonActive', true, ['email_verified_at' => null]);
        $make('Mariam Suspendue', true, ['status' => 'suspendu']);

        Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(Disponibilite::class)
            ->assertSee('Awa Publie')->assertDontSee('Koffi SansProjet')->assertDontSee('Yao NonActive')->assertDontSee('Mariam Suspendue')
            ->assertSee('encore publié aucun projet')->set('imageRetards', true)
            ->assertViewHas('retards', fn ($r) => collect($r)->flatMap->etudiants->pluck('nom')->all() === ['Awa Publie']);
    }
}
