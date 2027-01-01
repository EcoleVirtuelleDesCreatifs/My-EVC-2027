<?php

namespace App\Livewire\Shared;

use App\Livewire\Page;
use App\Models\Conversation;
use App\Services\MessagingService;
use App\Support\Departements;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

/** Messagerie interne : étudiants, formateurs et équipe de l'école. */
class Messagerie extends Page
{
    use WithFileUploads;

    #[Url(as: 'c', except: null)]
    public ?int $conversation = null;

    /** Colonne de gauche : conversations, ou liste des étudiants (équipe et formateurs), ou départements (étudiants). */
    #[Url(except: 'conversations')]
    public string $volet = 'conversations';

    public string $formation = '';

    /** Étudiant choisi dans la liste, avant le premier message. */
    #[\Livewire\Attributes\Locked]
    public ?int $direct = null;

    /** Département choisi par l'étudiant, avant le premier message. */
    #[\Livewire\Attributes\Locked]
    public ?string $departement = null;

    #[\Livewire\Attributes\Locked]
    public int $dernierMessageVu = 0;

    public string $recherche = '';

    public string $texte = '';

    public $piece;

    public bool $nouveau = false;

    public array $destinataires = [];

    public string $objet = '';

    public string $premier = '';

    public string $filtreDest = '';

    public function mount(): void
    {
        if ($this->conversation && ! $this->courante()) {
            $this->conversation = null;
        }
        // Un étudiant arrive sur les départements, sauf s'il a un message à lire
        if (! $this->voitEtudiants() && ! $this->conversation && ! request()->has('volet') && ! Conversation::unreadCount(auth()->user())) {
            $this->volet = 'departements';
        }
        $this->dernierMessageVu = (int) $this->messagesAccessibles()->max('id');
        $this->actualiser();
    }

    private function messagesAccessibles()
    {
        return \App\Models\Message::whereIn('conversation_id', Conversation::forUser(auth()->user())->reorder()->select('conversations.id'));
    }

    public function actualiser(bool $visible = true): void
    {
        $dernier = (int) $this->messagesAccessibles()->max('id');
        if ($dernier > $this->dernierMessageVu && $this->messagesAccessibles()->where('id', '>', $this->dernierMessageVu)
            ->where('id', '<=', $dernier)->where('user_id', '!=', auth()->id())->exists()) {
            $this->dispatch('message-recu');
        }
        $this->dernierMessageVu = max($this->dernierMessageVu, $dernier);
        if ($visible && ($c = $this->courante())) {
            app(MessagingService::class)->markRead($c, auth()->user());
        }
        $this->dispatch('menu-actualiser');
    }

    private function courante(): ?Conversation
    {
        return $this->conversation ? Conversation::forUser(auth()->user())->find($this->conversation) : null;
    }

    private function voitEtudiants(): bool
    {
        return auth()->user()->space() !== 'etudiant';
    }

    /** Un clic sur un étudiant : sa conversation à deux si elle existe, sinon un message vierge qui lui est adressé. */
    public function ecrire(int $userId, MessagingService $svc): void
    {
        abort_unless($this->voitEtudiants(), 403);
        $u = $svc->recipients(auth()->user())->firstWhere('id', $userId);
        abort_unless($u?->student, 404);
        $c = Conversation::forUser(auth()->user())->whereHas('participants', fn ($q) => $q->where('users.id', $userId))->has('participants', '=', 2)->whereNull('departement')->first();
        if ($c) {
            $this->ouvrir($c->id);

            return;
        }
        $this->reset('texte', 'piece', 'conversation');
        $this->resetErrorBag();
        $this->direct = $userId;
    }

    /** Un clic sur un département : la conversation déjà ouverte avec lui, sinon un message vierge. */
    public function choisirDepartement(string $cle): void
    {
        abort_if($this->voitEtudiants(), 403);
        abort_unless(Departements::pour(auth()->user())->has($cle), 404);
        if ($c = Conversation::forUser(auth()->user())->where('created_by', auth()->id())->where('departement', $cle)->first()) {
            $this->ouvrir($c->id);

            return;
        }
        $this->reset('texte', 'piece', 'conversation', 'direct');
        $this->resetErrorBag();
        $this->departement = $cle;
    }

    public function ouvrir(int $id): void
    {
        $this->direct = $this->departement = null;
        $this->conversation = $id;
        $this->actualiser();
        $this->reset('texte', 'piece');
        $this->resetErrorBag();
    }

    public function fermer(): void
    {
        $this->conversation = $this->direct = $this->departement = null;
    }

    public function envoyer(MessagingService $svc): void
    {
        $c = $this->direct || $this->departement ? null : $this->courante();
        abort_unless($c || $this->direct || $this->departement, 404);
        $this->validate(['texte' => 'required_without:piece|nullable|string|max:5000', 'piece' => 'nullable|file|max:20480'], ['texte.required_without' => 'Écrivez un message ou joignez un fichier.']);
        $corps = trim($this->texte) ?: '📎 '.$this->piece->getClientOriginalName();
        if ($c) {
            $svc->send($c, auth()->user(), $corps, $this->piece);
        } elseif ($this->departement) {
            $this->conversation = $svc->departement(auth()->user(), $this->departement, $corps, $this->piece)->id;
            $this->departement = null;
        } else {
            $this->conversation = $svc->start(auth()->user(), [$this->direct], 'Message direct', $corps, $this->piece)->id;
            $this->direct = null;
        }
        $this->reset('texte', 'piece');
        $this->dispatch('message-envoye');
        $this->dispatch('menu-actualiser');
    }

    public function ouvrirNouveau(?int $userId = null): void
    {
        $this->reset('destinataires', 'objet', 'premier', 'filtreDest');
        if ($userId) {
            $this->destinataires = [$userId];
        }
        $this->resetErrorBag();
        $this->nouveau = true;
    }

    public function demarrer(MessagingService $svc): void
    {
        $this->validate(['destinataires' => 'required|array|min:1', 'objet' => 'required|string|max:150', 'premier' => 'required|string|max:5000'],
            ['destinataires.required' => 'Choisissez au moins un destinataire.'], ['objet' => 'objet', 'premier' => 'message']);
        $c = $svc->start(auth()->user(), $this->destinataires, trim($this->objet), trim($this->premier));
        $this->nouveau = false;
        $this->conversation = $c->id;
        $this->direct = $this->departement = null;
        $this->dispatch('message-envoye');
        $this->dispatch('menu-actualiser');
        $this->toast('Message envoyé.');
    }

    public function closeModal(): void
    {
        $this->nouveau = false;
    }

    public function render(MessagingService $svc)
    {
        $u = auth()->user();
        $list = Conversation::forUser($u)->with(['participants', 'lastMessage.user'])
            ->when($this->recherche, fn ($q) => $q->where(fn ($w) => $w->where('subject', 'like', "%{$this->recherche}%")
                ->orWhereHas('participants', fn ($p) => $p->where('name', 'like', "%{$this->recherche}%"))))->take(60)->get();
        $etudiants = collect();
        $formations = collect();
        if ($this->voitEtudiants()) {
            $tous = $svc->recipients($u)->load('student.formations', 'student.certificates', 'student.user')->filter(fn ($x) => $x->student)->values();
            $formations = $tous->flatMap(fn ($x) => $x->student->formations)->unique('id')->sortBy('position')->values();
            $terme = mb_strtolower(trim($this->recherche));
            $etudiants = $tous->when($this->formation, fn ($l) => $l->filter(fn ($x) => $x->student->formations->contains('code', $this->formation)))
                ->when($terme !== '', fn ($l) => $l->filter(fn ($x) => str_contains(mb_strtolower($x->name.' '.$x->student->matricule), $terme)))->values();
        }
        $cible = $this->direct ? \App\Models\User::with('student.formations')->find($this->direct) : null;
        $departements = ! $this->voitEtudiants() && ($this->volet === 'departements' || $this->departement) ? Departements::pour($u) : collect();
        $dep = $this->departement ? $departements->get($this->departement) : null;
        $c = $this->direct || $this->departement ? null : $this->courante()?->load(['messages.user', 'participants']);
        $recipients = $this->nouveau ? $svc->recipients($u)->filter(fn ($r) => ! $this->filtreDest || str_contains(mb_strtolower($r->name.' '.$r->roleLabel()), mb_strtolower($this->filtreDest)))->take(300) : collect();

        return $this->page('livewire.shared.messagerie', compact('list', 'c', 'u', 'recipients', 'etudiants', 'formations', 'cible', 'departements', 'dep') + ['equipe' => $this->voitEtudiants(), 'nonLues' => $list->filter->isUnreadFor($u)->count(), 'nEtudiants' => isset($tous) ? $tous->count() : 0], 'Messagerie', 'MY EVC <span class="sep">›</span> Messagerie',
            '<button class="btn btn-primary t-cta" wire:click="ouvrirNouveau"><i class="fa-solid fa-pen"></i>Nouveau message</button>');
    }
}
