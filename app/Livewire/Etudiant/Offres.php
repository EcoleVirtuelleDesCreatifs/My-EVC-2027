<?php

namespace App\Livewire\Etudiant;

use App\Livewire\Page;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\User;
use App\Notifications\Avis;
use Illuminate\Support\Facades\Storage;
use Livewire\WithFileUploads;

/**
 * Offres d'emploi et de stage ciblées par l'équipe : l'étudiant consulte
 * les offres qui le concernent et postule avec un message et son CV.
 */
class Offres extends Page
{
    use WithFileUploads;

    /** Offre dont le formulaire de candidature est ouvert. */
    public ?int $postulerId = null;

    public string $message = '';

    public bool $joindreCv = false;

    public $cvUpload = null;

    public function ouvrirPostuler(int $offerId): void
    {
        $s = $this->student();
        abort_unless($s && JobOffer::visibleFor($s)->whereKey($offerId)->exists(), 404);
        abort_if(JobApplication::where('job_offer_id', $offerId)->where('student_id', $s->id)->exists(), 403);
        $this->postulerId = $offerId;
        $this->message = '';
        $this->joindreCv = (bool) $s->cv_path;
        $this->cvUpload = null;
        $this->resetValidation();
    }

    public function fermerPostuler(): void
    {
        $this->postulerId = null;
        $this->message = '';
        $this->cvUpload = null;
    }

    public function postuler(int $offerId): void
    {
        $s = $this->student();
        $offer = JobOffer::visibleFor($s)->whereKey($offerId)->firstOrFail();
        abort_if(JobApplication::where('job_offer_id', $offerId)->where('student_id', $s->id)->exists(), 403);

        $this->validate([
            'message' => 'required|string|min:10|max:2000',
            'cvUpload' => 'nullable|file|mimes:pdf,doc,docx,odt|max:10240',
        ], [
            'message.required' => 'Écrivez un court message de motivation.',
            'message.min' => 'Votre message doit faire au moins 10 caractères.',
            'cvUpload.mimes' => 'Le CV doit être en PDF, Word ou OpenDocument.',
            'cvUpload.max' => 'Le CV ne doit pas dépasser 10 Mo.',
        ]);

        $path = $name = null;
        if ($this->cvUpload) {
            $path = $this->cvUpload->store('offres', 'local');
            $name = $this->cvUpload->getClientOriginalName();
        }

        $app = JobApplication::create([
            'job_offer_id' => $offer->id,
            'student_id' => $s->id,
            'message' => trim($this->message),
            'cv_path' => $path,
            'cv_name' => $name,
            'join_dossier_cv' => $this->joindreCv,
        ]);

        User::permission('admin.etudiants')->where('status', 'actif')->get()->each->notify(
            new Avis('Candidature de '.$s->user->name,
                'Sur l’offre « '.$offer->title.' » — à consulter dans Offres d’emploi.',
                route('admin.offres'), 'fa-briefcase', 'info', true));

        $this->fermerPostuler();
        $this->toast('Candidature envoyée — l’équipe a été notifiée.');
    }

    public function retirer(JobApplication $app): void
    {
        abort_unless($app->student_id === $this->student()?->id, 403);
        abort_unless($app->status === 'envoyee', 403);
        if ($app->cv_path) {
            Storage::disk('local')->delete($app->cv_path);
        }
        $app->delete();
        $this->toast('Candidature retirée.');
    }

    public function render()
    {
        $s = $this->student();
        $offres = $s ? JobOffer::visibleFor($s)->with('targets')->latest('published_at')->get() : collect();
        $candidatures = $s ? $s->jobApplications()->with('offer')->latest()->get() : collect();
        $postulees = $candidatures->pluck('job_offer_id');

        return $this->page('livewire.etudiant.offres', [
            'offres' => $offres,
            'candidatures' => $candidatures,
            'postulees' => $postulees,
            'student' => $s,
            'statuts' => JobApplication::STATUTS,
        ], 'Offres d’emploi', 'Mon espace <span class="sep">›</span> Offres d’emploi');
    }
}
