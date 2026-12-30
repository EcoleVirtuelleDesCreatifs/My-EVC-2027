<?php

namespace Tests\Feature;

use App\Livewire\Admin\Finances;
use App\Services\CashService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DetteSuspenduTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_dette_d_un_suspendu_est_ecartee_mais_ses_versements_restent(): void
    {
        $this->seedBase();
        [$a, $b, $c] = [$this->makeStudent(['CM']), $this->makeStudent(['DG']), $this->makeStudent(['DG'])];
        foreach ([$a, $b, $c] as $s) {
            app(PaymentService::class)->record($s, 20000, 'Espèces');
        }
        $cash = fn () => app(CashService::class)->summary(now()->startOfMonth(), now()->endOfMonth());
        $this->assertSame([60000, $a->fresh()->balance() + 2 * $b->fresh()->balance()], [$cash()['in'], $cash()['due']]);

        $b->update(['status' => 'suspendu']);            // fiche suspendue
        $c->user->update(['status' => 'suspendu']);      // compte seul suspendu
        $this->assertSame([60000, 60000, $a->fresh()->balance()], [$cash()['in'], $cash()['periodIn'], $cash()['due']]);
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(Finances::class)->set('vue', 'retards')
            ->assertSee('1 étudiant(s) débiteur(s)')->assertSee('Dettes gelées')->assertSee($b->matricule);
        $this->assertSame([$a->id], $page->viewData('retards')->pluck('s.id')->all());

        $b->update(['status' => 'actif']);               // réactivé : la dette compte de nouveau
        $this->assertSame($a->fresh()->balance() + $b->fresh()->balance(), $cash()['due']);
    }

    public function test_au_retour_les_echeances_sont_decalees_sans_penalite_immediate(): void
    {
        $this->seedBase();
        \App\Models\Setting::put('penalite_depuis', '2027-01-01');
        $this->travelTo('2027-05-10 10:00');
        $s = $this->makeStudent(['CM']);
        app(PaymentService::class)->record($s, 20000, 'Espèces');
        $solde = fn () => $s->schedules()->where('label', 'like', 'Solde%')->first()->due_on->toDateString();
        $this->assertSame('2027-06-10', $solde());
        $this->travelTo('2027-05-20 10:00');
        $s->fresh()->update(['status' => 'suspendu']);
        $this->travelTo('2027-07-19 10:00');   // 60 jours d'absence
        $this->artisan('evc:penalites');
        Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\EtudiantFiche::class, ['student' => $s->fresh()])->assertSee('Dette gelée')->call('statut', 'actif')->assertDontSee('Dette gelée');
        $this->assertSame('2027-08-09', $solde());
        $this->artisan('evc:penalites');
        $this->assertSame([0, null], [$s->fresh()->penalties(), $s->fresh()->debt_frozen_at]);
        $this->travelTo('2027-08-10 06:00');
        $this->artisan('evc:penalites');
        $this->assertSame(5350, $s->fresh()->penalties());
    }
}
