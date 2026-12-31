<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\CorrigeProjets;
use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Student;
use App\Services\AvailabilityService;
use App\Services\PaymentService;
use App\Services\PenaltyService;
use App\Services\ProjectService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;

class EtudiantFiche extends Page
{
    use CorrigeProjets, \App\Livewire\Concerns\RappelleProjets, \App\Livewire\Concerns\RelanceSolde;

    public Student $student;

    #[Url(except: 'projets')]
    public string $onglet = 'projets';

    /* Formations : ajout, remplacement, retrait avec recalcul de l'échéancier */
    public bool $inscription = false;

    public string $action = 'ajouter';

    public ?int $ancienne = null;

    public ?int $nouvelle = null;

    public ?int $sessionId = null;

    public string $modeInscription = 'En ligne';

    public function gererFormations(string $action = 'ajouter', ?int $formationId = null): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $this->resetErrorBag();
        $this->action = in_array($action, ['ajouter', 'remplacer', 'retirer'], true) ? $action : 'ajouter';
        $this->ancienne = $formationId ?? $this->student->formations->first()?->id;
        $this->nouvelle = null;
        $this->sessionId = $this->student->promotion_id;
        $this->modeInscription = $this->student->formations->first()?->pivot->mode ?? 'En ligne';
        $this->inscription = true;
    }

    public function confirmerInscription(\App\Services\EnrollmentService $svc): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $this->validate([
            'nouvelle' => $this->action === 'retirer' ? 'nullable' : 'required|exists:formations,id',
            'ancienne' => $this->action === 'ajouter' ? 'nullable' : 'required|exists:formations,id',
            'sessionId' => 'nullable|exists:promotions,id', 'modeInscription' => 'required|in:En ligne,Présentiel',
        ], ['nouvelle.required' => 'Choisissez la nouvelle formation.', 'ancienne.required' => 'Choisissez la formation concernée.']);
        try {
            $r = $svc->change($this->student, $this->action === 'retirer' ? null : \App\Models\Formation::findOrFail($this->nouvelle),
                $this->action === 'ajouter' ? null : \App\Models\Formation::findOrFail($this->ancienne),
                $this->sessionId ? \App\Models\Promotion::find($this->sessionId) : null, $this->modeInscription);
        } catch (\Illuminate\Validation\ValidationException $e) {
            foreach ($e->errors() as $k => $m) {
                $this->addError($k, $m[0]);
            }

            return;
        }
        $this->inscription = false;
        $this->student->refresh();
        $this->toast('Inscription mise à jour. Nouveau total : '.fcfa($r['newTotal']).' · reste à payer : '.fcfa($r['newBalance']).'. L’étudiant est prévenu.');
    }

    /* Rapport de fin de formation : retour de l'équipe */
    public array $retour = [];

    public function mount(): void
    {
        $this->accesJusquau = $this->student->access_until?->toDateString();
        $this->sessionEdit = $this->student->promotion_id;
    }

    /** Session/promotion de l'étudiant : déplace l'étudiant et toutes ses inscriptions vers une autre session. */
    public ?int $sessionEdit = null;

    public function enregistrerSession(): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $this->validate(['sessionEdit' => 'required|exists:promotions,id'], [], ['sessionEdit' => 'session']);
        $p = \App\Models\Promotion::findOrFail($this->sessionEdit);
        DB::transaction(function () use ($p) {
            $this->student->update(['promotion_id' => $p->id]);
            $this->student->enrollments()->update(['promotion_id' => $p->id]);
            AuditLog::record('Session étudiant modifiée', $this->student->matricule.' — '.$p->name);
        });
        $this->student = $this->student->fresh();
        $this->toast('Session mise à jour : '.$p->name.'. Les séances et la fin d’accès suivent la nouvelle session.');
    }

    /** Clôture une formation de l'étudiant (fin anticipée) — séances, projets et notifications de cette formation s'arrêtent. */
    public function terminerFormation(int $formationId): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $e = $this->student->enrollments()->where('formation_id', $formationId)->where('status', 'en_cours')->firstOrFail();
        $e->update(['status' => 'terminee', 'ended_on' => now()->toDateString()]);
        AuditLog::record('Formation terminée', $this->student->matricule.' — '.$e->formation->code.' (fin anticipée)');
        $this->student->refresh();
        $this->toast('Formation « '.$e->formation->code.' » clôturée pour cet étudiant.');
    }

    /** Rouvre une formation clôturée : l'étudiant la reprend là où elle en était. */
    public function rouvrirFormation(int $formationId): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $e = $this->student->enrollments()->where('formation_id', $formationId)->where('status', '!=', 'en_cours')->firstOrFail();
        $e->update(['status' => 'en_cours', 'ended_on' => null]);
        AuditLog::record('Formation rouverte', $this->student->matricule.' — '.$e->formation->code);
        $this->student->refresh();
        $this->toast('Formation « '.$e->formation->code.' » rouverte.');
    }

    public function relireRapport(int $reportId, bool $valide, \App\Services\FinalReportService $svc): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $report = $this->student->finalReports()->findOrFail($reportId);
        $this->validate(["retour.$reportId" => 'nullable|string|max:2000']);
        try {
            $svc->review($report, $valide, trim((string) ($this->retour[$reportId] ?? '')) ?: null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError("retour.$reportId", $e->getMessage());

            return;
        }
        unset($this->retour[$reportId]);
        $this->toast($valide ? 'Rapport validé. L’étudiant est prévenu par e-mail.' : 'Demande de compléments envoyée à l’étudiant.', $valide ? 'ok' : 'info');
    }

    /* Versement */
    public bool $versement = false;

    public ?int $versementId = null;

    public ?int $montant = null;

    public ?int $echeanceId = null;

    public string $methode = 'Orange Money';

    public string $reference = '';

    public string $date = '';

    /* Échéancier : modification d'une échéance (acompte, solde…) */
    public ?int $echEditId = null;

    public ?int $echMontant = null;

    public string $echDate = '';

    /* Attribution d'un projet */
    public bool $attribution = false;

    public ?int $projet = null;

    public string $echeance = '';

    public bool $editionProfil = false;

    public array $profil = [];

    public function modifierProfil(): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $s = $this->student->fresh('user');
        $this->profil = ['name' => $s->user->name, 'email' => $s->user->email, 'phone' => $s->user->phone,
            'birth_date' => $s->birth_date?->toDateString(), 'gender' => $s->gender, 'country' => $s->country, 'city' => $s->city, 'level' => $s->level,
            'nationality' => $s->nationality, 'district' => $s->district, 'occupation' => $s->occupation, 'education_level' => $s->education_level];
        $this->resetErrorBag();
        $this->editionProfil = true;
    }

    public function enregistrerProfil(): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        foreach ($this->profil as $field => $value) {
            if (is_string($value)) {
                $this->profil[$field] = trim($value);
            }
        }
        if (is_string($this->profil['email'] ?? null)) {
            $this->profil['email'] = mb_strtolower($this->profil['email']);
        }
        foreach (['phone', 'birth_date', 'gender', 'country', 'city', 'nationality', 'district', 'occupation', 'education_level'] as $field) {
            if (($this->profil[$field] ?? null) === '') {
                $this->profil[$field] = null;
            }
        }
        $data = $this->validate([
            'profil.name' => 'required|string|max:255',
            'profil.email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->student->user_id)],
            'profil.phone' => 'nullable|string|max:30', 'profil.birth_date' => 'nullable|date|before_or_equal:today',
            'profil.gender' => 'nullable|string|max:20', 'profil.country' => 'nullable|string|max:100',
            'profil.city' => 'nullable|string|max:150', 'profil.level' => 'required|in:Débutant,Intermédiaire,Avancé',
            'profil.nationality' => 'nullable|string|max:100', 'profil.district' => 'nullable|string|max:150',
            'profil.occupation' => 'nullable|string|max:40', 'profil.education_level' => 'nullable|string|max:40',
        ], [], ['profil.name' => 'nom complet', 'profil.email' => 'adresse e-mail', 'profil.birth_date' => 'date de naissance'])['profil'];
        DB::transaction(function () use ($data) {
            $s = Student::lockForUpdate()->findOrFail($this->student->id);
            $u = $s->user()->lockForUpdate()->firstOrFail();
            $identity = Arr::only($data, ['name', 'email', 'phone']);
            if ($u->email !== $data['email']) {
                $u->email_verified_at = null;
                $u->remember_token = null;
            }
            $u->fill($identity)->save();
            $s->update(Arr::only($data, ['birth_date', 'gender', 'country', 'city', 'level', 'nationality', 'district', 'occupation', 'education_level']));
            AuditLog::record('Profil étudiant modifié', $s->matricule);
        });
        $this->student->refresh();
        $this->reset('editionProfil', 'profil');
        $this->toast('Profil étudiant mis à jour.');
    }

    /* Remise commerciale : réduit l'échéancier d'une formation */
    public bool $remise = false;

    public ?int $remiseFormation = null;

    public string $remiseType = 'percent';

    public ?int $remiseValeur = null;

    public ?string $remiseMotif = null;

    public function ouvrirRemise(): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $this->remiseFormation = $this->student->formations->first()?->id;
        $this->remise = true;
    }

    public function enregistrerRemise(\App\Services\DiscountService $svc): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $this->validate([
            'remiseFormation' => 'required|exists:formations,id',
            'remiseType' => 'required|in:percent,fixed',
            'remiseValeur' => ['required', 'integer', 'min:1', 'max:'.($this->remiseType === 'percent' ? 100 : 100_000_000)],
            'remiseMotif' => 'nullable|string|max:80',
        ], [], ['remiseFormation' => 'formation', 'remiseValeur' => 'remise', 'remiseMotif' => 'motif']);
        $formation = $this->student->formations->firstWhere('id', $this->remiseFormation);
        abort_unless($formation, 422);
        $d = $svc->apply($this->student, $formation, $this->remiseType, (int) $this->remiseValeur, $this->remiseMotif, auth()->user());
        $this->reset('remise', 'remiseValeur', 'remiseMotif');
        $this->student->refresh();
        $this->toast('Remise de '.$d->intitule().' appliquée sur '.$formation->code.'.');
    }

    public function ouvrirVersement(): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $next = $this->student->nextSchedule();
        $this->echeanceId = $next?->id;
        $this->montant = $next?->remaining();
        $this->date = now()->toDateString();
        $this->versement = true;
    }

    public function updatedEcheanceId($value): void
    {
        $this->montant = $value ? $this->student->schedules->firstWhere('id', $value)?->remaining() : null;
    }

    public function enregistrerVersement(PaymentService $svc): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $this->validate(['montant' => 'required|integer|min:500', 'methode' => 'required|in:'.implode(',', Payment::METHODS), 'reference' => 'nullable|string|max:60', 'date' => 'required|date|before_or_equal:today', 'echeanceId' => 'nullable|integer']);
        abort_if($this->echeanceId && ! $this->student->schedules->contains('id', $this->echeanceId), 422);
        $p = $svc->record($this->student, $this->montant, $this->methode, $this->reference ?: null, Carbon::parse($this->date), null, $this->echeanceId);
        $this->reset('versement', 'montant', 'reference');
        $this->student->refreshAllocation();
        $this->toast('Versement enregistré : reçu '.$p->receipt_number.'.');
    }

    public function appliquerPenalite(int $id, PenaltyService $svc): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $x = $this->student->scheduleRows()->firstWhere('id', $id);
        abort_unless($x, 404);
        $p = $svc->appliquer($x);
        $this->student->refresh()->refreshAllocation();
        $this->toast($p ? 'Pénalité de '.fcfa($p->amount).' ajoutée. L’étudiant est prévenu.' : 'Cette échéance n’appelle pas de pénalité.', $p ? 'ok' : 'warn');
    }

    public function annulerPenalite(int $id, PenaltyService $svc): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $x = $this->student->scheduleRows()->firstWhere('id', $id);
        abort_unless($x, 404);
        $svc->annuler($x);
        $this->student->refresh()->refreshAllocation();
        $this->toast('Pénalité annulée. L’étudiant est prévenu.');
    }

    public function modifierVersement(int $id): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $p = $this->student->payments()->findOrFail($id);
        $this->resetErrorBag();
        $this->versementId = $p->id;
        $this->montant = $p->amount;
        $this->methode = $p->method;
        $this->reference = (string) $p->publicTransactionRef();
        $this->date = $p->paid_on->toDateString();
        $this->echeanceId = $p->payment_schedule_id;
    }

    public function corrigerVersement(PaymentService $svc): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $p = $this->student->payments()->findOrFail($this->versementId);
        $this->validate(['montant' => 'required|integer|min:1|max:100000000', 'methode' => 'required|in:'.implode(',', array_unique([...Payment::METHODS, $p->method])),
            'reference' => 'nullable|string|max:60', 'date' => 'required|date|before_or_equal:today', 'echeanceId' => 'nullable|integer']);
        abort_if($this->echeanceId && ! $this->student->schedules->contains('id', $this->echeanceId), 422);
        $ref = $this->reference ?: ($p->publicTransactionRef() ? null : $p->transaction_ref);   // un marqueur interne est conservé
        $svc->modifier($p, $this->montant, $this->methode, $ref, Carbon::parse($this->date), $this->echeanceId ?: null);
        $this->reset('versementId', 'montant', 'reference', 'methode');
        $this->student->refresh()->refreshAllocation();
        $this->toast('Versement '.$p->receipt_number.' corrigé. L’étudiant est prévenu.');
    }

    public function supprimerVersement(int $id, PaymentService $svc): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $p = $this->student->payments()->findOrFail($id);
        $svc->supprimer($p);
        $this->student->refresh()->refreshAllocation();
        $this->toast('Versement '.$p->receipt_number.' supprimé. L’étudiant est prévenu.');
    }

    public function ouvrirEcheance(int $id): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $x = $this->student->schedules->firstWhere('id', $id);
        abort_unless($x, 404);
        $this->resetErrorBag();
        $this->echEditId = $x->id;
        $this->echMontant = $x->amount;
        $this->echDate = $x->due_on->toDateString();
    }

    /**
     * Modifie le montant et la date d'une échéance (acompte ou solde) : l'écart est reporté
     * sur les autres échéances de la même formation pour garder le total inchangé.
     */
    public function enregistrerEcheance(): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $x = $this->student->schedules->firstWhere('id', $this->echEditId);
        abort_unless($x, 404);
        $siblings = $this->student->schedules->where('formation_id', $x->formation_id)->where('id', '!=', $x->id)->filter(fn ($s) => ! $s->isPenalty() && ! $x->isPenalty());
        $max = $siblings->isEmpty() ? 100_000_000 : (int) $siblings->sum('amount') + $x->amount;
        $this->validate([
            'echMontant' => 'required|integer|min:0|max:'.$max,
            'echDate' => 'required|date',
        ], ['echMontant.max' => 'Le montant ne peut pas dépasser le total de la formation ('.number_format($max, 0, ',', ' ').' FCFA).'],
            ['echMontant' => 'montant', 'echDate' => 'date']);

        DB::transaction(function () use ($x, $siblings) {
            $delta = $this->echMontant - $x->amount;
            $avant = $x->amount.' FCFA / '.$x->due_on->toDateString();
            $x->update(['amount' => $this->echMontant, 'due_on' => $this->echDate]);
            foreach ($siblings->sortBy([['due_on', 'desc'], ['id', 'desc']]) as $s) {
                if ($delta === 0) {
                    break;
                }
                if ($delta > 0) {
                    $cut = min($delta, $s->amount);
                    $s->decrement('amount', $cut);
                    $delta -= $cut;
                } else {
                    $s->increment('amount', -$delta);
                    $delta = 0;
                }
            }
            AuditLog::record('Échéance modifiée', $this->student->matricule.' — '.$x->label.' : '.$avant.' → '.$this->echMontant.' FCFA / '.$this->echDate.($siblings->isNotEmpty() ? ' (écart reporté sur les autres échéances)' : ''));
        });
        $this->reset('echEditId', 'echMontant', 'echDate');
        $this->student->refreshAllocation();
        $this->toast('Échéance « '.$x->label.' » mise à jour'.($siblings->isNotEmpty() ? ' — le solde a été réajusté automatiquement' : '').'.');
    }

    public function ouvrirAttribution(): void
    {
        abort_unless(auth()->user()->can('admin.projets'), 403);
        $this->projet = null;
        $this->echeance = now()->addDays(10)->toDateString();
        $this->attribution = true;
    }

    public function attribuer(ProjectService $svc): void
    {
        abort_unless(auth()->user()->can('admin.projets'), 403);
        $this->validate(['projet' => 'required|exists:projects,id', 'echeance' => 'required|date|after_or_equal:today']);
        [$n] = $svc->assign(Project::findOrFail($this->projet), collect([$this->student->load('formations', 'user')]), Carbon::parse($this->echeance), force: true);
        $this->attribution = false;
        $this->toast($n ? 'Projet attribué. L\'étudiant est prévenu.' : 'Ce projet a déjà été attribué à cet étudiant.', $n ? 'ok' : 'warn');
    }

    public function closeModal(): void
    {
        $this->suppression = $this->versement = $this->attribution = $this->editionProfil = $this->inscription = $this->remise = false;
        $this->reset('versementId', 'profil', 'echEditId', 'echMontant', 'echDate');
        $this->resetErrorBag();
        $this->corrige = null;
    }

    public function statut(string $status): void
    {
        abort_unless(array_key_exists($status, Student::STATUSES), 422);
        $this->student->update(['status' => $status]);
        $this->student->user->update(['status' => $status === 'suspendu' ? 'suspendu' : 'actif']);
        AuditLog::record('Statut étudiant : '.Student::STATUSES[$status], $this->student->matricule);
        $this->toast('Statut mis à jour : '.Student::STATUSES[$status].'.');
    }

    /** Prolongation de l'accès complet (date), ou retour à la fin de session (vide). */
    public ?string $accesJusquau = null;

    public function enregistrerAcces(): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $this->validate(['accesJusquau' => 'nullable|date'], [], ['accesJusquau' => 'date de fin d’accès']);
        $this->student->update(['access_until' => $this->accesJusquau ?: null]);
        $this->student = $this->student->fresh();
        AuditLog::record('Accès étudiant modifié', $this->student->matricule.' — '.($this->accesJusquau ? 'accès complet jusqu’au '.\Illuminate\Support\Carbon::parse($this->accesJusquau)->format('d/m/Y') : 'fin de session'));
        $this->toast($this->student->isReadOnly() ? 'Compte en lecture seule.' : 'Accès complet jusqu’au '.$this->student->accessEndsOn()?->translatedFormat('j F Y').'.');
    }

    public bool $suppression = false;

    public string $confirmation = '';

    public function ouvrirSuppression(): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $this->resetErrorBag();
        $this->confirmation = '';
        $this->suppression = true;
    }

    /** Efface le compte et toutes ses données, après saisie du matricule. */
    public function supprimerCompte(\App\Services\SuppressionEtudiant $svc): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $this->resetErrorBag();
        if (mb_strtoupper(trim($this->confirmation)) !== mb_strtoupper($this->student->matricule)) {
            $this->addError('confirmation', 'Écrivez le matricule exact : '.$this->student->matricule.'.');

            return;
        }
        $trace = $svc->supprimer($this->student);
        session()->flash('toast', 'Compte supprimé définitivement : '.$trace.'.');
        $this->redirectRoute('admin.etudiants', navigate: true);
    }

    public function renvoyerActivation(): void
    {
        Password::broker('activations')->sendResetLink(['email' => $this->student->user->email]);
        $this->toast('Lien de connexion envoyé à '.$this->student->user->email.'.');
    }

    public function render(AvailabilityService $dispo)
    {
        $s = $this->student->load(['user', 'formations', 'promotion', 'enrollments.formation', 'enrollments.promotion', 'assignments' => fn ($q) => $q->with('project.formation')->withCount('submissions'),
            'payments.recorder', 'schedules.formation', 'certificates', 'finalReports.reviewer', 'discounts.formation', 'discounts.creator']);
        /* Données chargées seulement quand elles sont affichées (la fiche s'actualise toutes les 15 s) */
        $presences = $this->onglet === 'presences' ? $s->presences()->with('seance.formation')->latest('created_at')->take(30)->get() : collect();
        $pubs = $this->onglet === 'compte' ? $s->assignments->filter(fn ($a) => $a->project->type === 'Personnel')
            ->sortByDesc('submitted_at')->each->load('submissions.files') : collect();
        $projects = $this->attribution ? Project::with('formation')->where('published', true)
            ->whereDoesntHave('assignments', fn ($q) => $q->where('student_id', $s->id))->orderBy('formation_id')->orderBy('title')->get() : collect();

        $simulation = null;
        if ($this->inscription) {
            $add = $this->action !== 'retirer' && $this->nouvelle ? \App\Models\Formation::find($this->nouvelle) : null;
            $remove = $this->action !== 'ajouter' && $this->ancienne ? \App\Models\Formation::find($this->ancienne) : null;
            $simulation = app(\App\Services\EnrollmentService::class)->preview($s, $add, $remove) + ['add' => $add, 'remove' => $remove];
        }
        $alloc = $s->allocation();
        $parFormation = $s->formations->map(fn ($f) => ['f' => $f, 'due' => (int) $s->schedules->where('formation_id', $f->id)->sum('amount'), 'penalite' => (int) $s->schedules->where('formation_id', $f->id)->whereNotNull('penalty_for_id')->sum('amount'),
            'paid' => (int) $s->schedules->where('formation_id', $f->id)->sum(fn ($x) => $alloc[$x->id] ?? 0)]);

        return $this->page('livewire.admin.etudiant', ['s' => $s, 'rappels' => AuditLog::with('user')->where('subject', $s->matricule)->where('action', 'like', Student::RAPPEL.'%')->latest('created_at')->latest('id')->take(5)->get(), 'etat' => $dispo->row($s), 'presences' => $presences, 'projects' => $projects, 'pubs' => $pubs, 'schedules' => $s->scheduleRows(),
            'simulation' => $simulation, 'parFormation' => $parFormation, 'catalogue' => $this->inscription ? \App\Models\Formation::active()->orderBy('position')->get() : collect(),
            'sessions' => ($this->inscription || $this->onglet === 'compte') ? \App\Models\Promotion::orderByDesc('starts_on')->get() : collect()],
            $s->user->name, 'Administration <span class="sep">›</span> <a href="'.route('admin.etudiants').'" wire:navigate>Étudiants</a> <span class="sep">›</span> '.$s->matricule);
    }
}
