<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\OnlinePayment;
use App\Models\PaymentSchedule;
use App\Models\Resource;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Notifications\Avis;
use App\Support\CommandePapier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Paiement en ligne des livres et des tranches de formation, premier versement exclu : ouvre la page XPaye, puis enregistre l'achat ou le versement.
 * Rien n'est validé sur la foi du navigateur ou du webhook : le paiement est toujours relu chez XPaye.
 */
class OnlinePaymentService
{
    public function __construct(private XpayeClient $client) {}

    /** En mode test, seul l'étudiant d'essai désigné voit le paiement en ligne. */
    public function disponiblePour(?Student $student): bool
    {
        return $student && $this->client->configured()
            && ($this->client->live() || ($student->matricule && $student->matricule === Setting::get('xpaye_matricule_test')));
    }

    /** Vente aux personnes sans compte : jamais en mode test, qui n'enregistre rien. */
    public function disponiblePublic(): bool
    {
        return $this->client->configured() && $this->client->live();
    }

    /** Taux des frais XPaye ajoutés au prix, en pourcentage ; 0 = l'école les prend à sa charge. */
    public static function taux(): float
    {
        return min(20.0, max(0.0, (float) Setting::get('xpaye_frais', '5')));
    }

    /**
     * Total à payer pour que l'école reçoive au moins le prix prévu une fois les frais retenus.
     * XPaye prélève son pourcentage sur le total : 5 500 FCFA à 5 % donnent 5 790 FCFA. Arrondi à 5 FCFA.
     */
    public static function total(int $prix): int
    {
        $taux = (int) round(self::taux() * 100);   // centièmes de pourcent : calcul en entiers
        if ($prix < 1 || $taux === 0) {
            return $prix;
        }
        $total = intdiv(intdiv($prix * 10000, 10000 - $taux), 5) * 5;
        while ($total - (int) ceil($total * $taux / 10000) < $prix) {
            $total += 5;
        }

        return $total;
    }

    /** Le montant est toujours calculé à partir du prix fixé par l'administration ; l'étudiant ne le choisit pas. */
    public function payerLivre(Student $student, Resource $livre, ?array $papier = null): string
    {
        if ($papier !== null) {
            [$objet, $livraison] = CommandePapier::preparer($livre, $papier, false);

            return $this->ouvrir($student, $objet, 'Livre EVC imprimé '.$livre->title, ['delivery' => $livraison]);
        }
        if ($student->aAchete($livre->id)) {
            throw ValidationException::withMessages(['achat' => 'Vous avez déjà acheté ce livre.']);
        }
        if ($student->purchases()->where('resource_id', $livre->id)->where('support', 'numerique')->where('status', 'en_attente')->exists()) {
            throw ValidationException::withMessages(['achat' => 'Votre paiement est déjà en cours de vérification.']);
        }

        abort_unless($livre->numerique(), 404);

        return $this->ouvrir($student, ['kind' => 'livre', 'resource_id' => $livre->id, 'support' => 'numerique', 'price' => $livre->prix()], 'Livre EVC '.$livre->title);
    }

    /** Achat sans compte, depuis la page publique du livre. Le prix public vient toujours de l'administration. */
    public function payerLivrePublic(Resource $livre, string $nom, string $email, ?array $papier = null): string
    {
        abort_unless($livre->partageable() && ($papier !== null || $livre->numerique()), 404);
        [$objet, $livraison] = $papier !== null ? CommandePapier::preparer($livre, $papier, true)
            : [['kind' => 'livre', 'resource_id' => $livre->id, 'support' => 'numerique', 'price' => $livre->prix('numerique', true)], null];
        // Jamais de reprise d'une commande par simple e-mail : son adresse privée donne accès au livre.
        if (OnlinePayment::where(['buyer_email' => $email, 'resource_id' => $livre->id, 'status' => 'en_cours'])->where('expires_at', '>', now())->exists()) {
            throw ValidationException::withMessages(['xpaye' => 'Un paiement attend déjà votre validation sur votre téléphone. Ne payez pas une seconde fois ; sinon, réessayez dans quelques minutes.']);
        }

        return $this->ouvrir(null, $objet, 'Livre EVC '.($papier !== null ? 'imprimé ' : '').$livre->title,
            ['buyer_name' => $nom, 'buyer_email' => $email, 'buyer_token' => str()->random(40), 'delivery' => $livraison]);
    }

    /**
     * Échéance payable en ligne : la prochaine non soldée, une fois le premier versement enregistré par l'administration.
     * Le montant est ce qui reste dû sur cette échéance, pénalité de retard comprise ; l'étudiant ne le choisit pas.
     */
    public function tranche(Student $student): ?PaymentSchedule
    {
        return $student->payments->isNotEmpty() && $student->balance() > 0 ? $student->nextSchedule() : null;
    }

    public function payerTranche(Student $student): string
    {
        $student->refreshAllocation();
        $e = $this->tranche($student);
        if (! $e) {
            throw ValidationException::withMessages(['xpaye' => $student->balance() ? 'Le premier versement se règle auprès de l’EVC. Les tranches suivantes se paient ici.' : 'Votre formation est déjà soldée.']);
        }

        return $this->ouvrir($student, ['kind' => 'formation', 'payment_schedule_id' => $e->id, 'price' => $e->remaining() + $e->penaltyDue(), 'penalty' => $e->penaltyDue()], 'Formation EVC '.$e->formation->code.' '.$e->label.' '.$student->matricule);
    }

    /** Adresse de la page de paiement ; un étudiant reprend celle déjà ouverte pour le même objet au même prix. */
    private function ouvrir(?Student $student, array $objet, string $libelle, array $acheteur = []): string
    {
        $montant = self::total($objet['price']);
        $objet += ['resource_id' => null, 'payment_schedule_id' => null, 'penalty' => 0];
        if (! ($student ? $this->disponiblePour($student) : $this->disponiblePublic())) {
            throw ValidationException::withMessages(['xpaye' => 'Le paiement en ligne n’est pas disponible pour le moment.']);
        }
        if ($student && ($url = $this->reprendre($student, $objet, $montant))) {
            return $url;
        }
        if (! RateLimiter::attempt('xpaye:'.($student?->id ?? sha1($acheteur['buyer_email'])), 10, fn () => true, 600)) {
            throw ValidationException::withMessages(['xpaye' => 'Trop d’essais rapprochés. Réessayez dans dix minutes.']);
        }
        // Chiffres et lettres a-f seulement : XPaye refuse les références contenant le mot « test ».
        $x = OnlinePayment::create(['reference' => 'EVC-'.now()->format('ymd').'-'.strtoupper(bin2hex(random_bytes(6))), 'student_id' => $student?->id,
            'amount' => $montant, 'livemode' => $this->client->live()] + $objet + $acheteur);
        $retour = $x->suivi();
        [$nom, $email] = $student ? [$student->user->name, $student->user->email] : [$acheteur['buyer_name'], $acheteur['buyer_email']];
        try {
            $r = $this->client->appel('post', '/checkout/sessions', [
                'amount' => $montant, 'currency' => 'XOF', 'merchant_reference' => $x->reference, 'description' => str($libelle)->limit(200, '')->value(),
                'return_url' => $retour, 'cancel_url' => $retour, 'metadata' => ['reference' => $x->reference, 'objet' => $objet['kind']],
                'customer' => array_filter(['email' => $email, 'first_name' => str($nom)->before(' ')->value(),
                    'last_name' => str($nom)->after(' ')->value(), 'external_ref' => $student?->matricule]),
            ], $x->reference);
            $url = (string) ($r['checkout_url'] ?? $r['payment']['checkout_url'] ?? '');
            $id = (string) ($r['payment']['id'] ?? '');
            if ($id === '' || parse_url($url, PHP_URL_SCHEME) !== 'https' || ! preg_match('/(^|\.)xpaye\.africa\z/', (string) parse_url($url, PHP_URL_HOST))) {
                throw ValidationException::withMessages(['xpaye' => 'La réponse de XPaye est incomplète. Réessayez dans quelques minutes.']);
            }
        } catch (ValidationException $e) {
            $x->update(['status' => 'echoue', 'message' => $e->getMessage()]);
            throw $e;
        }
        $x->update(['provider_id' => $id, 'checkout_url' => $url,
            'expires_at' => rescue(fn () => Carbon::parse($r['expires_at'] ?? $r['payment']['expires_at']), now()->addMinutes(15), false)]);

        return $url;
    }

    private function reprendre(Student $student, array $objet, int $montant): ?string
    {
        $memes = fn () => OnlinePayment::where(['student_id' => $student->id, 'livemode' => $this->client->live()] + $objet)->whereNotNull('checkout_url')->latest('id');
        // Validation attendue sur le téléphone : on montre ce paiement au lieu d'en ouvrir un second.
        $attente = $memes()->where('status', 'en_cours')->where('expires_at', '>', now())->first();
        if ($attente) {
            return $attente->suivi();
        }
        if (($objet['support'] ?? null) === 'papier') {
            return null;   // l'adresse a pu changer : nouvelle commande
        }
        $ouvert = $memes()->where(['status' => 'cree', 'amount' => $montant])->where('expires_at', '>', now()->addMinutes(3))->first();

        return $ouvert?->checkout_url;
    }

    /** Relit le paiement chez XPaye et en tire les conséquences, une seule fois. */
    public function verifier(OnlinePayment $x): OnlinePayment
    {
        if (in_array($x->status, ['reussi', 'a_verifier'], true) || ! $x->provider_id) {
            return $x;
        }
        if ($x->livemode !== $this->client->live()) {   // la clé a changé de mode depuis
            if (! $x->livemode) {
                $x->update(['status' => 'expire', 'message' => 'Paiement d’essai abandonné.']);
            }

            return $x;
        }
        $p = $this->client->appel('get', '/payments/'.rawurlencode($x->provider_id));
        if (($p['id'] ?? null) !== $x->provider_id || ($p['merchant_reference'] ?? null) !== $x->reference) {
            throw ValidationException::withMessages(['xpaye' => 'La réponse de XPaye ne correspond pas à ce paiement.']);
        }
        try {
            DB::transaction(fn () => $this->appliquer(OnlinePayment::lockForUpdate()->findOrFail($x->id), $p));
        } catch (\Throwable $e) {
            if ($x->fresh()->status !== 'reussi') {
                throw $e;
            }
            report($e);   // paiement enregistré : seul l'envoi d'un e-mail a échoué
        }

        return $x->refresh();
    }

    private function appliquer(OnlinePayment $x, array $p): void
    {
        if (in_array($x->status, ['reussi', 'a_verifier'], true)) {
            return;
        }
        $x->fill(['method' => is_string($p['payment_method'] ?? null) ? mb_substr($p['payment_method'], 0, 40) : $x->method,
            'operator_reference' => isset($p['operator_reference']) ? mb_substr((string) $p['operator_reference'], 0, 120) : null, 'fee' => isset($p['fee_amount']) ? max(0, (int) $p['fee_amount']) : null]);
        $statut = $p['status'] ?? '';
        if (in_array($statut, ['refunded', 'partially_refunded'], true)) {
            $this->signaler($x, 'XPaye indique un paiement remboursé.');

            return;
        }
        if ($statut !== 'succeeded') {
            $x->fill(['status' => ['created' => 'cree', 'pending' => 'en_cours', 'failed' => 'echoue', 'expired' => 'expire', 'cancelled' => 'annule'][$statut] ?? $x->status,
                'message' => isset($p['failure_message']) ? mb_substr((string) $p['failure_message'], 0, 300) : null])->save();

            return;
        }
        if ((int) ($p['amount'] ?? 0) !== $x->amount || ($p['currency'] ?? '') !== 'XOF' || (bool) ($p['livemode'] ?? false) !== $x->livemode) {
            $this->signaler($x, 'Le montant, la devise ou le mode reçu diffère de la commande.');

            return;
        }
        $x->fill(['status' => 'reussi', 'paid_at' => now(), 'message' => null]);
        if (! $x->livemode) {
            $x->message = 'Essai : aucun argent reçu, rien n’a été enregistré.';
            $x->save();

            return;
        }
        $ref = $x->operator_reference ?: $x->provider_id;
        if ($x->kind === 'formation') {
            $this->enregistrerTranche($x, $ref);
        } else {
            $achat = $x->resource ? app(LibrairieService::class)->acheterEnLigne($x, $x->resource, $x->prix() - $x->shipping, $ref) : null;
            if (! $achat) {
                $this->signaler($x, 'Ce livre était déjà acheté ou a été retiré : paiement reçu en double, à rembourser.');

                return;
            }
            $x->resource_purchase_id = $achat->id;
        }
        $x->save();
        AuditLog::record('Paiement en ligne confirmé', $x->reference.' — '.$x->acheteur().' — '.fcfa($x->amount));
        DB::afterCommit(fn () => $this->prevenir('Paiement en ligne reçu', $x->acheteur().' : '.fcfa($x->amount).' par '.$x->moyen().' — '.$x->objet().'.', 'ok'));
    }

    /** L'argent est reçu : le versement est toujours enregistré, même si l'échéance a été soldée entre-temps (il devient un avoir). */
    private function enregistrerTranche(OnlinePayment $x, string $ref): void
    {
        $s = $x->student;
        $s->refreshAllocation();
        $surplus = max(0, $x->prix() - $s->balance());
        $echeance = $x->schedule && $s->schedules->contains('id', $x->payment_schedule_id) ? $x->payment_schedule_id : null;
        $versement = app(PaymentService::class)->record($s, $x->prix(), 'XPaye', $ref, null,
            'Payé en ligne par '.$x->moyen().' ('.$x->reference.')'.($x->penalty ? ', dont pénalité de retard '.number_format($x->penalty, 0, ',', ' ').' FCFA' : '').($x->amount > $x->prix() ? ', frais de '.number_format($x->amount - $x->prix(), 0, ',', ' ').' FCFA en plus' : ''), $echeance);
        $versement->update(['recorded_by' => null]);
        $x->payment_id = $versement->id;
        if ($surplus) {
            $x->message = 'Avoir de '.number_format($surplus, 0, ',', ' ').' FCFA : la formation était déjà soldée en partie.';
            DB::afterCommit(fn () => $this->prevenir('Trop-perçu en ligne', $s->name.' : '.$x->message, 'warn'));
        }
    }

    private function signaler(OnlinePayment $x, string $message): void
    {
        $x->fill(['status' => 'a_verifier', 'message' => $message])->save();
        AuditLog::record('Paiement en ligne à vérifier', $x->reference.' — '.$message);
        DB::afterCommit(fn () => $this->prevenir('Paiement en ligne à vérifier', $x->acheteur().' — '.fcfa($x->amount).' : '.$message, 'bad'));
    }

    private function prevenir(string $titre, string $texte, string $ton): void
    {
        rescue(fn () => User::permission('admin.finances')->where('status', 'actif')->get()
            ->each->notify(new Avis($titre, $texte, route('admin.paiements-en-ligne'), 'fa-credit-card', $ton)));
    }

    /** Enregistre la clé après l'avoir essayée, puis déclare notre adresse de notification chez XPaye. Renvoie [entreprise, webhook prêt ?]. */
    public function connecter(string $cle): array
    {
        $qui = $this->client->appel('get', '/whoami', [], null, $cle);
        XpayeClient::ranger('xpaye_cle', $cle);
        XpayeClient::ranger('xpaye_webhook', null);
        Setting::put('xpaye_marchand', trim(($qui['merchant']['name'] ?? '').' '.($qui['merchant']['code'] ?? '')) ?: null);
        $url = route('webhook.xpaye');
        try {
            $deja = collect($this->client->appel('get', '/webhook-endpoints', ['limit' => 100])['data'] ?? [])->first(fn ($e) => ($e['url'] ?? '') === $url && ($e['status'] ?? '') === 'active');
            $secret = $deja
                ? ($this->client->appel('post', '/webhook-endpoints/'.rawurlencode($deja['id']).'/rotate-secret')['secret'] ?? null)
                : ($this->client->appel('post', '/webhook-endpoints', ['url' => $url, 'events' => ['payment.succeeded', 'payment.failed', 'payment.expired', 'payment.cancelled'], 'description' => 'MY EVC'], (string) str()->uuid())['secret'] ?? null);
            XpayeClient::ranger('xpaye_webhook', is_string($secret) ? $secret : null);
        } catch (ValidationException) {
            // Droit « webhooks:write » absent : le secret se colle à la main ; la vérification périodique prend le relais.
        }

        return [Setting::get('xpaye_marchand'), (bool) XpayeClient::secret('xpaye_webhook')];
    }
}
