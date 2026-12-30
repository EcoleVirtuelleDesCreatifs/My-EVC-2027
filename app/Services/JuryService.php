<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\JuryMembre;
use App\Models\StudioEvaluation;
use App\Models\StudioGroupe;
use App\Notifications\Avis;
use App\Notifications\JuryStudio;
use App\Support\Excellence;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/** Jury externe du Studio Creative : envoi des liens, réception, notes et moyenne proposée à la délibération. */
class JuryService
{
    public function __construct(private ExcellenceService $excellence) {}

    /** Confie le projet à ces jurés et leur écrit aussitôt. @return array{0: int, 1: int} envoyés, échoués */
    public function envoyer(StudioGroupe $g, Collection $jures): array
    {
        abort_unless($g->status === 'jury', 422);
        $n = [0, 0];
        foreach ($jures as $j) {
            $e = StudioEvaluation::firstOrCreate(['studio_groupe_id' => $g->id, 'jury_membre_id' => $j->id]);
            if (! $e->envoye_at) {
                $n[$this->ecrire($e) ? 0 : 1]++;
            }
        }
        AuditLog::record('Studio Creative : envoi au jury', $g->nom.' — '.$jures->pluck('nom')->implode(', '));

        return $n;
    }

    public function ecrire(StudioEvaluation $e, bool $rappel = false): bool
    {
        $e->loadMissing('membre', 'groupe.formation');
        try {
            Notification::route('mail', $e->membre->email)->notify(new JuryStudio($e, $rappel));
        } catch (\Throwable $x) {
            report($x);
            $rappel || $e->update(['envoi_echoue' => true]);

            return false;
        }
        $e->update(['envoye_at' => $e->envoye_at ?? now(), 'envoi_echoue' => false] + ($rappel ? ['rappel_at' => now()] : []));

        return true;
    }

    public function confirmerReception(StudioEvaluation $e): void
    {
        if (! $e->ouverte() || $e->recu_at) {
            return;
        }
        $premier = ! $e->groupe->evaluations()->whereNotNull('recu_at')->exists();
        $e->update(['recu_at' => now()]);
        if ($premier) {
            $this->prevenirGroupe($e->groupe, 'Studio Creative : le jury a reçu votre projet', 'Le projet de « '.$e->groupe->nom.' » est entre les mains du jury. Son évaluation commence.');
        }
    }

    public function rendre(StudioEvaluation $e, array $notes, array $perso, array $controles, ?string $avis): void
    {
        abort_unless($e->ouverte(), 422);
        $e->update(['notes' => array_map('intval', $notes), 'perso' => array_map('intval', $perso), 'controles' => array_map('boolval', $controles), 'avis' => $avis, 'rendu_at' => now()]);
        $this->bilanJury($e, $e->membre->nom.' a rendu son évaluation');
    }

    public function decliner(StudioEvaluation $e, ?string $motif): void
    {
        abort_unless($e->ouverte(), 422);
        $e->update(['decline_at' => now(), 'decline_motif' => $motif]);
        $this->bilanJury($e, $e->membre->nom.' s’est désisté'.($motif ? ' : '.$motif : ''));
    }

    private function bilanJury(StudioEvaluation $e, string $texte): void
    {
        $g = $e->groupe->load('evaluations');
        $actives = $g->evaluations->whereNull('decline_at');
        $complet = $actives->isNotEmpty() && $actives->every(fn ($x) => $x->rendu_at !== null);
        $this->excellence->prevenirEquipe($g->formation_id, $complet ? 'Studio Creative : délibération possible' : 'Studio Creative : réponse du jury',
            $g->nom.' : '.$texte.'. '.($complet ? 'Toutes les notes sont là : vérifiez la moyenne et publiez le résultat.' : ($actives->isEmpty() ? 'Plus aucun juré : confiez le projet à un autre membre.' : $actives->whereNotNull('rendu_at')->count().' note(s) sur '.$actives->count().'.')), 'fa-scale-balanced', $complet ? 'ok' : 'info', $complet || $actives->isEmpty());
        if ($complet) {
            $this->prevenirGroupe($g, 'Studio Creative : délibération en cours', 'Le jury a rendu ses notes pour « '.$g->nom.' ». Le résultat sera publié après la délibération.');
        }
    }

    private function prevenirGroupe(StudioGroupe $g, string $titre, string $texte): void
    {
        $g->load('membres.student.user')->membres->each(fn ($m) => $m->student->user->notify(new Avis($titre, $texte, route('etudiant.excellence'), 'fa-scale-balanced', 'info')));
    }

    /** Moyenne des notes rendues, proposée à la délibération ; null tant qu'aucune note n'est arrivée. */
    public function moyenne(StudioGroupe $g): ?array
    {
        $r = $g->evaluations->whereNotNull('rendu_at');
        if ($r->isEmpty()) {
            return null;
        }

        return ['notes' => collect(Excellence::STUDIO)->map(fn ($c, $k) => (int) round($r->avg(fn ($e) => $e->notes[$k])))->all(),
            'perso' => $g->membres->mapWithKeys(fn ($m) => [$m->id => (($v = $r->map(fn ($e) => $e->perso[$m->id] ?? null)->filter(fn ($x) => $x !== null))->isNotEmpty() ? (int) round($v->avg()) : null)])->all(),
            'controles' => collect(Excellence::CONTROLES)->map(fn ($c, $k) => $r->every(fn ($e) => $e->controles[$k] ?? false))->all(),
            'avis' => $r->pluck('avis')->filter()->implode("\n\n")];
    }

    /** Un rappel par juré, dans les dernières 24 heures ou une fois le délai passé. */
    public function rappels(): int
    {
        return StudioEvaluation::with('membre', 'groupe.formation')->whereNotNull('envoye_at')->whereNull('rendu_at')->whereNull('decline_at')->whereNull('rappel_at')
            ->whereHas('groupe', fn ($q) => $q->where('status', 'jury')->where('jury_due_at', '<=', now()->addDay()))->get()->filter(fn ($e) => $this->ecrire($e, true))->count();
    }
}
