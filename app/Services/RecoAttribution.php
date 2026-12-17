<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Formation;
use App\Models\RecoCompany;
use App\Models\RecoProject;
use App\Models\Student;
use App\Notifications\Avis;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Attribution d'une entreprise à un étudiant : une entreprise = un étudiant à la fois. */
class RecoAttribution
{
    /** Étudiants en formation, compte activé, en attente d'une entreprise : [['student', 'formation', 'project' (existant sans entreprise) ]]. */
    public function enAttente(): Collection
    {
        $fids = Formation::where('has_reco', true)->pluck('id');
        $projects = RecoProject::where('status', '!=', 'interrompu')->get()->groupBy(fn ($p) => $p->student_id.'-'.$p->formation_id);

        return Student::with('user', 'formations')->where('status', 'actif')->whereHas('user', fn ($q) => $q->whereNotNull('email_verified_at'))
            ->whereHas('enrollments', fn ($q) => $q->whereIn('formation_id', $fids)->where('enrollments.status', 'en_cours'))->get()
            ->reject(fn ($s) => $s->isReadOnly())   // formation terminée : l'étudiant ne peut plus agir
            ->flatMap(fn ($s) => $s->formations->whereIn('id', $fids)->where('pivot.status', 'en_cours')->map(fn ($f) => ['student' => $s, 'formation' => $f, 'project' => $projects->get($s->id.'-'.$f->id)?->sortByDesc('id')->first()]))
            ->filter(fn ($x) => ! $x['project'] || (! $x['project']->reco_company_id && $x['project']->status === 'en_cours'))
            ->sortBy(fn ($x) => $x['student']->user->name)->values();
    }

    public function attribuer(RecoCompany $company, Student $student, Formation $formation, string $start): RecoProject
    {
        $project = DB::transaction(function () use ($company, $student, $formation, $start) {
            $company = RecoCompany::lockForUpdate()->findOrFail($company->id);
            Student::lockForUpdate()->findOrFail($student->id);
            $refuse = fn (string $m) => throw ValidationException::withMessages(['attribution.cible' => $m]);

            if (! $company->active) {
                $refuse('Cette entreprise est désactivée.');
            }
            if ($company->current()->exists()) {
                $refuse('Cette entreprise a déjà un étudiant. Mettez d\'abord fin à l\'attribution en cours.');
            }
            if ($student->status !== 'actif' || ! $formation->has_reco || ! $student->enrollments()->where('formation_id', $formation->id)->where('status', 'en_cours')->exists()) {
                $refuse('Cet étudiant n\'est pas concerné par le RECO 60.');
            }
            if ($student->isReadOnly()) {
                $refuse('L\'accès de cet étudiant est terminé : prolongez-le avant l\'attribution.');
            }
            $fiche = ['reco_company_id' => $company->id, 'assigned_by' => auth()->id(), 'assigned_at' => now()];
            $existing = RecoProject::pour($student->id, $formation->id);
            if ($existing) {
                if ($existing->reco_company_id || $existing->status !== 'en_cours') {
                    $refuse('Cet étudiant a déjà un RECO 60.');
                }
                $existing->update($fiche);   // RECO lancé avant les attributions : le jour en cours et le journal sont conservés

                return $existing;
            }

            return RecoProject::create($fiche + [
                'student_id' => $student->id, 'formation_id' => $formation->id, 'name' => $company->name, 'sector' => $company->sector,
                'description' => $company->need ?: 'RECO 60 chez '.$company->name.'.', 'objectives' => $company->objectives,
                'channels' => mb_substr($company->pages->pluck('platform')->unique()->implode(', '), 0, 255) ?: null,
                'steps' => collect(RecoProject::TEMPLATES[$formation->code] ?? RecoProject::TEMPLATES['default'])->map(fn ($s) => $s + ['done' => false])->all(),
                'kpis' => [], 'started_on' => $start,
            ]);
        });

        $company->refresh()->user?->notify(new Avis('Votre étudiant RECO 60', $student->user->name.' travaille avec vous pour 60 jours, à partir du '.$project->started_on->translatedFormat('j F Y').'. Donnez-lui sa première tâche.',
            route('entreprise.accueil'), 'fa-user-graduate', 'ok', true));
        $student->user->notify(new Avis('Votre entreprise RECO 60', 'Vous êtes attribué(e) à « '.$company->name.' ». Début le '.$project->started_on->translatedFormat('j F Y').', pour 60 jours. Votre responsable : '.$company->manager_name.'.',
            route('etudiant.reco'), 'fa-building', 'ok', true));
        AuditLog::record('RECO 60 : entreprise attribuée', $company->name.' — '.$student->user->name);

        return $project;
    }

    public function mettreFin(RecoProject $project, string $reason): void
    {
        abort_unless(in_array($project->status, RecoProject::OPEN, true), 422);
        $project->update(['status' => 'interrompu', 'ended_reason' => $reason, 'ended_at' => now()]);
        $project->student->user->notify(new Avis('RECO 60 interrompu', 'Votre attribution à « '.($project->company?->name ?? $project->name).' » a pris fin. L\'administration vous attribuera une autre entreprise.',
            route('etudiant.reco'), 'fa-building-circle-xmark', 'warn', true));
        AuditLog::record('RECO 60 : attribution terminée', $project->name.' — '.$project->student->user->name.' — '.$reason);
    }
}
