<?php

namespace Tests\Feature;

use App\Livewire\Admin\EtudiantFiche;
use App\Models\AuditLog;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CorrectionVersementTest extends TestCase
{
    use RefreshDatabase;

    public function test_modifier_puis_supprimer_un_versement(): void
    {
        $this->seedBase();
        $this->travelTo('2027-05-10 10:00');
        $s = $this->makeStudent(['CM']);
        $total = $s->totalDue();
        $p = app(PaymentService::class)->record($s, 50000, 'Espèces');
        $solde = fn () => $s->schedules()->where('label', 'like', 'Solde%')->first();
        $this->assertSame('2027-06-10', $solde()->due_on->toDateString());

        $fiche = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(EtudiantFiche::class, ['student' => $s->fresh()])->set('onglet', 'paiements');
        $fiche->call('modifierVersement', $p->id)->assertSet('montant', 50000)->assertSee('Modifier le versement')
            ->set('montant', 5000)->set('methode', 'Wave')->set('date', '2027-05-04')->call('corrigerVersement')->assertHasNoErrors()->assertDontSee('Modifier le versement');
        $p->refresh();
        $this->assertSame([5000, 'Wave', '2027-05-04', $total - 5000, '2027-06-04'],
            [$p->amount, $p->method, $p->paid_on->toDateString(), $s->fresh()->balance(), $solde()->due_on->toDateString()]);

        // Une date de solde accordée à la main n'est pas retouchée
        $solde()->update(['due_on' => '2027-09-30']);
        $fiche->call('modifierVersement', $p->id)->set('date', '2027-05-06')->call('corrigerVersement');
        $this->assertSame('2027-09-30', $solde()->due_on->toDateString());

        $numero = $p->receipt_number;
        $fiche->call('supprimerVersement', $p->id)->assertHasNoErrors()->assertSee('Aucun versement');
        $this->assertSame([0, $total], [Payment::count(), $s->fresh()->balance()]);
        $this->assertTrue(AuditLog::where('action', 'Versement supprimé')->exists());
        $this->assertNotSame($numero, app(PaymentService::class)->record($s->fresh(), 1000, 'Espèces')->receipt_number);
    }

    public function test_versement_en_ligne_protege_et_droits(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['CM']);
        $p = app(PaymentService::class)->record($s, 5000, 'XPaye');
        OnlinePayment::create(['reference' => 'EVC-1', 'student_id' => $s->id, 'kind' => 'formation', 'amount' => 5265, 'price' => 5000, 'status' => 'reussi', 'livemode' => true, 'payment_id' => $p->id]);
        $autre = app(PaymentService::class)->record($this->makeStudent(['DG']), 5000, 'Espèces');
        $fiche = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(EtudiantFiche::class, ['student' => $s->fresh()])->set('onglet', 'paiements');
        $fiche->assertDontSee('Supprimer ce versement')->call('supprimerVersement', $p->id)->assertHasErrors('versementLigne');
        $this->assertSame(2, Payment::count());
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $fiche->call('supprimerVersement', $autre->id);
    }
}
