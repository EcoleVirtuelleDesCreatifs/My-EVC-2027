<?php

namespace Tests\Feature;

use App\Livewire\Admin\Candidatures;
use App\Models\Candidature;
use App\Support\Inscrits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InscritsTest extends TestCase
{
    use RefreshDatabase;

    private function dossier(array $x): Candidature
    {
        $c = Candidature::create($x + ['reference' => Candidature::nextReference(), 'first_name' => 'Zoé', 'last_name' => 'Inconnue', 'email' => 'p'.uniqid().'@example.test', 'phone' => '0100000000', 'formations' => ['CM'], 'answers' => [], 'stage' => 'eligible']);
        $c->forceFill(['created_at' => now()->subDays(5)])->save();

        return $c;
    }

    public function test_les_personnes_deja_inscrites_sortent_des_preinscriptions(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['CM']);
        $s->user->update(['name' => 'KONÉ Awa Marie', 'phone' => '+225 07 01 02 03 04']);
        $mail = $this->dossier(['email' => mb_strtoupper($s->user->email)]);
        $tel = $this->dossier(['phone' => '0701020304']);
        $nom = $this->dossier(['first_name' => 'Marie Awa', 'last_name' => 'Kone']);
        $paye = $this->dossier(['stage' => 'paiement']);
        $aActiver = $this->dossier(['stage' => 'paiement', 'first_payment' => ['amount' => 95000], 'last_name' => 'Aactiver']);
        $presque = $this->dossier(['first_name' => 'Awa', 'last_name' => 'Koné']);
        $autre = $this->dossier(['email' => $s->user->email, 'formations' => ['DG'], 'last_name' => 'Nouvelledemande']);
        $autre->forceFill(['created_at' => now()->addMinute()])->save();

        $r = Inscrits::raisons();
        $this->assertEqualsCanonicalizing([$mail->id, $tel->id, $nom->id, $paye->id], array_keys($r));
        $this->assertStringContainsString('Même téléphone', $r[$tel->id]);
        $this->assertStringContainsString('Même nom que l’étudiant KONÉ Awa Marie', $r[$nom->id]);

        Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(Candidatures::class)
            ->assertSee($presque->reference)->assertSee($autre->reference)->assertDontSee($mail->reference)->assertDontSee($nom->reference)->assertDontSee($paye->reference)->assertDontSee($aActiver->reference)
            ->set('etape', 'paiement')->assertSee($aActiver->reference)->assertDontSee($paye->reference)
            ->set('etape', 'inscrits')->assertSee($mail->reference)->assertSee($paye->reference)->assertSee('Même e-mail que l’étudiant')->assertDontSee($presque->reference);
        $this->assertSame(3, Candidature::sansCompte()->count());
    }
}
