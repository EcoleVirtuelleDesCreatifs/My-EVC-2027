<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\Formation;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\Student;
use App\Notifications\Avis;
use Livewire\Attributes\Url;

/**
 * Offres d'emploi, de stage et de mission : création, ciblage
 * (tous / formations / étudiants précis), publication et suivi des candidatures.
 */
class Offres extends Page
{
    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $statut = '';

    /** Fiche offre ouverte : id ou 0 = nouvelle, null = liste. */
    public ?int $edition = null;

    public string $title = '';
    public string $company = '';
    public string $location = '';
    public string $contract_type = 'CDI';
    public string $salary = '';
    public string $description = '';
    public string $external_url = '';
    public ?string $expires_on = null;

    /** Ciblage : 'tous' | 'formations' | 'etudiants'. */
    public string $ciblage = 'tous';

    public array $formationIds = [];

    /** Étudiants choisis : [id => nom]. */
    public array $cibles = [];

    public string $rechercheEtudiant = '';

    /** Panneau candidatures ouvert : [offer_id => true]. */
    public array $candidatures = [];

    public function nouvelle(): void
    {
        $this->resetForm();
        $this->edition = 0;
    }

    public function editer(JobOffer $offer): void
    {
        $this->resetForm();
        $this->edition = $offer->id;
        $this->fill([
            'title' => $offer->title, 'company' => (string) $offer->company, 'location' => (string) $offer->location,
            'contract_type' => $offer->contract_type, 'salary' => (string) $offer->salary,
            'description' => (string) $offer->description, 'external_url' => (string) $offer->external_url,
            'expires_on' => $offer->expires_on?->toDateString(),
        ]);
        $f = $offer->targets->where('target_type', 'formation')->pluck('target_id')->all();
        $e = $offer->targets->where('target_type', 'student')->pluck('target_id');
        if ($f) {
            $this->ciblage = 'formations';
            $this->formationIds = array_map('strval', $f);
        } elseif ($e->isNotEmpty()) {
            $this->ciblage = 'etudiants';
            $this->cibles = Student::with('user')->whereIn('id', $e)->get()
                ->mapWithKeys(fn ($s) => [$s->id => $s->user->name.' · '.$s->matricule])->all();
        }
    }

    public function fermer(): void
    {
        $this->edition = null;
        $this->resetForm();
        $this->resetValidation();
    }

    private function resetForm(): void
    {
        $this->reset(['title', 'company', 'location', 'salary', 'description', 'external_url', 'expires_on',
            'formationIds', 'cibles', 'rechercheEtudiant']);
        $this->contract_type = 'CDI';
        $this->ciblage = 'tous';
    }

    public function ajouterCible(int $studentId): void
    {
        $s = Student::with('user')->find($studentId);
        if ($s) {
            $this->cibles[$s->id] = $s->user->name.' · '.$s->matricule;
        }
        $this->rechercheEtudiant = '';
    }

    public function retirerCible(int $studentId): void
    {
        unset($this->cibles[$studentId]);
    }

    protected function rules(): array
    {
        return [
            'title' => 'required|string|max:190',
            'company' => 'nullable|string|max:190',
            'location' => 'nullable|string|max:190',
            'contract_type' => 'required|in:'.implode(',', JobOffer::CONTRATS),
            'salary' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:8000',
            'external_url' => 'nullable|url|max:500',
            'expires_on' => 'nullable|date|after_or_equal:today',
            'ciblage' => 'required|in:tous,formations,etudiants',
            'formationIds' => $this->ciblage === 'formations' ? 'required|array|min:1' : 'nullable|array',
            'cibles' => $this->ciblage === 'etudiants' ? 'required|array|min:1' : 'nullable|array',
        ];
    }

    protected $messages = [
        'formationIds.required' => 'Choisissez au moins une formation.',
        'cibles.required' => 'Choisissez au moins un étudiant.',
        'external_url.url' => 'Le lien externe doit être une URL valide.',
    ];

    /** Enregistre en brouillon ou publiée ; à la première publication les étudiants ciblés sont notifiés. */
    public function enregistrer(bool $publier = false): void
    {
        $data = $this->validate();
        $offer = $this->edition ? JobOffer::findOrFail($this->edition) : new JobOffer(['created_by' => auth()->id()]);
        $offer->fill([
            'title' => $data['title'], 'company' => $data['company'], 'location' => $data['location'],
            'contract_type' => $data['contract_type'], 'salary' => $data['salary'],
            'description' => $data['description'], 'external_url' => $data['external_url'],
            'expires_on' => $data['expires_on'],
        ]);
        if ($publier) {
            $offer->status = 'publiee';
            $offer->published_at ??= now();
        }
        $offer->save();

        $offer->targets()->delete();
        $cibleIds = $this->ciblage === 'formations'
            ? collect($this->formationIds)->map(fn ($id) => ['target_type' => 'formation', 'target_id' => $id])
            : ($this->ciblage === 'etudiants'
                ? collect(array_keys($this->cibles))->map(fn ($id) => ['target_type' => 'student', 'target_id' => $id])
                : collect());
        $cibleIds->each(fn ($t) => $offer->targets()->create($t));

        if ($publier) {
            $offer->refresh()->recipients()->each(fn ($s) => $s->user?->notify(
                new Avis('Nouvelle offre : '.$offer->title,
                    ($offer->company ? $offer->company.' · ' : '').($offer->contract_type).' — postulez depuis votre espace.',
                    route('etudiant.offres'), 'fa-briefcase', 'info', true)));
        }

        $this->fermer();
        $this->dispatch('toast', message: $publier ? 'Offre publiée et étudiants notifiés.' : 'Brouillon enregistré.');
    }

    public function publier(JobOffer $offer): void
    {
        $offer->update(['status' => 'publiee', 'published_at' => $offer->published_at ?? now()]);
        $offer->recipients()->each(fn ($s) => $s->user?->notify(
            new Avis('Nouvelle offre : '.$offer->title,
                ($offer->company ? $offer->company.' · ' : '').$offer->contract_type.' — postulez depuis votre espace.',
                route('etudiant.offres'), 'fa-briefcase', 'info', true)));
        $this->dispatch('toast', message: 'Offre publiée — étudiants notifiés.');
    }

    public function cloturer(JobOffer $offer): void
    {
        $offer->update(['status' => 'cloturee']);
    }

    public function rouvrir(JobOffer $offer): void
    {
        $offer->update(['status' => 'brouillon']);
    }

    public function supprimer(JobOffer $offer): void
    {
        $offer->delete();
    }

    public function voirCandidatures(int $offerId): void
    {
        $this->candidatures[$offerId] = ! ($this->candidatures[$offerId] ?? false);
    }

    /** L'admin fait avancer une candidature ; l'étudiant est notifié de l'évolution. */
    public function statutCandidature(JobApplication $app, string $statut): void
    {
        abort_unless(array_key_exists($statut, JobApplication::STATUTS), 404);
        $app->update(['status' => $statut]);
        $app->load('offer', 'student.user');
        $libelle = JobApplication::STATUTS[$statut];
        $app->student->user?->notify(new Avis(
            'Candidature « '.$app->offer->title.' »',
            match ($statut) {
                'retenue' => 'Bonne nouvelle : votre candidature a été retenue. L’équipe vous contactera pour la suite.',
                'refusee' => 'Votre candidature n’a pas été retenue cette fois-ci. D’autres offres arrivent régulièrement.',
                default => 'Votre candidature est '.$libelle.'.',
            },
            route('etudiant.offres'), 'fa-briefcase', $statut === 'retenue' ? 'ok' : 'info', in_array($statut, ['retenue', 'refusee'])));
        $this->dispatch('toast', message: 'Candidature mise à jour : '.$libelle.'.');
    }

    public function render()
    {
        $offres = JobOffer::with(['targets', 'applications.student.user', 'author'])
            ->withCount('applications')
            ->when($this->statut, fn ($q) => $q->where('status', $this->statut))
            ->when(trim($this->q), fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', '%'.trim($this->q).'%')->orWhere('company', 'like', '%'.trim($this->q).'%')))
            ->orderByDesc('published_at')->orderByDesc('id')->get();

        $resultats = collect();
        if ($this->ciblage === 'etudiants' && mb_strlen(trim($this->rechercheEtudiant)) >= 2) {
            $term = mb_strtolower(trim($this->rechercheEtudiant));
            $resultats = Student::with('user')->whereHas('user', fn ($u) => $u->where('name', 'like', '%'.$term.'%'))
                ->orWhere('matricule', 'like', '%'.$term.'%')
                ->limit(8)->get()->reject(fn ($s) => isset($this->cibles[$s->id]))->values();
        }

        return $this->page('livewire.admin.offres', [
            'offres' => $offres,
            'formations' => Formation::active()->orderBy('position')->get(),
            'resultats' => $resultats,
            'contrats' => JobOffer::CONTRATS,
            'statuts' => JobOffer::STATUTS,
            'statutsCandidature' => JobApplication::STATUTS,
        ], 'Offres d’emploi', 'Administration <span class="sep">›</span> Offres d’emploi', $this->edition === null
            ? '<button class="btn btn-primary t-cta" wire:click="nouvelle"><i class="fa-solid fa-plus"></i>Nouvelle offre</button>'
            : null);
    }
}
