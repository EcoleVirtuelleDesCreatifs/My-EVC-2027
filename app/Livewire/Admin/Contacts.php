<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\Campagne;
use App\Models\Contact;
use App\Models\NewsletterSubscriber;
use App\Notifications\MessageCampagne;
use App\Services\ImportContacts;
use App\Support\Publics;
use App\Support\Whatsapp;
use Illuminate\Support\Facades\Notification;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/** Contacts à informer et à relancer : demandes de programme, abonnés, préinscrits sans compte, anciens étudiants. */
class Contacts extends Page
{
    use WithFileUploads, WithPagination;

    #[Url(except: 'programme')]
    public string $groupe = 'programme';

    #[Url(except: '')]
    public string $q = '';

    public bool $import = false;

    public $fichier = null;

    public bool $redaction = false;

    public array $c = [];

    public function updated($prop): void
    {
        if (in_array($prop, ['groupe', 'q'], true)) {
            $this->resetPage();
        }
    }

    private function autoriser(): void
    {
        abort_unless(auth()->user()->can('admin.messages'), 403);
    }

    public function importer(ImportContacts $svc): void
    {
        $this->autoriser();
        $this->validate(['fichier' => 'required|file|max:2048|extensions:json,csv,txt'], ['fichier.*' => 'Choisissez un fichier .csv ou .json de 2 Mo au plus.']);
        $n = $svc->depuis($this->fichier->get(), $this->fichier->getClientOriginalExtension());
        $this->reset('fichier', 'import');
        $this->toast($n['contacts'].' contact(s) ajouté(s), '.$n['completes'].' complété(s), '.$n['abonnes'].' abonné(s), '.$n['preinscriptions'].' préinscription(s).'.($n['ignores'] ? ' '.$n['ignores'].' ligne(s) ignorée(s).' : ''));
    }

    public function rediger(): void
    {
        $this->autoriser();
        $this->resetErrorBag();
        $this->c = ['publics' => [array_key_exists($this->groupe, Publics::LISTE) ? $this->groupe : 'programme'], 'sujet' => 'Les préinscriptions de la nouvelle rentrée sont ouvertes', 'bouton' => 'Faire ma préinscription', 'lien' => url('/preinscription'),
            'message' => "Bonjour {nom},\n\nVous vous êtes intéressé à nos formations à l’École Virtuelle des Créatifs. Une nouvelle rentrée se prépare et les préinscriptions sont ouvertes.\n\nLa préinscription se fait en ligne, en quelques minutes. Si vous avez une question avant de vous lancer, répondez simplement à cet e-mail."];
        $this->redaction = true;
    }

    private function valider(): void
    {
        $this->autoriser();
        $this->validate(['c.sujet' => 'required|string|max:150', 'c.message' => 'required|string|max:3000', 'c.bouton' => 'required|string|max:40', 'c.lien' => ['required', 'url:https,http', 'max:250'], 'c.publics' => 'required|array|min:1', 'c.publics.*' => 'in:'.implode(',', array_keys(Publics::LISTE))],
            ['c.publics.required' => 'Choisissez au moins un groupe.'], ['c.sujet' => 'objet', 'c.message' => 'message', 'c.bouton' => 'texte du bouton', 'c.lien' => 'lien du bouton', 'c.publics' => 'destinataires']);
    }

    /** Un seul exemplaire, à la personne connectée. */
    public function essayer(): void
    {
        $this->valider();
        $u = auth()->user();
        $x = new Campagne(['sujet' => $this->c['sujet'], 'message' => $this->c['message'], 'bouton' => $this->c['bouton'], 'lien' => $this->c['lien']]);
        try {
            Notification::route('mail', $u->email)->notify(new MessageCampagne($x, new NewsletterSubscriber(['email' => $u->email, 'name' => $u->name])));
            $this->toast('Essai envoyé à '.$u->email.'.');
        } catch (\Throwable $e) {
            report($e);
            $this->toast('L’essai n’est pas parti. Réessayez dans un instant.', 'warn');
        }
    }

    public function envoyer(): void
    {
        $this->valider();
        $qui = Publics::personnes($this->c['publics']);
        if ($qui->isEmpty()) {
            $this->addError('c.publics', 'Personne à contacter dans ce choix.');

            return;
        }
        $x = Campagne::create(['created_by' => auth()->id(), 'sujet' => trim($this->c['sujet']), 'message' => trim($this->c['message']), 'bouton' => trim($this->c['bouton']), 'lien' => $this->c['lien'], 'publics' => array_values($this->c['publics'])]);
        $n = $x->destinataires($qui);
        AuditLog::record('Relance groupée lancée', $x->sujet.' — '.$n.' destinataire(s)');
        $this->redaction = false;
        $this->toast('Relance lancée pour '.$n.' personne'.($n > 1 ? 's' : '').'. Les e-mails partent petit à petit.');
    }

    public function arreter(int $id): void
    {
        $this->autoriser();
        $x = Campagne::findOrFail($id);
        $x->update(['stopped_at' => $x->stopped_at ? null : now()]);
        AuditLog::record($x->stopped_at ? 'Relance groupée arrêtée' : 'Relance groupée reprise', $x->sujet);
        $this->toast($x->stopped_at ? 'Envoi arrêté.' : 'Envoi repris.');
    }

    public function noterWhatsapp(string $email): void
    {
        $this->autoriser();
        AuditLog::record('Contact relancé par WhatsApp', $email);
    }

    public function exporter()
    {
        $this->autoriser();
        $net = fn ($v) => '"'.str_replace('"', '""', preg_match('/^[=+\-@]/', (string) $v) && ! preg_match('/^\+?[\d ]+$/', (string) $v) ? "'".$v : (string) $v).'"';   // pas de formule dans Excel
        $csv = "email;nom;telephone\n".Publics::groupe($this->groupe)->map(fn ($x) => $net($x['email']).';'.$net($x['name']).';'.$net($x['phone']))->implode("\n");

        return response()->streamDownload(fn () => print ("\xEF\xBB\xBF".$csv), 'contacts-evc-'.$this->groupe.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function closeModal(): void
    {
        $this->import = $this->redaction = false;
        $this->reset('fichier');
    }

    public function render()
    {
        $this->autoriser();
        $groupe = array_key_exists($this->groupe, Publics::LISTE) ? $this->groupe : 'programme';
        $tous = Publics::groupe($groupe)->unique('email')->values();
        $mot = mb_strtolower(trim($this->q));
        $liste = $tous->when($mot !== '', fn ($c) => $c->filter(fn ($x) => str_contains(mb_strtolower($x['name'].' '.$x['email'].' '.$x['phone']), $mot))->values());
        $page = $this->getPage();
        $items = new \Illuminate\Pagination\LengthAwarePaginator($liste->forPage($page, 20)->values(), $liste->count(), 20, $page, ['path' => request()->url()]);
        $mails = $items->pluck('email');
        $message = fn ($x) => Whatsapp::lien($x['phone'], null, 'Bonjour '.($x['name'] ?: '').",\n\nIci l’École Virtuelle des Créatifs. Les préinscriptions de la nouvelle rentrée sont ouvertes : ".url('/preinscription')."\n\nAvez-vous une question sur nos formations ?");

        return $this->page('livewire.admin.contacts', ['g' => $groupe, 'items' => $items, 'message' => $message, 'nb' => collect(Publics::LISTE)->map(fn ($x, $k) => $k === $groupe ? $tous->count() : Publics::groupe($k)->unique('email')->count()),
            'fiches' => Contact::whereIn('email', $mails)->get()->keyBy('email'), 'abos' => NewsletterSubscriber::whereIn('email', $mails)->get()->keyBy('email'),
            'campagnes' => Campagne::with('auteur', 'news')->latest('id')->take(6)->get(), 'vises' => $this->redaction ? Publics::personnes((array) ($this->c['publics'] ?? []))->count() : 0],
            'Contacts et relances', 'Administration <span class="sep">›</span> Admissions <span class="sep">›</span> Contacts et relances',
            '<button class="btn btn-ghost t-cta me-2" wire:click="$set(\'import\', true)"><i class="fa-solid fa-file-import"></i>Importer</button><button class="btn btn-primary t-cta" wire:click="rediger"><i class="fa-solid fa-paper-plane"></i>Écrire à un groupe</button>');
    }
}
