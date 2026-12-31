<?php

namespace Tests\Feature;

use App\Livewire\Admin\Candidatures;
use App\Models\Candidature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AnciensDossiersTest extends TestCase
{
    use RefreshDatabase;

    private function dossier(string $nom, int $jours, string $stage = 'recue'): void
    {
        $c = Candidature::create(['reference' => Candidature::nextReference(), 'first_name' => 'Awa', 'last_name' => $nom, 'email' => strtolower($nom).'@example.test', 'phone' => '0700000000', 'formations' => ['DG'], 'answers' => [], 'stage' => $stage]);
        $c->forceFill(['created_at' => now()->subDays($jours)])->save();
    }

    public function test_les_dossiers_recus_depuis_plus_de_trente_jours_ont_leur_onglet(): void
    {
        $this->seedBase();
        $this->dossier('Recentnom', 3);
        $this->dossier('Vieuxnom', 60);
        $this->dossier('Payenom', 60, 'paiement');
        $admin = $this->makeStaff('Super Administrateur');

        $page = Livewire::actingAs($admin)->test(Candidatures::class)
            ->assertSee('Recentnom')->assertDontSee('Payenom')->assertDontSee('Vieuxnom')->assertSee('Anciens dossiers')
            ->set('etape', 'recue')->assertSee('Recentnom')->assertDontSee('Vieuxnom')
            ->set('etape', 'anciens')->assertSee('Vieuxnom')->assertDontSee('Recentnom')->assertDontSee('Payenom')
            ->set('etape', 'toutes')->assertSee('Vieuxnom')->assertSee('Recentnom');
        $page->set('etape', 'actives')->set('q', 'Vieuxnom')->assertSee('vieuxnom@example.test');

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Tests reçus')->assertDontSee('Tests réussis');
    }
}
