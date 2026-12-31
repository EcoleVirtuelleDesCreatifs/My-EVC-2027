<?php

namespace Tests\Feature;

use App\Livewire\Admin\Finances;
use App\Models\Expense;
use App\Services\CashService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DepensesCaisseTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_depenses_sont_enregistrees_et_la_caisse_recalculee(): void
    {
        Storage::fake('local');
        Notification::fake();
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');
        $this->actingAs($admin);
        $a = $this->makeStudent(['DG']);
        $b = $this->makeStudent(['DG']);
        $pay = app(PaymentService::class);
        $pay->record($a->fresh(), 95000, 'Espèces');
        $pay->record($b->fresh(), 50000, 'Wave');
        $pay->record($b->fresh(), 200000, 'Wave'); // trop-perçu : ne doit pas réduire l'impayé de l'étudiant A

        $page = Livewire::actingAs($admin)->test(Finances::class)->set('vue', 'depenses')->call('nouvelleDepense')
            ->set('d.label', 'Loyer de novembre')->set('d.amount', 60000)->set('d.category', 'Internet, logiciels et abonnements')->set('d.method', 'Espèces')
            ->set('justificatif', UploadedFile::fake()->create('facture.pdf', 50, 'application/pdf'))->call('enregistrerDepense')->assertHasNoErrors();
        $e = Expense::sole();
        $this->assertSame([60000, 'Espèces', $admin->id], [$e->amount, $e->method, $e->recorded_by]);
        Storage::disk('local')->assertExists($e->receipt_path);
        $page->call('nouvelleDepense')->set('d.label', 'Câbles')->set('d.amount', 15000)->set('d.method', 'Wave')->call('enregistrerDepense')->assertHasNoErrors();
        $page->call('nouvelleDepense')->set('d.label', '')->set('d.amount', 0)->call('enregistrerDepense')->assertHasErrors(['d.label', 'd.amount']);

        $k = app(CashService::class)->summary(now()->startOfMonth(), now()->endOfMonth());
        $this->assertSame([345000, 75000, 270000, 345000, 75000, 270000], [$k['in'], $k['out'], $k['balance'], $k['periodIn'], $k['periodOut'], $k['periodResult']]);
        $this->assertSame($a->fresh(['schedules', 'payments'])->balance(), $k['due'], 'Le trop-perçu de B ne compense pas le solde dû par A.');
        $methods = collect(app(CashService::class)->byMethod(now()->startOfMonth(), now()->endOfMonth()))->keyBy('method');
        $this->assertSame(35000, $methods['Espèces']['balance']);
        $this->assertSame(235000, $methods['Wave']['balance']);

        $page->set('vue', 'depenses')->assertSee('Loyer de novembre')->assertSee('75 000')->set('vue', 'caisse')->assertSee('Soldes par caisse')->assertSee('270 000')
            ->assertSee('Internet, logiciels et abonnements')->assertSee('Évolution sur 6 mois');
        $page->call('modifierDepense', $e->id)->set('d.amount', 70000)->call('enregistrerDepense')->assertHasNoErrors();
        $this->assertSame(70000, $e->fresh()->amount);
        $this->get(route('fichier.depense', $e))->assertOk()->assertDownload('facture.pdf');
        $page->call('supprimerDepense', $e->id);
        $this->assertSame(15000, (int) Expense::sum('amount'));
        Storage::disk('local')->assertMissing($e->receipt_path);

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Solde de caisse');
        $this->actingAs($this->makeStaff('formateur', 'DG'))->get(route('fichier.depense', Expense::first()))->assertForbidden();
    }
    public function test_la_vue_retards_liste_tous_les_debiteurs_pas_seulement_les_echus(): void
    {
        Notification::fake();
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');

        $past = $this->makeStudent(['DG']);                    // acompte déjà échu
        $suspendu = $this->makeStudent(['CM'], ['status' => 'suspendu']);
        $ajour = $this->makeStudent(['CM']);                   // à jour, mais doit encore le solde
        app(PaymentService::class)->record($ajour->fresh(), (int) $ajour->schedules->where('due_on', '<=', now())->sum('amount'), 'Wave');
        $solde = $this->makeStudent(['GIA']);
        app(PaymentService::class)->record($solde->fresh(), (int) $solde->schedules->sum('amount'), 'Wave');

        Livewire::actingAs($admin)->test(Finances::class)->set('vue', 'retards')
            ->assertSee($past->user->name)          // en retard
            ->assertSee($suspendu->user->name)      // suspendu mais débiteur : affiché
            ->assertSee($ajour->user->name)         // à jour mais débiteur : affiché aussi
            ->assertDontSee($solde->user->name)     // soldé : absent
            ->assertSee('En retard')->assertSee('À échoir');
    }

    public function test_un_versement_impute_d_abord_son_echeance_visee(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG', 'CM']);
        [$dg1, $dg2] = $s->schedules->where('formation_id', $s->formations->firstWhere('code', 'DG')->id)->sortBy('due_on')->values();
        [$cm1, $cm2] = $s->schedules->where('formation_id', $s->formations->firstWhere('code', 'CM')->id)->sortBy('due_on')->values();

        // L'étudiant règle l'acompte CM : il doit rester dû sur l'acompte DG, pas sur l'acompte CM.
        app(PaymentService::class)->record($s->fresh(), (int) $cm1->amount, 'Wave', null, null, null, $cm1->id);

        $s = $s->fresh(['schedules', 'payments']);
        $this->assertSame(0, $s->scheduleRows()->firstWhere('id', $cm1->id)->remaining(), 'L\'acompte CM visé est soldé.');
        $this->assertSame((int) $dg1->amount, $s->scheduleRows()->firstWhere('id', $dg1->id)->remaining(), 'L\'acompte DG reste entièrement dû.');

        // L'excédent du second versement déborde sur les plus anciennes échéances impayées.
        app(PaymentService::class)->record($s->fresh(), (int) $cm2->amount + 20000, 'Wave', null, null, null, $cm2->id);
        $s = $s->fresh(['schedules', 'payments']);
        $this->assertSame(0, $s->scheduleRows()->firstWhere('id', $cm2->id)->remaining());
        $this->assertSame((int) $dg1->amount - 20000, $s->scheduleRows()->firstWhere('id', $dg1->id)->remaining());
    }

    public function test_relance_du_solde_possible_avant_l_echeance(): void
    {
        Notification::fake();
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');
        $s = $this->makeStudent(['DG']);
        $avenir = $s->schedules()->where('due_on', '>', now())->firstOrFail();

        Livewire::actingAs($admin)->test(Finances::class)->call('relancerSolde', $s->id)->assertHasNoErrors();
        $this->assertNotNull($avenir->fresh()->reminded_at);
    }

}
