<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Candidature;
use App\Models\Certificate;
use App\Models\ContactMessage;
use App\Models\Formation;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Notifications\Avis;
use App\Notifications\CandidatureRecue;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/** Formulaires du site : préinscription, contact, newsletter, suivi de candidature, vérification de certificat. */
class FormController extends Controller
{
    /** Correspondance entre les libellés du formulaire de la maquette et les codes de formation. */
    private const FORMATION_KEYS = [
        'design' => 'DG', 'community' => 'CM', 'bureautique' => 'GIA',
        'Infographie & design graphique' => 'DG', 'Community management & social media' => 'CM', 'Bureautique & informatique (GIA)' => 'GIA',
    ];

    /** Limites effectives d'envoi (octets) : 10 Mo par fichier au plus, dans la limite de la configuration PHP. */
    public static function uploadLimits(): array
    {
        $ini = fn (string $key) => ini_parse_quantity((string) ini_get($key)) ?: PHP_INT_MAX;
        $total = $ini('post_max_size');

        return ['file' => min(10 * 1048576, $ini('upload_max_filesize'), $total), 'total' => min($total, 512 * 1048576)];
    }

    public function preinscription(Request $request)
    {
        $limit = round(self::uploadLimits()['file'] / 1048576, 1);
        $request->validate([
            'answers' => 'required|array|max:80', 'answers.Formations.*' => 'required|string|max:150',
            'answers.Nom.0' => 'required|string|max:80', 'answers.Prénoms.0' => 'required|string|max:120',
            'answers.E-mail.0' => 'required|email|max:150', 'answers.Téléphone.0' => 'required|string|max:30',
            'answers.Formations' => 'required|array|min:1', 'answers.*.*' => 'nullable|string|max:3000',
            'answers.Date souhaitée d’inscription et de paiement.0' => 'required|date_format:Y-m-d|after_or_equal:today',
            'fichiers.Photo.0' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:10240',
            'fichiers.*.*' => 'file|max:10240|mimes:jpg,jpeg,png,webp,pdf',
        ], [
            'answers.Date souhaitée d’inscription et de paiement.0.required' => 'Indiquez la date souhaitée pour votre inscription et votre premier paiement.',
            'answers.Date souhaitée d’inscription et de paiement.0.date_format' => 'Indiquez une date d’inscription et de paiement valide.',
            'answers.Date souhaitée d’inscription et de paiement.0.after_or_equal' => 'La date souhaitée d’inscription et de paiement doit être aujourd’hui ou une date à venir.',
            'fichiers.Photo.0.required' => 'Ajoutez votre photo d’identité (visage bien visible) : elle est indispensable pour votre dossier.',
            'fichiers.Photo.0.image' => 'La photo d’identité doit être une image au format JPG, PNG ou WebP.',
            'fichiers.Photo.0.mimes' => 'La photo d’identité doit être une image JPG, PNG ou WebP.',
            'fichiers.*.*.uploaded' => 'Un document joint n’a pas pu être reçu : chaque fichier doit peser au plus '.$limit.' Mo. Réduisez-le ou retirez-le, puis réessayez.',
            'fichiers.*.*.max' => 'Chaque document joint doit peser au plus 10 Mo.',
            'fichiers.*.*.mimes' => 'Les documents joints doivent être des images JPG, PNG ou WebP, ou des PDF.',
        ], ['answers.Nom.0' => 'nom', 'answers.Prénoms.0' => 'prénoms', 'answers.E-mail.0' => 'e-mail', 'answers.Téléphone.0' => 'téléphone',
            'answers.Formations' => 'formation', 'fichiers.Photo.0' => 'photo d’identité', 'fichiers.*.*' => 'fichier']);

        $answers = collect($request->input('answers'))->map(fn ($v) => array_values(array_filter(Arr::wrap($v), fn ($x) => is_string($x) && trim($x) !== '')))->filter()->all();
        $one = fn (string $k) => $answers[$k][0] ?? null;
        $available = Formation::active()->get();
        $labels = [];
        foreach (self::FORMATION_KEYS as $label => $code) {
            if ($available->contains('code', $code)) {
                $labels[mb_strtolower($label)] = $code;
            }
        }
        foreach ($available as $formation) {
            foreach ([$formation->code, $formation->name, $formation->short_name] as $label) {
                $labels[mb_strtolower(trim($label))] = $formation->code;
            }
        }
        $selected = collect($answers['Formations'])->map(fn ($label) => $labels[mb_strtolower(trim($label))] ?? null);
        if ($selected->contains(null)) {
            throw ValidationException::withMessages(['answers.Formations' => 'Choisissez une formation ouverte aux inscriptions.']);
        }
        $codes = $selected->unique()->values()->all();

        // Une adresse e-mail = une seule personne : ni compte existant, ni autre dossier en cours. Le verrou couvre deux envois simultanés.
        $email = strtolower($one('E-mail'));
        $verrou = Cache::lock('preinscription:'.sha1($email), 30);
        try {
            $verrou->block(10);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['answers.E-mail.0' => 'Votre demande est déjà en cours d’envoi. Patientez quelques secondes avant de réessayer.']);
        }
        try {
            // Même formulaire renvoyé (double clic, réseau lent) : un seul dossier.
            $deja = Candidature::where('email', $email)->where('created_at', '>=', now()->subMinutes(15))->latest('id')->get()->first(fn ($x) => $x->answers == $answers);
            if ($deja) {
                return response()->json(['reference' => $deja->reference, 'suivi' => self::suiviUrl($deja), 'formations' => $codes]);
            }
            self::verifierEmailLibre($email);
            $c = DB::transaction(function () use ($request, $codes, $answers, $one) {
                $c = Candidature::create([
                    'reference' => Candidature::nextReference(), 'first_name' => $one('Prénoms'), 'last_name' => $one('Nom'),
                    'email' => strtolower($one('E-mail')), 'phone' => $one('Téléphone'), 'country' => $one('Pays'), 'city' => $one('Ville'),
                    'formations' => $codes, 'mode' => $one('Modalité'), 'answers' => $answers,
                    'attribution' => $request->session()->get(\App\Http\Middleware\CaptureCampaign::KEY),
                ]);
                foreach ($request->file('fichiers', []) as $label => $files) {
                    foreach (Arr::wrap($files) as $file) {
                        $c->files()->create(['label' => $label, 'path' => $file->store('candidatures/'.$c->reference, 'local'),
                            'original_name' => $file->getClientOriginalName(), 'size' => $file->getSize()]);
                    }
                }

                return $c;
            });
        } finally {
            $verrou->release();
        }

        /* Le dossier est créé : un échec d'envoi d'e-mail ne doit pas faire échouer la demande. */
        rescue(fn () => Notification::route('mail', $c->email)->notify(new CandidatureRecue($c)));
        $avis = new Avis('Nouvelle préinscription', $c->full_name.' — '.implode(' + ', $codes).' ('.$c->reference.')', route('admin.candidature', $c), 'fa-user-plus', 'cor', true);
        // Chacun est prévenu, même si l'adresse du candidat ou d'un collègue est refusée.
        User::permission('admin.candidatures')->where('status', 'actif')->get()->each(fn (User $u) => rescue(fn () => $u->notify($avis)));

        return response()->json(['reference' => $c->reference, 'suivi' => self::suiviUrl($c), 'formations' => $codes]);
    }

    private static function verifierEmailLibre(string $email): void
    {
        $message = match (true) {
            User::where('email', $email)->exists() => 'Cette adresse e-mail a déjà un compte MY EVC. Connectez-vous à votre espace, ou écrivez-nous sur WhatsApp au +225 07 47 25 95 07 pour une nouvelle formation. Chaque personne doit avoir sa propre adresse.',
            Candidature::where('email', $email)->where('stage', '!=', 'refusee')->exists() => 'Un dossier existe déjà avec cette adresse e-mail. Retrouvez-le avec le lien de suivi reçu par e-mail, ou écrivez-nous sur WhatsApp au +225 07 47 25 95 07.',
            default => null,
        };
        if ($message) {
            throw ValidationException::withMessages(['answers.E-mail.0' => $message]);
        }
    }

    public static function suiviUrl(Candidature $c): string
    {
        return URL::temporarySignedRoute('candidature.suivi', now()->addDays(90), ['reference' => $c->reference]);
    }

    public function contact(Request $request)
    {
        $fields = collect($request->except(['_token', 'source']))->filter(fn ($v) => is_string($v) && trim($v) !== '')->map(fn ($v) => mb_substr($v, 0, 2000))->all();
        abort_if(empty($fields), 422, 'Formulaire vide.');
        $find = fn (array $keys) => collect($fields)->first(fn ($v, $k) => collect($keys)->contains(fn ($x) => str_contains(mb_strtolower($k), $x)));

        $m = ContactMessage::create(['source' => $request->input('source') === 'partenariat' ? 'partenariat' : 'contact',
            'name' => $find(['nom', 'structure', 'entreprise']), 'email' => $find(['mail']), 'phone' => $find(['téléphone', 'telephone', 'whatsapp']), 'fields' => $fields]);
        User::permission('admin.messages')->get()->each->notify(new Avis($m->source === 'partenariat' ? 'Demande de partenariat' : 'Nouveau message du site',
            ($m->name ?: 'Visiteur').' a écrit depuis le site.', route('admin.messages'), 'fa-envelope', 'info'));

        return response()->json(['ok' => true]);
    }

    public function newsletter(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:150']);
        NewsletterSubscriber::firstOrCreate(['email' => strtolower($data['email'])])->update(['unsubscribed_at' => null]);

        return response()->json(['ok' => true]);
    }

    /* Désinscription depuis le lien présent dans chaque e-mail de newsletter. */
    public function desinscriptionNewsletter(Request $request)
    {
        $email = strtolower(trim((string) $request->query('email')));
        // Un contact relancé sans être abonné peut aussi se retirer : son adresse est gardée comme désabonnée, pour ne plus jamais lui écrire.
        $abonne = NewsletterSubscriber::firstOrNew(['email' => $email]);
        $ok = $email !== '' && hash_equals($abonne->jeton(), (string) $request->query('jeton'));
        if ($ok) {
            $abonne->fill(['unsubscribed_at' => now()])->save();
        }

        return view('site.newsletter-desinscription', ['ok' => $ok, 'email' => $ok ? $email : null]);
    }

    public function suivi(Request $request)
    {
        $reference = strtoupper(trim((string) $request->query('reference')));
        $email = strtolower(trim((string) $request->query('email')));
        $found = $reference ? Candidature::where('reference', $reference)->first() : null;
        /* Accès par le lien sécurisé reçu après la préinscription, ou par référence + e-mail */
        $ok = $found && ($request->hasValidSignature() || ($email !== '' && $email === $found->email));

        return view('site.suivi', [
            'candidature' => $ok ? $found : null, 'reference' => $reference, 'email' => $email,
            'error' => $reference && ! $ok ? 'Aucune candidature ne correspond à cette référence et cet e-mail.' : null,
        ]);
    }

    public function verifier(Request $request)
    {
        $code = $request->filled('reference') ? Certificate::normalize($request->query('reference')) : null;
        $certificate = $code ? Certificate::with(['student.user', 'formation', 'registryRequest'])->where('code', $code)->first() : null;
        if ($certificate?->registryRequest) {
            if ($url = $certificate->registryRequest->verification_url) {
                return redirect()->away($url);
            }
            $certificate = null;
        }

        return view('site.verification', compact('code', 'certificate'));
    }
}
