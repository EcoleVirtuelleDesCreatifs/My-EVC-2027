<?php

namespace App\Livewire\Entreprise;

use App\Livewire\Concerns\EntrepriseCourante;
use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\RecoReview;
use App\Models\Trainer;
use App\Models\User;
use App\Notifications\Avis;
use App\Support\TexteRiche;
use Illuminate\Support\Facades\DB;

/** Notes de l'étudiant : bilan de mi-parcours (modifiable), puis évaluation finale une fois le rapport rendu. */
class Evaluation extends Page
{
    use EntrepriseCourante;

    public array $notes = [];

    public string $commentaire = '';

    public function mount(): void
    {
        $p = $this->company()->current;
        $bilan = $p && $p->status === 'en_cours' ? $p->bilan('mi_parcours') : null;
        $this->notes = $bilan?->scores ?? array_fill_keys(array_keys(RecoReview::CRITERES), 0);
        $this->commentaire = TexteRiche::nettoyer($bilan?->comment);
    }

    public function enregistrer(): void
    {
        $p = $this->projet(false);
        $moment = $p->status === 'rendu' ? 'final' : 'mi_parcours';
        abort_if($moment === 'final' && $p->manager_confirmed_at, 422, 'L\'évaluation finale est déjà transmise.');
        $rules = ['commentaire' => TexteRiche::regles(3000, true, 10)];
        foreach (array_keys(RecoReview::CRITERES) as $k) {
            $rules['notes.'.$k] = 'required|integer|between:1,5';
        }
        $this->validate($rules, ['notes.*.between' => 'Choisissez une note de 1 à 5.']);
        $scores = array_map('intval', array_intersect_key($this->notes, RecoReview::CRITERES));
        $score = RecoReview::surVingt($scores);
        $commentaire = TexteRiche::nettoyer($this->commentaire, false);

        DB::transaction(function () use ($p, $moment, $scores, $score, $commentaire) {
            $p->reviews()->updateOrCreate(['moment' => $moment], ['scores' => $scores, 'score' => $score, 'comment' => $commentaire]);
            if ($moment === 'final') {
                $p->update(['manager_appreciation' => RecoReview::appreciation($score), 'manager_comment' => $commentaire, 'manager_confirmed_at' => now()]);
            }
        });
        $bilan = $p->reviews()->where('moment', $moment)->first();
        $co = $p->company;
        $this->prevenir($p, RecoReview::MOMENTS[$moment], $co->manager_name.' vous a noté(e) : '.$bilan->note().'.', 'ok');
        if ($moment === 'final') {
            $equipe = User::permission('admin.reco')->get()->merge(User::whereIn('id', Trainer::where('formation_id', $p->formation_id)->pluck('user_id'))->get())->unique('id');
            $equipe->each(fn (User $u) => $u->notify(new Avis('RECO 60 à valider', $co->name.' a noté '.$p->student->user->name.' : '.$bilan->note().'.',
                route($u->space() === 'formateur' ? 'formateur.reco.fiche' : 'admin.reco.fiche', $p), 'fa-award', 'info')));
        }
        AuditLog::record('RECO 60 : '.RecoReview::MOMENTS[$moment], $co->name.' — '.$p->student->user->name.' — '.$bilan->note());
        $this->dispatch('texte-enregistre');
        $this->toast($moment === 'final' ? 'Merci ! Votre évaluation est transmise à l\'EVC.' : 'Bilan enregistré et transmis à l\'étudiant.');
    }

    public function render()
    {
        $co = $this->company();
        $p = $co->current?->load('student.user', 'reviews', 'tasks', 'attendances');
        $passes = $co->projects()->with('student.user', 'reviews')->whereIn('status', ['evalue', 'interrompu'])->get();

        return $this->page('livewire.entreprise.evaluation', compact('co', 'p', 'passes'), 'Noter l’étudiant', 'Espace entreprise <span class="sep">›</span> '.e($co->name));
    }
}
