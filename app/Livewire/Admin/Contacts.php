<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\Campagne;
use App\Models\CampagneEnvoi;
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

    /** Diffusion WhatsApp en cours à l'écran. */
    #[Url(except: null)]
    public ?int $diffusion = null;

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

    public function redigerWhatsapp(): void
    {
        $this->rediger();
        $ancien = $this->groupe === 'anciens';
        $this->c = ['canal' => 'whatsapp', 'publics' => $this->c['publics'], 'sujet' => 'Nouvelle rentrée '.now()->addMonth()->year,
            'message' => "Bonjour {nom},\n\nIci l’École Virtuelle des Créatifs (EVC). ".($ancien ? 'Vous avez suivi une formation avec nous, et nous espérons que vous allez bien. Une nouvelle rentrée se prépare : c’est l’occasion d’ajouter une compétence à votre parcours.' : 'Vous vous êtes intéressé à nos formations, et une nouvelle rentrée se prépare.')
                ."\n\nLes préinscriptions sont ouvertes ici :\n".url('/preinscription')."\n\nVoulez-vous que je vous envoie le programme et les tarifs ?\n\nPour ne plus recevoir nos messages, répondez STOP."];
    }

    public function rediger(): void
    {
        $this->autoriser();
        $this->resetErrorBag();
        $this->c = ['canal' => 'email', 'publics' => [array_key_exists($this->groupe, Publics::LISTE) ? $this->groupe : 'programme'], 'sujet' => 'Les préinscriptions de la nouvelle rentrée sont ouvertes', 'bouton' => 'Faire ma préinscription', 'lien' => url('/preinscription'),
            'message' => "Bonjour {nom},\n\nVous vous êtes intéressé à nos formations à l’École Virtuelle des Créatifs. Une nouvelle rentrée se prépare et les préinscriptions sont ouvertes.\n\nLa préinscription se fait en ligne, en quelques minutes. Si vous avez une question avant de vous lancer, répondez simplement à cet e-mail."];
        $this->redaction = true;
    }

    private function canal(): string
    {
        return ($this->c['canal'] ?? '') === 'whatsapp' ? 'whatsapp' : 'email';
    }

    private function valider(): void
    {
        $this->autoriser();
        $mail = $this->canal() === 'email';
        $this->validate(['c.sujet' => 'required|string|max:150', 'c.message' => 'required|string|max:'.($mail ? 3000 : 1000)] + ($mail ? ['c.bouton' => 'required|string|max:40', 'c.lien' => ['required', 'url:https,http', 'max:250']] : []) + ['c.publics' => 'required|array|min:1', 'c.publics.*' => 'in:'.implode(',', array_keys(Publics::LISTE))],
            ['c.publics.required' => 'Choisissez au moins un groupe.'], ['c.sujet' => 'objet', 'c.message' => 'message', 'c.bouton' => 'texte du bouton', 'c.lien' => 'lien du bouton', 'c.publics' => 'destinataires']);
    }

    /** Un seul exemplaire, à la personne connectée. */
    public function essayer(): void
    {
        $this->valider();
        abort_unless($this->canal() === 'email', 422);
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
        $wa = $this->canal() === 'whatsapp';
        $qui = $wa ? Publics::whatsapp($this->c['publics']) : Publics::personnes($this->c['publics']);
        if ($qui->isEmpty()) {
            $this->addError('c.publics', $wa ? 'Personne avec un numéro WhatsApp dans ce choix.' : 'Personne à contacter dans ce choix.');

            return;
        }
        $x = Campagne::create(['canal' => $this->canal(), 'created_by' => auth()->id(), 'sujet' => trim($this->c['sujet']), 'message' => trim($this->c['message']), 'bouton' => $wa ? null : trim($this->c['bouton']), 'lien' => $wa ? null : $this->c['lien'], 'publics' => array_values($this->c['publics'])]);
        $n = $x->destinataires($qui);
        AuditLog::record($wa ? 'Diffusion WhatsApp préparée' : 'Relance groupée lancée', $x->sujet.' — '.$n.' destinataire(s)');
        $this->redaction = false;
        if ($wa) {
            $this->diffusion = $x->id;
            $this->toast('Diffusion prête pour '.$n.' personne'.($n > 1 ? 's' : '').'. Envoyez les messages un par un.');

            return;
        }
        $this->toast('Relance lancée pour '.$n.' personne'.($n > 1 ? 's' : '').'. Les e-mails partent petit à petit.');
    }

    private function envoi(int $id): CampagneEnvoi
    {
        $this->autoriser();

        return CampagneEnvoi::where('campagne_id', $this->diffusion)->whereHas('campagne', fn ($q) => $q->where('canal', 'whatsapp'))->findOrFail($id);
    }

    /** Le clic a ouvert WhatsApp ; on note l'envoi et la personne suivante s'affiche. */
    public function waEnvoye(int $id): void
    {
        $this->envoi($id)->update(['etat' => 'envoye', 'sent_at' => now(), 'sent_by' => auth()->id()]);
    }

    /** Remet la personne en fin de liste. */
    public function waPlusTard(int $id): void
    {
        $e = $this->envoi($id);
        $e->update(['updated_at' => now()->addSecond()]);
    }

    public function waSansWhatsapp(int $id): void
    {
        $this->envoi($id)->update(['etat' => 'echec', 'sent_at' => null]);
    }

    /** A répondu STOP : plus aucun message, ni WhatsApp ni e-mail. */
    public function waStop(int $id): void
    {
        $e = $this->envoi($id);
        NewsletterSubscriber::updateOrCreate(['email' => $e->email], ['name' => $e->name, 'unsubscribed_at' => now()]);
        $e->update(['etat' => $e->etat === 'envoye' ? 'envoye' : 'exclu']);
        $this->toast(($e->name ?: $e->email).' ne recevra plus de messages.');
    }

    public function waAnnuler(int $id): void
    {
        $this->envoi($id)->update(['etat' => 'attente', 'sent_at' => null, 'sent_by' => null]);
    }

    /** Carnet d'adresses à importer dans le téléphone, pour une liste de diffusion native. */
    public function carnet()
    {
        $this->autoriser();
        $x = Campagne::where('canal', 'whatsapp')->findOrFail($this->diffusion);
        $net = fn ($v) => str_replace(['\\', ';', ',', "\r", "\n"], ['\\\\', '\;', '\,', ' ', ' '], (string) $v);
        $vcf = $x->envois()->where('etat', '!=', 'exclu')->orderBy('name')->get()->reject(fn ($e) => Publics::refuse($e->email))->map(fn ($e) => "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:EVC ".$net($e->name ?: $e->email)."\r\nN:;EVC ".$net($e->name ?: $e->email).";;;\r\nTEL;TYPE=CELL:+".preg_replace('/^https:\/\/wa\.me\/(\d+).*$/', '$1', Whatsapp::lien($e->phone))."\r\nEND:VCARD\r\n")->implode('');
        AuditLog::record('Carnet WhatsApp téléchargé', $x->sujet);

        return response()->streamDownload(fn () => print ($vcf), 'contacts-whatsapp-evc.vcf', ['Content-Type' => 'text/vcard; charset=UTF-8']);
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

    private function etatDiffusion(): ?array
    {
        $x = $this->diffusion ? Campagne::where('canal', 'whatsapp')->find($this->diffusion) : null;
        if (! $x) {
            return null;
        }
        // Quelqu'un qui s'est retiré, ou est devenu étudiant depuis, sort de la liste.
        $permis = Publics::autorises($x->envois()->where('etat', 'attente')->pluck('email')->all());
        $x->envois()->where('etat', 'attente')->whereNotIn('email', $permis)->update(['etat' => 'exclu']);

        return ['x' => $x, 'b' => $x->bilan(), 'e' => $x->envois()->where('etat', 'attente')->orderBy('updated_at')->orderBy('id')->first(), 'faits' => $x->envois()->where('etat', 'envoye')->latest('sent_at')->latest('id')->take(5)->get(),
            'jour' => CampagneEnvoi::whereHas('campagne', fn ($q) => $q->where('canal', 'whatsapp'))->where('etat', 'envoye')->where('sent_at', '>=', today())->count()];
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

        $wa = $this->etatDiffusion();

        return $this->page('livewire.admin.contacts', ['photos' => Publics::photos($mails->concat([$wa['e']?->email ?? null])), 'g' => $groupe, 'items' => $items, 'message' => $message, 'nb' => collect(Publics::LISTE)->map(fn ($x, $k) => $k === $groupe ? $tous->count() : Publics::groupe($k)->unique('email')->count()),
            'fiches' => Contact::whereIn('email', $mails)->get()->keyBy('email'), 'abos' => NewsletterSubscriber::whereIn('email', $mails)->get()->keyBy('email'),
            'campagnes' => Campagne::with('auteur', 'news')->where('canal', '!=', 'wa_auto')->latest('id')->take(6)->get(), 'vises' => ! $this->redaction ? 0 : ($this->canal() === 'whatsapp' ? Publics::whatsapp((array) ($this->c['publics'] ?? [])) : Publics::personnes((array) ($this->c['publics'] ?? [])))->count(),
            'sansNumero' => $this->redaction && $this->canal() === 'whatsapp' ? Publics::personnes((array) ($this->c['publics'] ?? []))->whereNull('phone')->count() : 0, 'wa' => $wa],
            'Contacts et relances', 'Administration <span class="sep">›</span> Admissions <span class="sep">›</span> Contacts et relances',
            '<button class="btn btn-ghost t-cta me-2" wire:click="$set(\'import\', true)"><i class="fa-solid fa-file-import"></i>Importer</button><button class="btn btn-primary t-cta" wire:click="rediger"><i class="fa-solid fa-paper-plane"></i>Écrire à un groupe</button><button class="btn btn-wa t-cta ms-2" wire:click="redigerWhatsapp"><i class="fa-brands fa-whatsapp"></i>Diffusion WhatsApp</button>');
    }
}
