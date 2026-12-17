<?php

namespace App\Livewire\Gestion;

use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\Formation;
use App\Models\RecoCompany;
use App\Models\RecoProject;
use App\Models\Student;
use App\Notifications\InvitationEntreprise;
use App\Services\RecoAttribution;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Attributes\Url;

/** RECO 60 : entreprises partenaires, pages, lien du responsable et attribution aux étudiants (administration). */
class RecoEntreprises extends Page
{
    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $etat = '';

    /** Entreprise dont on consulte la fiche complète. */
    #[Url(except: null)]
    public ?int $fiche = null;

    /** Formulaire ouvert : id, 0 = nouvelle, null = liste. */
    public ?int $edition = null;

    public array $c = [];

    public array $pages = [];

    /** Entreprise dont on choisit l'étudiant. */
    public ?int $cible = null;

    public array $attribution = ['cible' => '', 'debut' => ''];

    public ?int $fin = null;

    public string $motif = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('admin.reco'), 403);
    }

    private const VIDE = ['name' => '', 'sector' => '', 'city' => '', 'manager_name' => '', 'manager_role' => '', 'manager_phone' => '', 'manager_email' => '', 'need' => '', 'objectives' => '', 'notes' => '', 'active' => true];

    public function voir(int $id): void
    {
        $this->fiche = RecoCompany::findOrFail($id)->id;
    }

    public function nouvelle(): void
    {
        $this->resetErrorBag();
        $this->c = self::VIDE;
        $this->pages = [$this->pageVide()];
        $this->edition = 0;
    }

    public function editer(int $id): void
    {
        $co = RecoCompany::with('pages')->findOrFail($id);
        $this->fiche = null;
        $this->resetErrorBag();
        $this->c = array_map(fn ($v) => $v ?? '', $co->only(array_keys(self::VIDE)));
        $this->pages = $co->pages->map(fn ($p) => ['id' => $p->id, 'platform' => $p->platform, 'name' => $p->name, 'url' => (string) $p->url, 'followers_start' => $p->followers_start])->all();
        $this->edition = $id;
    }

    private function pageVide(): array
    {
        return ['id' => null, 'platform' => 'Facebook', 'name' => '', 'url' => '', 'followers_start' => null];
    }

    public function ajouterPage(): void
    {
        $this->pages[] = $this->pageVide();
    }

    public function retirerPage(int $i): void
    {
        unset($this->pages[$i]);
        $this->pages = array_values($this->pages);
    }

    public function enregistrer(): void
    {
        abort_if($this->edition === null, 422);
        $this->pages = RecoCompany::nettoyerPages($this->pages);
        $data = $this->validate([
            'c.name' => 'required|string|max:150', 'c.sector' => 'nullable|string|max:120', 'c.city' => 'nullable|string|max:120',
            'c.manager_name' => 'required|string|max:120', 'c.manager_role' => 'nullable|string|max:120',
            'c.manager_phone' => ['required', 'string', 'max:40', 'regex:'.RecoCompany::TELEPHONE], 'c.manager_email' => 'nullable|email|max:190',
            'c.need' => 'nullable|string|max:3000', 'c.objectives' => 'nullable|string|max:3000', 'c.notes' => 'nullable|string|max:3000', 'c.active' => 'boolean',
        ] + RecoCompany::REGLES_PAGES, RecoCompany::MESSAGES, RecoCompany::LIBELLES);

        DB::transaction(function () use ($data) {
            $co = $this->edition ? RecoCompany::findOrFail($this->edition) : new RecoCompany(['created_by' => auth()->id()]);
            $co->fill(array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data['c']))->save();
            $co->enregistrerPages($this->pages);
            AuditLog::record($this->edition ? 'RECO 60 : entreprise modifiée' : 'RECO 60 : entreprise ajoutée', $co->name);
        });
        $this->toast($this->edition ? 'Entreprise mise à jour.' : 'Entreprise enregistrée. Envoyez maintenant l\'invitation à son responsable.');
        $this->closeModal();
    }

    public function supprimer(int $id): void
    {
        $co = RecoCompany::withCount('projects')->findOrFail($id);
        if ($co->projects_count) {
            $this->toast('Cette entreprise a déjà accueilli un étudiant : désactivez-la pour garder l\'historique.', 'warn');

            return;
        }
        $user = $co->user;
        $co->delete();
        $user?->notifications()->delete();
        $user?->delete();   // compte du responsable, sans autre usage
        AuditLog::record('RECO 60 : entreprise supprimée', $co->name);
        $this->toast('Entreprise supprimée.');
    }

    /* ---------- Attribution ---------- */

    public function choisirEtudiant(int $id): void
    {
        $this->resetErrorBag();
        $this->cible = RecoCompany::findOrFail($id)->id;
        $this->attribution = ['cible' => '', 'debut' => now()->toDateString()];
    }

    public function attribuer(RecoAttribution $service): void
    {
        $this->validate(['attribution.cible' => ['required', 'regex:/^\d+-\d+$/'], 'attribution.debut' => 'required|date|after_or_equal:'.now()->subDays(59)->toDateString().'|before_or_equal:'.now()->addDays(60)->toDateString()],
            [], ['attribution.cible' => 'étudiant', 'attribution.debut' => 'date de début']);
        [$sid, $fid] = explode('-', $this->attribution['cible']);
        $p = $service->attribuer(RecoCompany::findOrFail($this->cible), Student::findOrFail($sid), Formation::findOrFail($fid), $this->attribution['debut']);
        $this->toast('Entreprise attribuée à '.$p->student->user->name.', qui vient d\'être prévenu(e).');
        $this->closeModal();
    }

    public function demanderFin(int $projectId): void
    {
        $this->resetErrorBag();
        $this->fin = RecoProject::whereIn('status', RecoProject::OPEN)->findOrFail($projectId)->id;
        $this->motif = '';
    }

    public function mettreFin(RecoAttribution $service): void
    {
        $this->validate(['motif' => 'required|string|min:3|max:250'], [], ['motif' => 'motif']);
        $service->mettreFin(RecoProject::findOrFail($this->fin), trim($this->motif));
        $this->toast('Attribution terminée. L\'entreprise est de nouveau disponible.');
        $this->closeModal();
    }

    /* ---------- Invitation et accès du responsable ---------- */

    /** Crée l'invitation (ou la renouvelle : l'ancien lien cesse de fonctionner) et l'envoie par e-mail si l'adresse est connue. */
    public function inviter(int $id): void
    {
        $co = RecoCompany::findOrFail($id);
        abort_if($co->user_id || ! $co->active, 422, 'Invitation impossible pour cette entreprise.');
        $co->renouvelerLien();
        if ($co->manager_email) {
            Notification::route('mail', $co->manager_email)->notify(new InvitationEntreprise($co));
        }
        AuditLog::record('RECO 60 : entreprise invitée', $co->name);
        $this->toast($co->manager_email ? 'Invitation envoyée à '.$co->manager_email.'. Envoyez-la aussi par WhatsApp.' : 'Invitation prête : envoyez-la par WhatsApp.');
    }

    public function annulerInvitation(int $id): void
    {
        $co = RecoCompany::whereNull('user_id')->findOrFail($id);
        $co->couperLien();
        AuditLog::record('RECO 60 : invitation annulée', $co->name);
        $this->toast('L\'invitation ne fonctionne plus.');
    }

    /** Coupe ou rétablit l'accès du responsable à son espace. */
    public function basculerAcces(int $id): void
    {
        $co = RecoCompany::with('user')->findOrFail($id);
        abort_unless($co->user?->space() === 'entreprise', 422);
        $co->user->update(['status' => $co->user->status === 'suspendu' ? 'actif' : 'suspendu']);
        AuditLog::record('RECO 60 : accès du responsable '.($co->user->status === 'suspendu' ? 'coupé' : 'rétabli'), $co->name);
        $this->toast($co->user->status === 'suspendu' ? 'L\'accès du responsable est coupé.' : 'L\'accès du responsable est rétabli.');
    }

    public function closeModal(): void
    {
        $this->edition = $this->cible = $this->fin = $this->fiche = null;
    }

    public function render(RecoAttribution $service)
    {
        $toutes = RecoCompany::with('pages', 'user', 'current.student.user', 'current.formation', 'projects.student.user')->orderBy('name')->get();
        $terme = mb_strtolower(trim($this->q));
        $items = $toutes->when($terme !== '', fn ($c) => $c->filter(fn ($co) => str_contains(mb_strtolower(implode(' ', [$co->name, $co->sector, $co->city, $co->manager_name, $co->current?->student->user->name])), $terme)))
            ->when($this->etat === 'libre', fn ($c) => $c->filter(fn ($co) => $co->active && ! $co->current))
            ->when($this->etat === 'attribuee', fn ($c) => $c->filter->current)
            ->when($this->etat === 'inactive', fn ($c) => $c->where('active', false));

        $detail = $this->fiche ? RecoCompany::with('pages', 'documents', 'user', 'projects.student.user', 'projects.formation', 'projects.reviews')->find($this->fiche) : null;

        return $this->page('livewire.gestion.reco-entreprises', ['detail' => $detail, 'toutes' => $toutes, 'items' => $items, 'attente' => $service->enAttente()], 'RECO 60 · Entreprises',
            'Administration <span class="sep">›</span> Programmes <span class="sep">›</span> <a href="'.route('admin.reco').'" wire:navigate>RECO 60</a>',
            '<button class="btn btn-primary t-cta" wire:click="nouvelle"><i class="fa-solid fa-plus"></i>Ajouter une entreprise</button>');
    }
}
