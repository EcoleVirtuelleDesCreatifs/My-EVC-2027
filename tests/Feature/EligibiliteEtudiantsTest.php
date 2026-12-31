<?php

namespace Tests\Feature;

use App\Livewire\Admin\EtudiantFiche;
use App\Livewire\Admin\Etudiants;
use App\Models\Certificate;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Liste et fiche des étudiants : repère d'éligibilité au certificat, identique au calcul de la page Certificats. */
class EligibiliteEtudiantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_etats_en_cours_eligible_et_certifie(): void
    {
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');
        $s = $this->makeStudent();
        $f = $s->formations->first();
        $e = $s->eligibilite($f);
        $this->assertSame('encours', $e['etat']);
        $this->assertSame($s->certificationChecks($f), $e['checks']);
        $this->assertContains('Formation soldée', $e['manque']);
        Livewire::actingAs($admin)->test(Etudiants::class)->assertSee('Éligibilité en cours')->assertSee('Ce qui manque')->assertSee('Formation soldée')
            ->assertSee('rep-encours', false)->assertSee('width:104px', false);
        Livewire::actingAs($admin)->test(EtudiantFiche::class, ['student' => $s])->assertSee('Éligibilité au certificat')->assertSee('Tous les projets validés');

        $pret = new class extends Student
        {
            protected $table = 'students';

            public function certificationChecks(\App\Models\Formation $f): array
            {
                return ['Formation soldée' => true, 'Tous les projets validés' => true];
            }
        };
        $pret->setRelation('certificates', collect())->setRelation('formations', $s->formations);
        $this->assertSame('Éligible au certificat', $pret->eligibilite($f)['libelle']);
        $this->assertSame('eligible', $pret->repereEligibilite()['etat']);
        $pret->setRelation('certificates', collect([new Certificate(['formation_id' => $f->id])]));
        $this->assertSame('certifie', $pret->repereEligibilite()['etat']);
    }
}
