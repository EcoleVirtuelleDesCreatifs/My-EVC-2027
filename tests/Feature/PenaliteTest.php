<?php

namespace Tests\Feature;

use App\Livewire\Admin\EtudiantFiche;
use App\Livewire\Etudiant\Paiements;
use App\Models\PaymentSchedule;
use App\Models\Setting;
use App\Models\Student;
use App\Services\OnlinePaymentService;
use App\Services\PaymentService;
use App\Services\XpayeClient;
use Livewire\Livewire;
use Tests\TestCase;

class PenaliteTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function verse(Student $s, int $montant, ?PaymentSchedule $e = null): void
    {
        app(PaymentService::class)->record($s->fresh(), $montant, 'Espèces', null, null, null, $e?->id);
    }

    private function solde(Student $s): PaymentSchedule
    {
        return $s->schedules()->where('label', 'like', 'Solde%')->first();
    }

    public function test_le_premier_versement_fixe_la_date_du_solde(): void
    {
        $this->travelTo('2027-05-10 10:00');
        foreach (['CM' => '2027-06-10', 'DG' => '2027-07-10'] as $code => $date) {
            $s = $this->makeStudent([$code]);
            $this->verse($s, 20000);
            $this->assertSame($date, $this->solde($s)->due_on->toDateString());
            $this->travel(5)->days();
            $this->verse($s, 20000);   // les suivants ne décalent rien
            $this->assertSame($date, $this->solde($s)->due_on->toDateString());
            $this->travelTo('2027-05-10 10:00');
        }
        // Versement avant la rentrée : le délai court depuis la rentrée
        $s = $this->makeStudent(['CM']);
        $s->enrollments()->first()->promotion->update(['starts_on' => '2027-06-01']);
        $this->verse($s, 20000);
        $this->assertSame('2027-07-01', $this->solde($s)->due_on->toDateString());
    }

    public function test_penalite_unique_en_ligne_separee_puis_payee(): void
    {
        Setting::put('penalite_depuis', '2027-01-01');
        $this->travelTo('2027-05-10 10:00');
        $s = $this->makeStudent(['CM']);
        $e = $this->solde($s);
        $this->verse($s, (int) $s->schedules()->where('label', 'like', 'Acompte%')->value('amount'));
        $prix = $s->fresh()->totalDue();
        $this->travelTo('2027-06-10 23:00');
        $this->artisan('evc:penalites')->assertSuccessful();
        $this->assertSame(0, $s->fresh()->penalties());   // dernier jour : pas encore en retard
        $this->travelTo('2027-06-11 06:00');
        $this->artisan('evc:penalites --dry-run')->expectsOutputToContain($s->matricule);
        $this->assertSame(0, $s->fresh()->penalties());
        $this->artisan('evc:penalites');
        $this->artisan('evc:penalites');
        $s = $s->fresh();
        $this->assertSame([5350, $prix + 5350, $e->amount + 5350], [$s->penalties(), $s->totalDue(), $s->balance()]);
        $this->assertSame((int) $e->amount, (int) $e->fresh()->amount);

        XpayeClient::ranger('xpaye_cle', 'xp_live_sk_'.str_repeat('a', 40));
        $total = OnlinePaymentService::total($e->amount + 5350);
        Livewire::actingAs($s->user)->test(Paiements::class)->assertSee('Pénalité de retard')->assertSee('Payer en ligne · '.fcfa($total))->assertSee(fcfa($prix));
        $this->verse($s, $e->amount + 5350, $e);
        $this->assertSame(0, $s->fresh()->balance());
        $this->actingAs($s->user)->get(route('pdf.recu', $s->payments()->latest('id')->first()))->assertOk();
    }

    public function test_exclusions_et_annulation(): void
    {
        $this->travelTo('2027-06-11 06:00');
        [$ancien, $suspendu, $solde, $sans, $du] = array_map(fn () => $this->makeStudent(['CM']), range(1, 5));
        foreach ([$ancien, $suspendu, $du] as $s) {
            $this->verse($s, 1000);
        }
        $this->verse($solde, $solde->totalDue());
        PaymentSchedule::where('label', 'like', 'Solde%')->update(['due_on' => '2027-06-10']);
        Setting::put('penalite_depuis', null);
        $this->artisan('evc:penalites');   // date de départ vide : rien
        $this->assertSame(0, PaymentSchedule::whereNotNull('penalty_for_id')->count());
        Setting::put('penalite_depuis', '2027-06-01');
        $this->solde($ancien)->update(['due_on' => '2027-05-20']);
        $suspendu->update(['status' => 'suspendu']);
        $this->artisan('evc:penalites');
        $this->assertSame([$du->id], PaymentSchedule::whereNotNull('penalty_for_id')->pluck('student_id')->all());

        $admin = $this->makeStaff('Super Administrateur');
        $p = PaymentSchedule::whereNotNull('penalty_for_id')->first();
        Livewire::actingAs($admin)->test(EtudiantFiche::class, ['student' => $du])->set('onglet', 'paiements')->assertSee('Pénalité de retard CM')->call('annulerPenalite', $p->id);
        $this->artisan('evc:penalites');
        $this->assertSame(0, $du->fresh()->penalties());   // ne revient pas
        Livewire::actingAs($admin)->test(EtudiantFiche::class, ['student' => $ancien])->call('appliquerPenalite', $this->solde($ancien)->id);
        $this->assertSame(5350, $ancien->fresh()->penalties());
    }

    public function test_le_rappel_n_annonce_la_penalite_que_si_elle_s_appliquera(): void
    {
        $this->travelTo('2027-06-08 08:30');
        $s = $this->makeStudent(['CM']);
        $this->verse($s, (int) $s->schedules()->where('label', 'like', 'Acompte%')->value('amount'));
        $this->solde($s)->update(['due_on' => '2027-06-10']);
        Setting::put('penalite_depuis', '2027-06-15');
        $this->artisan('evc:relances --dry-run')->expectsOutputToContain('pour solder votre scolarité')->doesntExpectOutputToContain('pénalité de');
        Setting::put('penalite_depuis', '2027-06-10');
        $this->artisan('evc:relances --dry-run')->expectsOutputToContain('une pénalité de');
    }

    public function test_la_date_du_deuxieme_versement_s_affiche_apres_le_premier(): void
    {
        Setting::put('penalite_depuis', '2027-01-15');
        $this->travelTo('2027-05-28 10:00');
        $s = $this->makeStudent(['CM']);
        Livewire::actingAs($s->user)->test(Paiements::class)->assertDontSee('Prochain versement :');
        $this->verse($s, (int) $s->schedules()->where('label', 'like', 'Acompte%')->value('amount'));
        Livewire::actingAs($s->user)->test(Paiements::class)->assertSee('Prochain versement : ')->assertSee('au plus tard le 28 juin 2027')->assertSee('une pénalité de '.fcfa(5350));
        $this->assertStringContainsString('28 juin 2027', json_encode($s->user->notifications()->first()->data, JSON_UNESCAPED_UNICODE));
        $this->actingAs($s->user)->get(route('pdf.recu', $s->payments()->first()))->assertOk();
        $this->travelTo('2027-06-30 10:00');
        Livewire::actingAs($s->user)->test(Paiements::class)->assertSee('devait être réglé au plus tard le 28 juin 2027');
    }

    public function test_la_fiche_relance_pour_le_solde_penalite_comprise(): void
    {
        $this->travelTo('2027-06-20 10:00');
        Setting::put('penalite_depuis', '2027-01-01');
        $s = $this->makeStudent(['CM']);
        $s->user->update(['phone' => '0701020304']);
        $this->verse($s, (int) $s->schedules()->where('label', 'like', 'Acompte%')->value('amount'));
        $x = $this->solde($s);
        $x->update(['due_on' => '2027-06-15']);
        \Illuminate\Support\Facades\Notification::fake();
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(EtudiantFiche::class, ['student' => $s->fresh()])->set('onglet', 'paiements')
            ->assertSee('Relance du solde')->assertSee('Relancer par WhatsApp')->assertSee('Ajouter la pénalité')->assertSee('Pas encore envoyée')
            ->call('appliquerPenalite', $x->id)->assertDontSee('Ajouter la pénalité')->assertSee('+ '.fcfa(5350));
        $total = $x->amount + 5350;
        $page->call('relancerSolde', $s->id)->assertSee('Relancé par e-mail 1 fois')->call('noterRelanceWhatsapp', $s->id)->assertSee('Relancé par WhatsApp 1 fois');
        \Illuminate\Support\Facades\Notification::assertSentTo($s->user, \App\Notifications\Avis::class, fn ($n) => $n->title === 'Notification de retard de paiement'
            && $n->mailData['miseEnAvant'] === fcfa($total) && $n->mailData['details']['Solde impayé'] === fcfa($x->amount) && $n->mailData['details']['Pénalité de retard appliquée'] === fcfa(5350)
            && ! isset($n->mailData['details']['Dont échéance dépassée']) && $n->mailData['details']['Date d’échéance'] === '15 juin 2027');
        $this->assertStringContainsString('• Solde impayé : *'.fcfa($x->amount)."*\n• Pénalité de retard appliquée : *".fcfa(5350)."*\n• Total à régler : *".fcfa($total).'*', urldecode($s->fresh()->relanceSoldeWhatsapp()));
    }
}
