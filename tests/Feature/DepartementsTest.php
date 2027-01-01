<?php

namespace Tests\Feature;

use App\Livewire\Shared\Messagerie;
use App\Models\Conversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DepartementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_un_etudiant_ecrit_directement_a_un_departement(): void
    {
        $s = $this->makeStudent(['DG']);
        $finance = $this->makeStaff('Responsable financier');
        $finance2 = $this->makeStaff('Responsable financier');
        $peda = $this->makeStaff('Responsable pédagogique');
        $page = Livewire::actingAs($s->user)->test(Messagerie::class)->assertSet('volet', 'departements')
            ->assertSee('Finances')->assertSee('Pédagogie')
            ->call('choisirDepartement', 'finances')->assertSee('Versements, reçus, échéances')
            ->set('texte', 'Mon reçu ?')->call('envoyer')->assertHasNoErrors()->assertSee('data-read="false"', false);
        $c = Conversation::sole();
        $this->assertSame('finances', $c->departement);
        $this->assertEqualsCanonicalizing([$s->user_id, $finance->id, $finance2->id], $c->participants->pluck('id')->all());
        $this->assertSame(0, Conversation::unreadCount($peda));
        $this->assertSame(1, $finance->unreadNotifications()->count());

        Livewire::actingAs($finance)->test(Messagerie::class)->assertSee($s->user->name)->call('ouvrir', $c->id)->set('texte', 'Le voici.')->call('envoyer');
        $this->actingAs($s->user);
        $page->call('$refresh')->assertSee('data-read="true"', false)->assertSee('Le voici.');

        // Revenir sur le département rouvre la même conversation ; un responsable nommé entre-temps la rejoint et est prévenu
        $nouveau = $this->makeStaff('Responsable financier');
        $page->call('fermer')->call('choisirDepartement', 'finances')->assertSet('conversation', $c->id)->set('texte', 'Merci')->call('envoyer');
        $this->assertSame(1, Conversation::count());
        $this->assertSame(1, $nouveau->unreadNotifications()->count());
    }

    public function test_departements_sans_responsable_releves_et_formateurs_de_ses_formations_seulement(): void
    {
        $s = $this->makeStudent(['DG']);
        $dg = $this->makeStaff('formateur', 'DG');
        $cm = $this->makeStaff('formateur', 'CM');
        $admin = $this->makeStaff('Super Administrateur');
        $d = \App\Support\Departements::pour($s->user);
        $this->assertSame([$admin->id], $d['technique']->membres->pluck('id')->all());
        $this->assertCount(8, $d);
        $this->assertSame([$dg->id], $d->first()->membres->pluck('id')->all());
        $cle = 'formation-'.$cm->taughtFormationIds()[0];
        Livewire::actingAs($s->user)->test(Messagerie::class)->call('choisirDepartement', $cle)->assertNotFound();
        Livewire::actingAs($dg)->test(Messagerie::class)->assertDontSee('Départements')->call('choisirDepartement', 'finances')->assertForbidden();
    }

    public function test_un_message_a_lire_ouvre_les_conversations(): void
    {
        $s = $this->makeStudent(['DG']);
        $dg = $this->makeStaff('formateur', 'DG');
        app(\App\Services\MessagingService::class)->start($dg, [$s->user_id], 'Cours', 'À jeudi');
        Livewire::actingAs($s->user)->test(Messagerie::class)->assertSet('volet', 'conversations')->assertSee('À jeudi');
    }
}
