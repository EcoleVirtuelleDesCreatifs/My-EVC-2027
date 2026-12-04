<?php

namespace Tests\Feature;

use App\Livewire\Admin\EtudiantFiche;
use App\Models\AuditLog;
use App\Models\Discount;
use App\Models\Formation;
use App\Notifications\Avis;
use App\Services\DiscountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class RemiseEtudiantTest extends TestCase
{
    use RefreshDatabase;

    public function test_remise_pourcentage_reduit_le_solde_d_abord(): void
    {
        $this->seedBase();
        Notification::fake();
        $s = $this->makeStudent(['DG']);
        $f = Formation::where('code', 'DG')->first();
        $avant = $s->totalDue();

        $d = app(DiscountService::class)->apply($s, $f, 'percent', 20, 'Offre lancement', null);

        $this->assertSame((int) round($avant * 0.20), $d->amount);
        $s->load('schedules');
        $this->assertSame($avant - $d->amount, $s->totalDue());
        // Solde réduit en priorité
        $solde = $s->schedules->firstWhere('label', 'Solde DG');
        $this->assertSame((int) ($f->balance() - min($d->amount, $f->balance())), $solde->amount);
        $this->assertSame('−20 %', $d->intitule());
        $this->assertDatabaseHas('audit_logs', ['action' => 'Remise étudiant : −20 % sur DG']);
        Notification::assertSentTo($s->user, Avis::class);
    }

    public function test_remise_montant_fixe_capee_au_total(): void
    {
        $this->seedBase();
        Notification::fake();
        $s = $this->makeStudent(['DG']);
        $f = Formation::where('code', 'DG')->first();
        $avant = $s->totalDue();

        $d = app(DiscountService::class)->apply($s, $f, 'fixed', $avant + 50_000, null, null);

        $this->assertSame($avant, $d->amount); // plafonnée au total
        $s->load('schedules');
        $this->assertSame(0, $s->totalDue());
    }

    public function test_remise_sur_formation_non_inscrite_refusee(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $autre = Formation::where('code', '!=', 'DG')->first();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(DiscountService::class)->apply($s->load('schedules'), $autre, 'percent', 10, null, null);
    }

    public function test_modal_remise_sur_fiche_etudiant(): void
    {
        $this->seedBase();
        Notification::fake();
        $s = $this->makeStudent(['DG']);
        $admin = $this->makeStaff('Super Administrateur');
        $avant = $s->totalDue();

        Livewire::actingAs($admin)->test(EtudiantFiche::class, ['student' => $s])
            ->call('ouvrirRemise')->assertSet('remise', true)
            ->set('remiseType', 'fixed')->set('remiseValeur', 10_000)->set('remiseMotif', 'Geste commercial')
            ->call('enregistrerRemise')->assertHasNoErrors();

        $this->assertSame($avant - 10_000, $s->fresh()->load('schedules')->totalDue());
        $this->assertDatabaseHas('discounts', ['student_id' => $s->id, 'type' => 'fixed', 'amount' => 10_000, 'label' => 'Geste commercial']);
    }

    public function test_remise_reservee_aux_finances(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $secretaire = $this->makeStaff('Responsable administratif');

        Livewire::actingAs($secretaire)->test(EtudiantFiche::class, ['student' => $s])
            ->call('ouvrirRemise')->assertForbidden();
        $this->assertSame(0, Discount::count());
    }
}
