<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Candidature extends Model
{
    protected $guarded = ['id'];

    /** Étapes du parcours d'admission, dans l'ordre. */
    public const STAGES = [
        'recue' => ['Dossier reçu', 'info', 'Étude du profil sous 48 h'],
        'eligible' => ['Profil éligible', 'acc', 'Questionnaire SAOP envoyé par e-mail · 30 minutes au démarrage'],
        'test' => ['Test réussi', 'warn', 'En attente du 1er versement'],
        'paiement' => ['1er versement reçu', 'ok', 'Affectation à une promotion et activation du compte'],
        'activee' => ['Compte activé', 'ok', 'Bienvenue à l\'EVC'],
        'refusee' => ['Non retenue', 'bad', 'Candidature clôturée'],
    ];

    public const JOURS_ANCIEN = 30;

    protected function casts(): array
    {
        return ['formations' => 'array', 'answers' => 'array', 'attribution' => 'array', 'saop_answers' => 'array', 'first_payment' => 'array',
            'saop_started_at' => 'datetime', 'saop_submitted_at' => 'datetime'];
    }

    /** Provenance lisible : « facebook / cpc · rentree-2027 », « Accès direct » sinon. */
    public function attributionLabel(): string
    {
        $a = $this->attribution ?? [];

        return ! empty($a['source']) ? implode(' · ', array_filter([$a['source'].(! empty($a['medium']) ? ' / '.$a['medium'] : ''), $a['campaign'] ?? null])) : 'Accès direct ou non renseigné';
    }

    public function saopClosed(): bool
    {
        return (bool) $this->saop_submitted_at || ($this->saop_started_at && now()->greaterThanOrEqualTo($this->saop_started_at->copy()->addMinutes(30)));
    }

    /** Minutes restantes d'un test commencé (arrondies vers le bas, 1 au minimum). */
    public function saopMinutes(): int
    {
        return $this->saop_started_at ? max(1, intdiv($this->saop_started_at->copy()->addMinutes(30)->getTimestamp() - now()->getTimestamp(), 60)) : 30;
    }

    /** Le candidat a reçu son test et peut encore le faire. */
    public function aRelancer(): bool
    {
        return $this->stage === 'eligible' && ! $this->saopClosed();
    }

    /** Sans les personnes déjà inscrites (compte, e-mail, téléphone, nom ou versement reconnu). */
    public function scopeAdmission($q)
    {
        return $q->whereNotIn('id', \App\Support\Inscrits::ids());
    }

    /** Candidats encore en cours d'admission : ni refusés, ni déjà inscrits. */
    public function scopeSansCompte($q)
    {
        return $q->where('stage', '!=', 'refusee')->admission();
    }

    /** Dossiers reçus il y a plus de 30 jours et jamais étudiés. */
    public function scopeAnciens($q)
    {
        return $q->admission()->where('stage', 'recue')->where('created_at', '<', now()->subDays(self::JOURS_ANCIEN));
    }

    public function scopeSaufAnciens($q)
    {
        return $q->admission()->where(fn ($w) => $w->where('stage', '!=', 'recue')->orWhere('created_at', '>=', now()->subDays(self::JOURS_ANCIEN)));
    }

    /** Tests terminés (envoyés, ou temps écoulé) que l'équipe n'a pas encore évalués. */
    public function scopeAEvaluer($q)
    {
        return $q->admission()->where('stage', 'eligible')->where(fn ($w) => $w->whereNotNull('saop_submitted_at')->orWhere('saop_started_at', '<=', now()->subMinutes(30)));
    }

    /** Étiquette du test tant qu'il attend une action : [libellé, couleur, icône]. */
    public function etiquetteTest(): ?array
    {
        return match (true) {
            $this->stage !== 'eligible' || ! $this->saop_started_at && ! $this->saop_submitted_at => null,
            (bool) $this->saop_submitted_at => ['Test répondu, à évaluer', 'ok', 'fa-clipboard-check'],
            $this->saopClosed() => ['Temps écoulé, à évaluer', 'warn', 'fa-hourglass-end'],
            default => ['Test en cours', 'info', 'fa-pen'],
        };
    }

    /** Prévient l'équipe des admissions, une seule fois, que le test est terminé. */
    public function signalerTest(): void
    {
        if ($this->stage !== 'eligible' || ! $this->saopClosed() || ! \Illuminate\Support\Facades\Cache::add('test-termine:'.$this->id, true, now()->addYear())) {
            return;
        }
        $n = collect($this->saop_answers)->filter(fn ($r) => trim((string) $r) !== '')->count();
        $texte = $this->saop_submitted_at
            ? $this->full_name.' a envoyé son test d’éligibilité ('.$this->reference.'). Ses réponses attendent votre évaluation.'
            : 'Le temps du test de '.$this->full_name.' est écoulé ('.$this->reference.') : '.$n.' réponse'.($n > 1 ? 's' : '').' sur 11 à évaluer.';
        foreach (User::permission('admin.candidatures')->get() as $u) {   // un échec d'envoi ne prive pas les autres, ni le candidat
            rescue(fn () => $u->notify(new \App\Notifications\Avis($this->saop_submitted_at ? 'Test d’éligibilité reçu' : 'Test d’éligibilité terminé', $texte,
                route('admin.candidature', $this), 'fa-clipboard-check', 'cor', true, ['categorie' => 'ADMISSIONS', 'actionLabel' => 'Évaluer le test'])));
        }
    }

    /** Relances du test d'éligibilité, gardées dans le journal d'activité. */
    public const RELANCE = 'Relance du test d’éligibilité : ';

    public const RELANCE_AUTO = 'e-mail automatique';

    private const DELAI_RELANCE = 48;     // heures sans réponse avant la relance automatique

    private const AGE_MAX_RELANCE = 30;   // jours : un test envoyé il y a plus longtemps n'est plus relancé seul

    public function relances(): \Illuminate\Support\Collection
    {
        return AuditLog::with('user')->where('subject', $this->reference)->where('action', 'like', self::RELANCE.'%')->latest('created_at')->latest('id')->get()
            ->each(fn ($l) => $l->canal = substr($l->action, strlen(self::RELANCE)));
    }

    /** Moment où le test a été envoyé (passage à « Profil éligible »). */
    public function testEnvoyeLe(): ?\Illuminate\Support\Carbon
    {
        return AuditLog::where('subject', $this->reference)->where('action', 'Candidature : '.self::STAGES['eligible'][0])->latest('created_at')->first()?->created_at;
    }

    /** Date de la relance automatique : 48 h après l'envoi du test ou la dernière relance. Null si elle est déjà faite ou sans objet. */
    public function relanceAutoLe(): ?\Illuminate\Support\Carbon
    {
        $envoi = $this->aRelancer() && ! $this->saop_started_at ? $this->testEnvoyeLe() : null;
        if (! $envoi || $envoi->lt(now()->subDays(self::AGE_MAX_RELANCE))) {
            return null;
        }
        $faites = $this->relances()->filter(fn ($l) => $l->created_at->gte($envoi));

        return $faites->contains('canal', self::RELANCE_AUTO) ? null : ($faites->max('created_at') ?? $envoi)->copy()->addHours(self::DELAI_RELANCE);
    }

    /** Après une relance automatique, le message WhatsApp reste à envoyer d'un clic. */
    public function whatsappEnAttente(?\Illuminate\Support\Collection $relances = null): bool
    {
        return $this->aRelancer() && ($relances ?? $this->relances())->first()?->canal === self::RELANCE_AUTO;
    }

    /** Lien wa.me ; un numéro local reçoit l'indicatif du pays (Côte d'Ivoire par défaut). Null si le numéro est inutilisable. */
    public function whatsapp(string $texte = ''): ?string
    {
        return \App\Support\Whatsapp::lien($this->phone, $this->country, $texte);
    }

    public function messageRelance(): string
    {
        $etat = $this->saop_started_at
            ? 'Vous avez commencé votre test d’éligibilité, mais il n’est pas encore envoyé. Il vous reste '.$this->saopMinutes().' min pour le terminer.'
            : 'Votre profil a été retenu pour la suite de votre candidature. Il ne manque plus que votre test d’éligibilité. Prévoyez 30 minutes au calme : le temps commence seulement quand vous cliquez sur « Démarrer le questionnaire ».';

        return "Bonjour {$this->first_name},\n\nIci l’École Virtuelle des Créatifs, au sujet de votre préinscription {$this->reference}. {$etat}\n\nVotre lien personnel :\n{$this->saopUrl()}\n\nSi quelque chose vous bloque, répondez à ce message : nous vous aidons.";
    }

    public function saopUrl(): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('candidature.questionnaire', now()->addDays(90), ['candidature' => $this->id]);
    }

    public function files(): HasMany
    {
        return $this->hasMany(CandidatureFile::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** Photo d'identité jointe à la candidature (premier fichier image présent sur le disque). */
    public function photoUrl(): ?string
    {
        $file = $this->files->first(fn ($f) => preg_match('/\.(jpe?g|png|webp|gif)$/i', $f->original_name ?? '')
            && \Illuminate\Support\Facades\Storage::disk('local')->exists($f->path));

        return $file ? route('fichier.candidature.photo', $this) : null;
    }

    public function firstPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'first_payment_id');
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function stageLabel(): string
    {
        return self::STAGES[$this->stage][0] ?? $this->stage;
    }

    public function stageTone(): string
    {
        return self::STAGES[$this->stage][1] ?? 'mute';
    }

    /** Où se trouve le candidat : commune, ville, pays. */
    public function lieu(): ?string
    {
        return implode(', ', array_unique(array_filter([trim((string) ($this->answers['Commune'][0] ?? '')), trim((string) $this->city), trim((string) $this->country)]))) ?: null;
    }

    /** Position de l'étape dans le parcours (0 à 4). */
    public function stageIndex(): int
    {
        return (int) array_search($this->stage, array_keys(self::STAGES), true);
    }

    public static function nextReference(): string
    {
        $prefix = 'PRE-'.now()->year.'-';
        $last = static::where('reference', 'like', $prefix.'%')->orderByDesc('reference')->value('reference');

        return $prefix.str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT);
    }
}
