<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Models\WhatsappModele;
use App\Notifications\Avis;
use App\Support\Whatsapp;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Service officiel WhatsApp Business (Meta), en direct ou par le prestataire 360dialog. 360dialog sert à garder le même numéro
 * dans l'application WhatsApp Business du téléphone. Les clés sont chiffrées en base et ne sont jamais réaffichées.
 */
class WhatsappApi
{
    public const LANGUE = 'fr';

    /** Dernier appel reçu de WhatsApp. */
    public const TEMOIN = 'wa-dernier-appel';

    /** Codes Meta qui bloquent tout : accès, compte, paiement, cadence, modèle. */
    private const BLOQUANTS = [0, 3, 10, 80007, 130429, 131005, 131031, 131037, 131042, 131045, 131048, 131063, 132000, 132001, 132005, 132007, 132012, 132015, 132016, 133010, 190, 200, 368, 4];

    public static function secret(string $nom): ?string
    {
        try {
            return ($v = Setting::get($nom)) ? Crypt::decryptString($v) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function fournisseur(): string
    {
        return Setting::get('wa_fournisseur') === '360dialog' ? '360dialog' : 'meta';
    }

    /** @param array{fournisseur: string, cle: ?string, numero_id: ?string, compte_id: ?string, secret: ?string, plafond: int} $r une clé vide garde l'ancienne */
    public function regler(array $r): void
    {
        Setting::put('wa_fournisseur', $r['fournisseur']);
        Setting::put('wa_numero_id', $r['numero_id'] ?: null);
        Setting::put('wa_compte_id', $r['compte_id'] ?: null);
        Setting::put('wa_plafond', (string) $r['plafond']);
        foreach (['wa_cle' => $r['cle'], 'wa_secret' => $r['secret']] as $nom => $v) {
            if (filled($v)) {
                Setting::put($nom, Crypt::encryptString(trim($v)));
            }
        }
    }

    public function deconnecter(): void
    {
        foreach (['wa_cle', 'wa_secret', 'wa_numero_id', 'wa_compte_id', 'wa_branche'] as $k) {
            Setting::put($k, null);
        }
    }

    /** Meta exige en plus le secret de l'application : sans lui, un message reçu ne peut pas être authentifié. */
    public function connecte(): bool
    {
        return self::secret('wa_cle') && (self::fournisseur() !== 'meta' || (Setting::get('wa_numero_id') && Setting::get('wa_compte_id') && self::secret('wa_secret')));
    }

    public static function plafond(): int
    {
        return max(1, (int) (Setting::get('wa_plafond') ?: 250));
    }

    /** Partie secrète de l'adresse que Meta appelle, créée une fois. */
    public static function jeton(): string
    {
        if (! $j = Setting::get('wa_jeton')) {
            Setting::put('wa_jeton', $j = Str::random(48));
        }

        return $j;
    }

    /** Numéro avec indicatif, chiffres seuls. */
    public static function numero(?string $telephone, ?string $pays = null): ?string
    {
        return ($l = Whatsapp::lien($telephone, $pays)) && preg_match('#wa\.me/(\d{10,15})$#', $l, $m) ? $m[1] : null;
    }

    public static function refuse(?string $numero): bool
    {
        return DB::table('whatsapp_refus')->where('numero', $numero)->exists();
    }

    /** Personnes différentes déjà jointes par un modèle dans les dernières 24 heures. */
    public static function joints24h(): int
    {
        return WhatsappMessage::where('sens', 'envoye')->where('type', 'modele')->where('statut', '!=', 'echec')->where('created_at', '>', now()->subDay())->distinct()->count('numero');
    }

    private function http(): PendingRequest
    {
        abort_unless($this->connecte(), 422, 'WhatsApp n’est pas connecté.');
        $h = Http::acceptJson()->asJson()->connectTimeout(5)->timeout(20)->withoutRedirecting();

        return self::fournisseur() === 'meta' ? $h->baseUrl('https://graph.facebook.com/v25.0')->withToken(self::secret('wa_cle')) : $h->baseUrl('https://waba-v2.360dialog.io')->withHeaders(['D360-API-KEY' => self::secret('wa_cle')]);
    }

    /** Déclare chez Meta l'adresse où arrivent les réponses, puis y relie le compte WhatsApp. @return ?string motif en clair si Meta refuse */
    public function brancher(string $adresse): ?string
    {
        if (self::fournisseur() !== 'meta' || ! $this->connecte()) {
            return 'Connectez d’abord WhatsApp en direct avec Meta.';
        }
        try {
            $r = $this->http()->get('/app', ['fields' => 'id']);
            if (! $r->successful() || ! ctype_digit($id = (string) $r->json('id'))) {
                return $this->motif($r);
            }
            // Ce réglage se fait au nom de l'application : identifiant et clé secrète, jamais dans l'adresse.
            $r = Http::acceptJson()->asJson()->connectTimeout(5)->timeout(40)->withoutRedirecting()->withToken($id.'|'.self::secret('wa_secret'))
                ->post('https://graph.facebook.com/v25.0/'.$id.'/subscriptions', ['object' => 'whatsapp_business_account', 'callback_url' => $adresse, 'verify_token' => self::jeton(), 'fields' => 'messages,message_template_status_update', 'include_values' => true]);
            if (! $r->successful() || ! $r->json('success')) {
                return (int) $r->json('error.code') === 190 || $r->status() === 401 ? 'Meta refuse la clé secrète de l’application. Collez la nouvelle dans le formulaire, puis recommencez.' : $this->motif($r);
            }
            $r = $this->http()->post('/'.Setting::get('wa_compte_id').'/subscribed_apps');
            if (! $r->successful() || ! $r->json('success')) {
                return $this->motif($r);
            }
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return 'Meta n’a pas répondu. Réessayez dans quelques minutes.';
        }
        Setting::put('wa_branche', now()->toDateTimeString());

        return null;
    }

    private function chemin(string $quoi): string
    {
        $meta = self::fournisseur() === 'meta';

        return match ($quoi) {
            'messages' => $meta ? '/'.Setting::get('wa_numero_id').'/messages' : '/messages',
            'modeles' => $meta ? '/'.Setting::get('wa_compte_id').'/message_templates' : '/v1/configs/templates',
        };
    }

    /**
     * Envoie un modèle accepté. Null si la personne a répondu STOP, si le numéro est inutilisable ou si cette relance est déjà partie.
     *
     * @throws WhatsappSuspendu quand aucun autre envoi ne peut réussir
     */
    public function modele(WhatsappModele $m, ?string $telephone, array $valeurs, array $lien = [], ?string $cle = null, ?string $pays = null): ?WhatsappMessage
    {
        $numero = self::numero($telephone, $pays);
        if (! $numero || self::refuse($numero)) {
            return null;
        }
        if (! $this->connecte() || ! $m->pret()) {
            throw new WhatsappSuspendu($this->connecte() ? 'Le modèle « '.$m->titre.' » n’est pas encore accepté par Meta.' : 'WhatsApp n’est pas connecté.');
        }
        $composants = $m->mots() ? [['type' => 'body', 'parameters' => array_map(fn ($k) => ['type' => 'text', 'text' => WhatsappModele::valeur($k, $valeurs[$k] ?? null)], $m->mots())]] : [];

        return $this->envoyer(['numero' => $numero, 'nom' => $valeurs['nom'] ?? null, 'type' => 'modele', 'corps' => $m->texte($valeurs), 'modele_id' => $m->id, 'cle' => $cle] + $lien,
            ['type' => 'template', 'template' => ['name' => $m->nom, 'language' => ['code' => self::LANGUE]] + ($composants ? ['components' => $composants] : [])]);
    }

    /** Relance automatique : rien ne part si elle est éteinte, non acceptée par Meta ou déjà faite. Ne bloque jamais la tâche qui l'appelle. */
    public function automatique(string $usage, ?string $telephone, array $valeurs, string $cle, ?string $pays = null): bool
    {
        $m = WhatsappModele::where('usage', $usage)->where('actif', true)->where('statut', 'approuve')->first();
        if (! $m || ! $this->connecte()) {
            return false;
        }
        try {
            $x = $this->modele($m, $telephone, $valeurs, [], $usage.':'.$cle, $pays);

            return $x && $x->statut !== 'echec';
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Réponse libre, permise 24 h après le dernier message de la personne. */
    public function repondre(string $numero, string $texte, ?int $auteur, ?string $nom = null): ?WhatsappMessage
    {
        return $this->envoyer(['numero' => $numero, 'nom' => $nom, 'corps' => $texte, 'auteur_id' => $auteur], ['type' => 'text', 'text' => ['preview_url' => true, 'body' => $texte]]);
    }

    /** La ligne est écrite avant l'appel : une coupure ne provoque jamais un second envoi. */
    private function envoyer(array $ligne, array $contenu): ?WhatsappMessage
    {
        if (($ligne['cle'] ?? null) && WhatsappMessage::where('cle', $ligne['cle'])->exists()) {
            return null;
        }
        try {
            $x = WhatsappMessage::create($ligne + ['sens' => 'envoye', 'statut' => 'encours']);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return null;
        }
        try {
            $r = $this->http()->post($this->chemin('messages'), ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $ligne['numero']] + $contenu);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            report($e);
            $x->update(['statut' => 'echec', 'erreur' => 'WhatsApp n’a pas répondu. Le message est peut-être parti : vérifiez avant de le renvoyer.']);

            return $x;
        }
        if ($r->successful() && ($id = $r->json('messages.0.id'))) {
            $x->update(['wa_id' => $id, 'statut' => 'envoye']);

            return $x;
        }
        $code = (int) $r->json('error.code');
        $motif = $this->motif($r);
        if ($r->serverError()) {   // on ne sait pas si le message est parti : jamais renvoyé tout seul
            $x->update(['statut' => 'echec', 'erreur' => $motif]);
            throw new WhatsappSuspendu($motif, true);
        }
        if (in_array($code, self::BLOQUANTS, true) || in_array($r->status(), [401, 403, 429], true)) {
            $x->delete();   // rien n'est parti : la personne reste à contacter
            throw new WhatsappSuspendu($motif, in_array($code, [4, 80007, 130429, 131048], true) || $r->status() === 429);
        }
        $x->update(['statut' => 'echec', 'erreur' => $motif]);

        return $x;
    }

    private function motif(Response $r): string
    {
        return $this->enClair((int) $r->json('error.code'), (string) ($r->json('error.error_user_msg') ?: $r->json('error.message') ?: $r->json('meta.developer_message')), $r->status());
    }

    private function enClair(int $code, string $brut, int $http = 0): string
    {
        return match (true) {
            in_array($code, [190, 0], true) && $brut !== '' || in_array($http, [401, 403], true) => 'WhatsApp refuse la clé enregistrée. Vérifiez la connexion.',
            $code === 131042 => 'Le moyen de paiement du compte WhatsApp n’est pas valide.',
            $code === 131026 => 'Ce numéro ne peut pas recevoir le message (pas sur WhatsApp, ou application trop ancienne).',
            $code === 131047 => 'Plus de 24 heures depuis son dernier message : utilisez un modèle accepté.',
            $code === 131049 => 'WhatsApp a retenu ce message : cette personne a déjà reçu trop de promotions.',
            $code === 131050 => 'Cette personne a refusé les messages promotionnels.',
            in_array($code, [130429, 131048, 80007], true) || $http === 429 => 'Limite d’envoi WhatsApp atteinte. Les envois reprendront plus tard.',
            in_array($code, [131031, 368], true) => 'Le compte WhatsApp est restreint par Meta.',
            $code === 132015 || $code === 132016 => 'Meta a suspendu ce modèle, à cause de signalements.',
            $code === 132001 => 'Ce modèle n’existe pas chez Meta.',
            default => Str::limit('WhatsApp a répondu : '.($brut ?: 'erreur '.($code ?: $http)), 400),
        };
    }

    /** Demande à Meta d'accepter ce modèle. @return ?string motif si la demande est refusée */
    public function soumettre(WhatsappModele $m): ?string
    {
        $corps = ['type' => 'BODY', 'text' => $m->corpsMeta()] + ($m->mots() ? ['example' => ['body_text' => [array_map(fn ($k) => WhatsappModele::EXEMPLES[$k], $m->mots())]]] : []);
        try {
            $r = $this->http()->post($this->chemin('modeles'), ['name' => $m->nom, 'category' => $m->categorie, 'language' => self::LANGUE, 'components' => [$corps]]);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return 'WhatsApp n’a pas répondu. Réessayez dans quelques minutes.';
        }
        if (! $r->successful()) {
            return $this->motif($r);
        }
        $m->update(['statut' => self::statutModele((string) $r->json('status')), 'motif' => null]);

        return null;
    }

    private static function statutModele(string $s): string
    {
        return match (strtoupper($s)) {
            'APPROVED' => 'approuve', 'REJECTED', 'DISABLED' => 'refuse', 'PAUSED' => 'pause', default => 'attente',
        };
    }

    /** Relit l'état des modèles. @return ?string erreur en clair */
    public function synchroniser(): ?string
    {
        try {
            $r = $this->http()->get($this->chemin('modeles'), ['limit' => 200]);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return 'WhatsApp n’a pas répondu. Réessayez dans quelques minutes.';
        }
        if (! $r->successful()) {
            return $this->motif($r);
        }
        foreach ((array) ($r->json('data') ?? $r->json('waba_templates')) as $t) {
            if (($t['language'] ?? '') === self::LANGUE) {
                WhatsappModele::where('nom', $t['name'] ?? '')->update(['statut' => self::statutModele((string) ($t['status'] ?? '')), 'motif' => ($x = $t['rejected_reason'] ?? null) && $x !== 'NONE' ? Str::limit((string) $x, 400) : null]
                    + (isset(WhatsappModele::CATEGORIES[$t['category'] ?? '']) ? ['categorie' => $t['category']] : []));
            }
        }

        return null;
    }

    /** Événements envoyés par WhatsApp : messages reçus, accusés, décisions sur les modèles. */
    public function recevoir(array $corps): void
    {
        foreach ((array) ($corps['entry'] ?? []) as $entree) {
            foreach ((array) ($entree['changes'] ?? []) as $c) {
                $v = (array) ($c['value'] ?? []);
                if (($c['field'] ?? '') === 'message_template_status_update') {
                    ($v['message_template_language'] ?? '') === self::LANGUE && WhatsappModele::where('nom', $v['message_template_name'] ?? '')->update(['statut' => self::statutModele((string) ($v['event'] ?? '')), 'motif' => ($x = $v['reason'] ?? null) && $x !== 'NONE' ? Str::limit((string) $x, 400) : null]);

                    continue;
                }
                // Un compte peut porter plusieurs numéros : seul celui de l'EVC est traité.
                $id = $v['metadata']['phone_number_id'] ?? null;
                if (self::fournisseur() === 'meta' && $id && $id !== Setting::get('wa_numero_id')) {
                    continue;
                }
                $noms = collect((array) ($v['contacts'] ?? []))->mapWithKeys(fn ($x) => [$x['wa_id'] ?? '' => $x['profile']['name'] ?? null]);
                foreach ((array) ($v['messages'] ?? []) as $m) {
                    $this->messageRecu($m, $noms->get($m['from'] ?? ''));
                }
                foreach ((array) ($v['message_echoes'] ?? []) as $m) {   // réponse écrite depuis le téléphone
                    $this->copie($m);
                }
                foreach ((array) ($v['statuses'] ?? []) as $s) {
                    $this->accuse($s);
                }
            }
        }
    }

    private static function contenu(array $m): array
    {
        $type = $m['type'] ?? '';
        $texte = match ($type) {
            'text' => $m['text']['body'] ?? '', 'button' => $m['button']['text'] ?? '', 'reaction' => $m['reaction']['emoji'] ?? '',
            'interactive' => $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '',
            default => trim('['.(['image' => 'Image', 'audio' => 'Message vocal', 'video' => 'Vidéo', 'document' => 'Document', 'sticker' => 'Autocollant', 'location' => 'Position', 'contacts' => 'Contact'][$type] ?? 'Message non pris en charge').', à ouvrir dans WhatsApp] '.($m[$type]['caption'] ?? '')),
        };

        return [in_array($type, ['text', 'button', 'interactive'], true) ? 'texte' : 'autre', mb_substr((string) $texte, 0, 5000)];
    }

    private static function date(array $m): Carbon
    {
        $d = Carbon::createFromTimestamp((int) ($m['timestamp'] ?? time()), config('app.timezone'));

        return $d->isFuture() ? now() : $d;
    }

    private function messageRecu(array $m, ?string $nom): void
    {
        $numero = preg_replace('/\D/', '', (string) ($m['from'] ?? ''));
        if (! $numero || empty($m['id']) || WhatsappMessage::where('wa_id', $m['id'])->exists()) {
            return;   // WhatsApp peut répéter un même événement
        }
        [$type, $texte] = self::contenu($m);
        $connu = WhatsappMessage::where('numero', $numero)->whereNotNull('nom')->latest('id')->value('nom');
        try {
            $x = WhatsappMessage::create(['numero' => $numero, 'nom' => $connu ?: ($nom ? Str::limit($nom, 180) : null), 'sens' => 'recu', 'type' => $type, 'corps' => $texte, 'wa_id' => $m['id'], 'statut' => 'recu']);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return;
        }
        $x->forceFill(['created_at' => self::date($m)])->save();

        if ($type === 'texte' && preg_match('/^\W*(stop|arr[eê]t(er|ez)?|d[eé]sinscri\w*|unsubscribe)\W*$/iu', $texte)) {
            self::stop($numero);
        } elseif (WhatsappMessage::where('numero', $numero)->where('sens', 'recu')->where('created_at', '>', now()->subHours(6))->count() === 1) {
            // Une seule alerte par échange : la suite se lit dans la page.
            foreach (User::permission('admin.messages')->get() as $u) {
                rescue(fn () => $u->notify(new Avis('Message WhatsApp de '.($x->nom ?: '+'.$numero), Str::limit($texte, 140), route('admin.whatsapp', ['onglet' => 'conversations', 'n' => $numero]), 'fa-comment-dots', 'ok')));
            }
        }
    }

    private function copie(array $m): void
    {
        $numero = preg_replace('/\D/', '', (string) ($m['to'] ?? ''));
        if ($numero && ! empty($m['id']) && ! WhatsappMessage::where('wa_id', $m['id'])->exists()) {
            [$type, $texte] = self::contenu($m);
            rescue(fn () => WhatsappMessage::create(['numero' => $numero, 'nom' => WhatsappMessage::where('numero', $numero)->whereNotNull('nom')->latest('id')->value('nom'), 'sens' => 'envoye', 'type' => $type, 'corps' => $texte, 'wa_id' => $m['id'], 'statut' => 'envoye'])
                ->forceFill(['created_at' => self::date($m)])->save());
        }
    }

    /** L'état ne recule jamais : « lu » peut arriver avant « livré ». */
    private function accuse(array $s): void
    {
        $etat = ['sent' => 'envoye', 'delivered' => 'livre', 'read' => 'lu', 'failed' => 'echec'][$s['status'] ?? ''] ?? null;
        if (! $etat || empty($s['id'])) {
            return;
        }
        $avant = ['envoye' => ['encours'], 'livre' => ['encours', 'envoye'], 'lu' => ['encours', 'envoye', 'livre'], 'echec' => ['encours', 'envoye']][$etat];
        $e = $s['errors'][0] ?? [];
        $n = WhatsappMessage::where('wa_id', $s['id'])->whereIn('statut', $avant)->update(['statut' => $etat, 'erreur' => $etat === 'echec' ? $this->enClair((int) ($e['code'] ?? 0), (string) ($e['error_data']['details'] ?? $e['title'] ?? 'motif inconnu')) : null]);
        if ($n && $etat === 'echec' && (int) ($e['code'] ?? 0) === 131050) {
            self::stop((string) WhatsappMessage::where('wa_id', $s['id'])->value('numero'));
        }
    }

    public static function stop(string $numero): void
    {
        DB::table('whatsapp_refus')->insertOrIgnore(['numero' => $numero, 'created_at' => now()]);
    }

    public static function reprendre(string $numero): void
    {
        DB::table('whatsapp_refus')->where('numero', $numero)->delete();
    }

    /** Vérifie que l'appel vient bien de WhatsApp : adresse secrète, et signature de l'application avec Meta en direct. */
    public static function authentique(string $jeton, string $corps, ?string $signature): bool
    {
        $attendu = Setting::get('wa_jeton');
        if (! $attendu || ! hash_equals($attendu, $jeton)) {
            return false;
        }
        if (self::fournisseur() !== 'meta') {
            return true;
        }
        $secret = self::secret('wa_secret');

        return $secret && hash_equals('sha256='.hash_hmac('sha256', $corps, $secret), (string) $signature);
    }
}
