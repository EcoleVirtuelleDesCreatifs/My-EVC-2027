<?php

namespace App\Livewire\Admin;

use App\Console\Commands\WhatsappDiffusions;
use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\Campagne;
use App\Models\Setting;
use App\Models\WhatsappMessage;
use App\Models\WhatsappModele;
use App\Services\WhatsappApi;
use App\Services\WhatsappSuspendu;
use App\Support\Publics;
use App\Support\TarifsWhatsapp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;

/** Messagerie WhatsApp officielle : diffusions programmées puis validées, conversations, modèles, relances automatiques, connexion. */
class WhatsappCentre extends Page
{
    public const ONGLETS = ['diffusions' => 'Diffusions', 'conversations' => 'Conversations', 'modeles' => 'Modèles de message', 'automatique' => 'Relances automatiques', 'connexion' => 'Connexion'];

    #[Url(except: 'diffusions')]
    public string $onglet = 'diffusions';

    /** Conversation ouverte. */
    #[Url(except: '')]
    public string $n = '';

    public string $q = '';

    public string $reponse = '';

    public string $modeleReponse = '';

    /** Fenêtre ouverte : null | diffusion | valider | modele | essai */
    public ?string $fenetre = null;

    public array $d = [];

    public array $m = [];

    public array $c = [];

    public ?int $cible = null;

    public string $essai = '';

    private function autoriser(string $droit = 'admin.messages'): void
    {
        abort_unless(auth()->user()->can('admin.messages') && auth()->user()->can($droit), 403);
    }

    public function mount(): void
    {
        $this->autoriser();
        $this->chargerConnexion();
    }

    public function aller(string $onglet): void
    {
        $this->onglet = isset(self::ONGLETS[$onglet]) ? $onglet : 'diffusions';
        $this->closeModal();
    }

    public function closeModal(): void
    {
        $this->reset('fenetre', 'cible', 'essai', 'd', 'm');
        $this->resetErrorBag();
    }

    /* ---------- Diffusions ---------- */

    public function programmer(): void
    {
        $this->autoriser();
        $this->aller('diffusions');
        $quand = now()->addDay()->setTime(10, 0);
        $this->d = ['publics' => ['candidats'], 'modele' => (string) WhatsappModele::whereNull('usage')->orderByRaw("statut = 'approuve' desc")->orderByDesc('id')->value('id'), 'nom' => 'Nouvelle rentrée '.now()->addMonth()->year, 'jour' => $quand->format('Y-m-d'), 'heure' => $quand->format('H:i')];
        $this->fenetre = 'diffusion';
    }

    public function enregistrerDiffusion(): void
    {
        $this->autoriser();
        $this->validate(['d.publics' => 'required|array|min:1', 'd.publics.*' => 'in:'.implode(',', array_keys(Publics::LISTE)), 'd.modele' => 'required|integer', 'd.nom' => 'required|string|max:150', 'd.jour' => 'required|date_format:Y-m-d', 'd.heure' => 'required|date_format:H:i'],
            ['d.publics.required' => 'Choisissez au moins un groupe.', 'd.modele.*' => 'Choisissez un modèle de message.', 'd.jour.*' => 'Choisissez une date.', 'd.heure.*' => 'Choisissez une heure.'], ['d.nom' => 'nom']);
        $modele = WhatsappModele::whereNull('usage')->findOrFail($this->d['modele']);
        $quand = Carbon::createFromFormat('Y-m-d H:i', $this->d['jour'].' '.$this->d['heure'], 'Africa/Abidjan')->setTimezone(config('app.timezone'));
        if ($quand->isPast()) {
            $this->addError('d.jour', 'Cette date est déjà passée.');
        }
        if ($this->d['heure'] < '08:00' || $this->d['heure'] >= '20:00') {
            $this->addError('d.heure', 'Choisissez une heure entre 8 h et 20 h.');
        }
        $qui = Publics::whatsapp($this->d['publics']);
        if ($qui->isEmpty()) {
            $this->addError('d.publics', 'Personne avec un numéro WhatsApp dans ce choix.');
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        $x = Campagne::create(['canal' => 'wa_auto', 'created_by' => auth()->id(), 'sujet' => trim($this->d['nom']), 'message' => $modele->corps, 'modele_id' => $modele->id, 'publics' => array_values($this->d['publics']), 'programmee_le' => $quand]);
        $nb = $x->destinataires($qui);
        AuditLog::record('Diffusion WhatsApp programmée', $x->sujet.' — '.$nb.' personne(s)');
        $this->closeModal();
        $this->toast('Diffusion programmée pour '.$nb.' personne'.($nb > 1 ? 's' : '').'. Il reste à la valider.');
    }

    private function diffusion(int $id): Campagne
    {
        $this->autoriser();

        return Campagne::where('canal', 'wa_auto')->with('modele')->findOrFail($id);
    }

    public function demanderValidation(int $id): void
    {
        $this->cible = $this->diffusion($id)->id;
        $this->fenetre = 'valider';
    }

    /** Pourquoi cette diffusion ne peut pas encore partir. Null si tout est prêt. */
    private function obstacle(Campagne $x): ?string
    {
        return match (true) {
            ! app(WhatsappApi::class)->connecte() => 'Le numéro WhatsApp de l’EVC n’est pas encore connecté (onglet Connexion).',
            ! $x->modele => 'Le modèle de message a été supprimé. Supprimez cette diffusion et refaites-la.',
            ! $x->modele->pret() => 'Meta n’a pas encore accepté le modèle « '.$x->modele->titre.' » (onglet Modèles de message).',
            default => null,
        };
    }

    public function valider(): void
    {
        $x = $this->diffusion((int) $this->cible);
        if ($o = $this->obstacle($x)) {
            $this->addError('valider', $o);

            return;
        }
        if (! $x->validee_le) {
            $x->update(['validee_le' => now(), 'validee_par' => auth()->id()]);
            AuditLog::record('Diffusion WhatsApp validée', $x->sujet);
        }
        $this->closeModal();
        $this->toast($x->programmee_le->isPast() ? 'Diffusion validée. Les messages partent maintenant.' : 'Diffusion validée. Elle partira le '.$x->programmee_le->translatedFormat('j F à H\hi').'.');
    }

    public function basculer(int $id): void
    {
        $x = $this->diffusion($id);
        $x->update(['stopped_at' => $x->stopped_at ? null : now(), 'arret_motif' => null]);
        AuditLog::record($x->stopped_at ? 'Diffusion WhatsApp arrêtée' : 'Diffusion WhatsApp reprise', $x->sujet);
        $this->toast($x->stopped_at ? 'Envoi arrêté.' : 'Envoi repris.');
    }

    public function supprimerDiffusion(int $id): void
    {
        $x = $this->diffusion($id);
        if ($x->validee_le || WhatsappMessage::where('campagne_id', $x->id)->exists()) {
            $this->toast('Une diffusion validée ne se supprime pas. Vous pouvez l’arrêter.', 'warn');

            return;
        }
        AuditLog::record('Diffusion WhatsApp supprimée', $x->sujet);
        $x->delete();
        $this->toast('Diffusion supprimée.');
    }

    /* ---------- Conversations ---------- */

    public function ouvrir(string $numero): void
    {
        $this->autoriser();
        $this->n = preg_replace('/\D/', '', $numero);
        $this->reset('reponse', 'modeleReponse');
        $this->resetErrorBag();
    }

    public function repondre(WhatsappApi $wa): void
    {
        $this->autoriser();
        $this->validate(['reponse' => 'required|string|max:4000'], ['reponse.required' => 'Écrivez votre réponse.']);
        if (! $wa->connecte() || ! WhatsappMessage::fenetre($this->n)) {
            $this->addError('reponse', $wa->connecte() ? 'Plus de 24 heures depuis son dernier message : envoyez un modèle accepté.' : 'WhatsApp n’est pas connecté.');

            return;
        }
        try {
            $x = $wa->repondre($this->n, trim($this->reponse), auth()->id(), $this->nomConnu());
        } catch (WhatsappSuspendu $e) {
            $this->addError('reponse', $e->getMessage());

            return;
        }
        $this->reponse = '';
        $x?->statut === 'echec' && $this->toast($x->erreur, 'warn');
    }

    private function nomConnu(): ?string
    {
        return WhatsappMessage::where('numero', $this->n)->whereNotNull('nom')->latest('id')->value('nom');
    }

    /** Relancer une conversation fermée depuis plus de 24 h, avec un modèle accepté. */
    public function envoyerModele(WhatsappApi $wa): void
    {
        $this->autoriser();
        abort_unless(WhatsappMessage::where('numero', $this->n)->exists(), 404);
        $m = WhatsappModele::whereNull('usage')->where('statut', 'approuve')->find((int) $this->modeleReponse);
        if (! $m) {
            $this->addError('modeleReponse', 'Choisissez un modèle accepté.');

            return;
        }
        try {
            $x = $wa->modele($m, '+'.$this->n, ['nom' => $this->nomConnu()], ['auteur_id' => auth()->id()]);
        } catch (WhatsappSuspendu $e) {
            $this->addError('modeleReponse', $e->getMessage());

            return;
        }
        $this->modeleReponse = '';
        $this->toast(! $x ? 'Cette personne ne veut plus recevoir de messages.' : ($x->statut === 'echec' ? $x->erreur : 'Message envoyé.'), ! $x || $x->statut === 'echec' ? 'warn' : 'ok');
    }

    public function basculerStop(): void
    {
        $this->autoriser();
        abort_unless(WhatsappMessage::where('numero', $this->n)->exists(), 404);
        $stop = WhatsappApi::refuse($this->n);
        $stop ? WhatsappApi::reprendre($this->n) : WhatsappApi::stop($this->n);
        AuditLog::record($stop ? 'WhatsApp : relances de nouveau permises' : 'WhatsApp : ne plus relancer', '+'.$this->n);
        $this->toast($stop ? 'Cette personne peut de nouveau être relancée.' : 'Cette personne ne sera plus relancée sur WhatsApp.');
    }

    /* ---------- Modèles et relances automatiques ---------- */

    public function modifierModele(?int $id = null): void
    {
        $this->autoriser();
        $this->closeModal();
        $x = $id ? WhatsappModele::findOrFail($id) : null;
        $this->cible = $x?->id;
        $this->m = ['titre' => $x?->titre ?? '', 'categorie' => $x?->categorie ?? 'MARKETING', 'corps' => $x?->corps ?? "Bonjour {nom},\n\n\n\nPour ne plus recevoir nos messages, répondez STOP."];
        $this->fenetre = 'modele';
    }

    public function enregistrerModele(): void
    {
        $this->autoriser();
        $x = $this->cible ? WhatsappModele::findOrFail($this->cible) : new WhatsappModele;
        $this->validate(['m.titre' => 'required|string|max:120', 'm.categorie' => 'required|in:MARKETING,UTILITY', 'm.corps' => 'required|string|min:20|max:900'], [], ['m.titre' => 'nom', 'm.categorie' => 'type', 'm.corps' => 'message']);
        $corps = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $this->m['corps'])));
        $essai = (clone $x)->forceFill(['corps' => $corps]);
        if ($faux = array_diff($essai->mots(), $x->permis())) {
            $this->addError('m.corps', '{'.implode('}, {', $faux).'} n’est pas disponible ici. Mots possibles : {'.implode('}, {', $x->permis()).'}.');
        } elseif (preg_match('/^\s*\{|\}\W*$/u', $corps)) {
            $this->addError('m.corps', 'Meta refuse un message qui commence ou finit par un mot entre accolades. Ajoutez du texte autour.');
        } elseif ($this->m['categorie'] === 'MARKETING' && ! preg_match('/\bSTOP\b/u', $corps)) {
            $this->addError('m.corps', 'Un message de promotion doit dire comment ne plus en recevoir. Ajoutez : « Pour ne plus recevoir nos messages, répondez STOP. »');
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        $change = $x->corps !== $corps || $x->categorie !== $this->m['categorie'];
        if ($x->exists && $change && Campagne::where('modele_id', $x->id)->whereNotNull('validee_le')->whereNull('stopped_at')->whereHas('envois', fn ($q) => $q->where('etat', 'attente'))->exists()) {
            $this->addError('m.corps', 'Une diffusion validée utilise ce modèle. Arrêtez-la d’abord, ou créez un nouveau modèle.');

            return;
        }
        $x->fill(['titre' => trim($this->m['titre']), 'categorie' => $this->m['categorie'], 'corps' => $corps]);
        if (! $x->exists || ($change && $x->statut !== 'brouillon')) {   // un texte changé repart chez Meta sous un nouveau nom
            $base = \Illuminate\Support\Str::limit(preg_replace('/_v\d+$/', '', $x->nom ?: 'evc_'.\Illuminate\Support\Str::slug($this->m['titre'], '_')), 80, '');
            for ($i = 2, $nom = $base; $nom === $x->nom || WhatsappModele::where('nom', $nom)->exists(); $i++) {
                $nom = $base.'_v'.$i;
            }
            $x->fill(['nom' => $nom, 'statut' => 'brouillon', 'motif' => null]);
        }
        $x->save();
        AuditLog::record('Modèle WhatsApp enregistré', $x->titre);
        $this->closeModal();
        $this->toast($x->statut === 'brouillon' ? 'Modèle enregistré. Il reste à le soumettre à Meta.' : 'Modèle enregistré.');
    }

    public function soumettre(int $id, WhatsappApi $wa): void
    {
        $this->autoriser();
        $x = WhatsappModele::findOrFail($id);
        if (! $wa->connecte()) {
            $this->toast('Connectez d’abord le numéro WhatsApp de l’EVC.', 'warn');

            return;
        }
        if (! in_array($x->statut, ['brouillon', 'refuse'], true)) {
            return;
        }
        if ($e = $wa->soumettre($x)) {
            $x->update(['motif' => $e]);
            $this->toast($e, 'warn');

            return;
        }
        AuditLog::record('Modèle WhatsApp soumis à Meta', $x->titre);
        $this->toast($x->fresh()->pret() ? 'Modèle accepté par Meta.' : 'Modèle envoyé à Meta. La réponse s’affichera ici.');
    }

    public function actualiserModeles(WhatsappApi $wa): void
    {
        $this->autoriser();
        $e = $wa->connecte() ? $wa->synchroniser() : 'Connectez d’abord le numéro WhatsApp de l’EVC.';
        $this->toast($e ?: 'États mis à jour.', $e ? 'warn' : 'ok');
    }

    public function ouvrirEssai(int $id): void
    {
        $this->autoriser();
        $this->closeModal();
        $this->cible = WhatsappModele::where('statut', 'approuve')->findOrFail($id)->id;
        $this->essai = (string) auth()->user()->phone;
        $this->fenetre = 'essai';
    }

    public function envoyerEssai(WhatsappApi $wa): void
    {
        $this->autoriser();
        $m = WhatsappModele::where('statut', 'approuve')->findOrFail($this->cible);
        if (! WhatsappApi::numero($this->essai)) {
            $this->addError('essai', 'Écrivez un numéro complet, avec l’indicatif (+225…).');

            return;
        }
        try {
            $x = $wa->modele($m, $this->essai, ['nom' => auth()->user()->name] + WhatsappModele::EXEMPLES, ['auteur_id' => auth()->id()]);
        } catch (WhatsappSuspendu $e) {
            $this->addError('essai', $e->getMessage());

            return;
        }
        if (! $x || $x->statut === 'echec') {
            $this->addError('essai', $x?->erreur ?? 'Ce numéro a répondu STOP.');

            return;
        }
        $this->closeModal();
        $this->toast('Essai envoyé.');
    }

    public function basculerAuto(int $id): void
    {
        $this->autoriser();
        $x = WhatsappModele::whereNotNull('usage')->findOrFail($id);
        if (! $x->actif && (! $x->pret() || ! app(WhatsappApi::class)->connecte())) {
            $this->toast('Cette relance pourra être allumée quand le numéro sera connecté et le modèle accepté par Meta.', 'warn');

            return;
        }
        $x->update(['actif' => ! $x->actif]);
        AuditLog::record('Relance WhatsApp automatique '.($x->actif ? 'allumée' : 'éteinte'), $x->titre);
        $this->toast($x->actif ? 'Relance automatique allumée.' : 'Relance automatique éteinte.');
    }

    /* ---------- Connexion ---------- */

    private function chargerConnexion(): void
    {
        $this->c = ['fournisseur' => WhatsappApi::fournisseur(), 'cle' => '', 'numero_id' => (string) Setting::get('wa_numero_id'), 'compte_id' => (string) Setting::get('wa_compte_id'), 'secret' => '', 'plafond' => WhatsappApi::plafond()];
    }

    public function connecter(WhatsappApi $wa): void
    {
        $this->autoriser('admin.parametres');
        $meta = ($this->c['fournisseur'] ?? '') === 'meta';
        $change = ($this->c['fournisseur'] ?? '') !== WhatsappApi::fournisseur();
        $cle = fn ($nom) => $change || ! WhatsappApi::secret($nom) ? 'required' : 'nullable';
        $this->validate(['c.fournisseur' => 'required|in:meta,360dialog', 'c.cle' => [$cle('wa_cle'), 'string', 'max:1000', 'regex:/^\S+$/'], 'c.plafond' => 'required|integer|min:1|max:100000']
            + ($meta ? ['c.numero_id' => 'required|digits_between:5,30', 'c.compte_id' => 'required|digits_between:5,30', 'c.secret' => [$cle('wa_secret'), 'string', 'max:200', 'regex:/^\S+$/']] : []),
            ['c.*.required' => 'Ce champ est nécessaire.', 'c.*.regex' => 'La clé ne doit pas contenir d’espace.', 'c.*.digits_between' => 'Seulement des chiffres.'], ['c.plafond' => 'limite']);
        $wa->regler(['fournisseur' => $this->c['fournisseur'], 'cle' => $this->c['cle'], 'numero_id' => $meta ? $this->c['numero_id'] : null, 'compte_id' => $meta ? $this->c['compte_id'] : null, 'secret' => $meta ? $this->c['secret'] : null, 'plafond' => (int) $this->c['plafond']]);
        Cache::forget(WhatsappDiffusions::PAUSE);
        $e = $wa->synchroniser();   // simple lecture : confirme que la clé fonctionne
        AuditLog::record('Connexion WhatsApp enregistrée', $this->c['fournisseur']);
        $this->chargerConnexion();
        $e ? $this->addError('c.cle', $e) : $this->toast('WhatsApp est connecté.');
    }

    /** Règle la réception des réponses directement chez Meta : rien à copier. */
    public function brancher(WhatsappApi $wa): void
    {
        $this->autoriser('admin.parametres');
        if ($e = $wa->brancher(url('/myevc/webhooks/whatsapp/'.WhatsappApi::jeton()))) {
            $this->addError('brancher', $e);

            return;
        }
        AuditLog::record('Réception des réponses WhatsApp activée', '');
        $this->toast('Réception des réponses activée chez Meta.');
    }

    public function deconnecter(WhatsappApi $wa): void
    {
        $this->autoriser('admin.parametres');
        $wa->deconnecter();
        AuditLog::record('Connexion WhatsApp supprimée', '');
        $this->chargerConnexion();
        $this->toast('WhatsApp est déconnecté. Plus aucun message ne part.');
    }

    public function render()
    {
        $this->autoriser();
        $wa = app(WhatsappApi::class);
        $onglet = isset(self::ONGLETS[$this->onglet]) ? $this->onglet : 'diffusions';
        $v = ['o' => $onglet, 'connecte' => $wa->connecte(), 'modeles' => WhatsappModele::orderBy('usage')->orderBy('id')->get(), 'nonLus' => WhatsappMessage::nonLus(), 'reglages' => auth()->user()->can('admin.parametres')];

        if ($onglet === 'diffusions') {
            $v['diffusions'] = Campagne::where('canal', 'wa_auto')->with('modele', 'auteur')->latest('id')->take(30)->get();
            $v['pause'] = Cache::get(WhatsappDiffusions::PAUSE);
            $v['vises'] = $this->fenetre === 'diffusion' ? Publics::whatsapp((array) ($this->d['publics'] ?? [])) : collect();
            $v['nb'] = $this->fenetre === 'diffusion' ? collect(Publics::LISTE)->map(fn ($x, $k) => Publics::whatsapp([$k])->count()) : collect();
            $choisi = $this->fenetre === 'diffusion' ? $v['modeles']->firstWhere('id', (int) ($this->d['modele'] ?? 0)) : null;
            $v['choisi'] = $choisi;
            $v['cout'] = $choisi ? TarifsWhatsapp::fcfa($v['vises']->map(fn ($p) => WhatsappApi::numero($p['phone'])), $choisi->categorie) : 0;
            if ($this->fenetre === 'valider' && ($x = Campagne::where('canal', 'wa_auto')->with('modele')->find($this->cible))) {
                $tel = $x->envois()->where('etat', 'attente')->pluck('phone')->map(fn ($p) => WhatsappApi::numero($p));
                $v += ['aValider' => $x, 'obstacle' => $this->obstacle($x), 'nbValider' => $tel->count(), 'coutValider' => $x->modele ? TarifsWhatsapp::fcfa($tel, $x->modele->categorie) : 0, 'premier' => $x->envois()->where('etat', 'attente')->orderBy('id')->value('name')];
            }
        }
        if ($onglet === 'conversations') {
            $mot = trim($this->q);
            $ids = WhatsappMessage::selectRaw('max(id) as id')->when($mot !== '', fn ($q) => $q->where(fn ($w) => $w->where('nom', 'like', '%'.$mot.'%')->orWhere('numero', 'like', '%'.(preg_replace('/\D/', '', $mot) ?: '#').'%')))
                // Une diffusion sans réponse n'encombre pas la liste.
                ->whereIn('numero', WhatsappMessage::where('sens', 'recu')->select('numero'))->groupBy('numero')->pluck('id');
            $v['fils'] = WhatsappMessage::whereIn('id', $ids)->latest('created_at')->latest('id')->take(60)->get();
            $v['aLire'] = WhatsappMessage::where('sens', 'recu')->whereNull('lu_le')->whereIn('numero', $v['fils']->pluck('numero'))->selectRaw('numero, count(*) as n')->groupBy('numero')->pluck('n', 'numero');
            if ($this->n !== '') {
                WhatsappMessage::where('numero', $this->n)->where('sens', 'recu')->whereNull('lu_le')->update(['lu_le' => now()]);
                $v['fil'] = WhatsappMessage::where('numero', $this->n)->with('auteur')->latest('created_at')->latest('id')->take(100)->get()->reverse()->values();
                $v += ['fin' => WhatsappMessage::fenetre($this->n), 'stop' => WhatsappApi::refuse($this->n), 'nomFil' => $this->nomConnu()];
            }
        }
        if ($onglet === 'connexion') {
            $v += ['adresse' => $v['reglages'] ? url('/myevc/webhooks/whatsapp/'.WhatsappApi::jeton()) : null, 'jeton' => $v['reglages'] ? WhatsappApi::jeton() : null, 'joints' => WhatsappApi::joints24h(), 'branche' => Setting::get('wa_branche'), 'temoin' => Cache::get(WhatsappApi::TEMOIN)];
        }

        return $this->page('livewire.admin.whatsapp', $v, 'WhatsApp', 'Administration <span class="sep">›</span> Admissions <span class="sep">›</span> WhatsApp',
            '<button class="btn btn-wa t-cta" wire:click="programmer"><i class="fa-solid fa-calendar-plus"></i>Programmer une diffusion</button>');
    }
}
