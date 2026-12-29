<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** E-convention de stage : de la convention remplie en ligne jusqu'au rapport de stage validé (une par formation). */
class Convention extends Model
{
    protected $guarded = ['id'];

    /** État => [libellé, ton]. */
    public const STATUSES = [
        'brouillon' => ['Demandée, à remplir', 'warn'],
        'a_signer' => ['À faire signer', 'warn'],
        'deposee' => ['Déposée, à vérifier', 'info'],
        'verification' => ['En vérification', 'info'],
        'a_corriger' => ['Ajustements demandés', 'bad'],
        'rejetee' => ['Rejetée', 'bad'],
        'validee' => ['Convention validée', 'ok'],
        'rapport_depose' => ['Rapport à relire', 'info'],
        'rapport_a_reprendre' => ['Rapport à compléter', 'bad'],
        'terminee' => ['Stage validé', 'ok'],
        'dispense' => ['Dispensé de stage', 'ok'],
    ];

    public const MODES = ['presentiel' => 'En présentiel', 'en_ligne' => 'En ligne', 'mixte' => 'Les deux'];

    /** Champs remplis dans l'espace étudiant, portant le nom du champ correspondant dans le PDF : [libellé, longueur maximale, obligatoire ?]. */
    public const CHAMPS = [
        'st_naissance' => ['Date et lieu de naissance', 90, true], 'st_tel' => ['Téléphone', 40, true], 'st_mail' => ['E-mail', 120, true], 'representant' => ['Représentant légal, si vous êtes mineur', 60, false],
        'ent_nom' => ['Raison sociale', 100, true], 'ent_secteur' => ['Secteur d’activité', 80, true], 'ent_rc' => ['N° de registre du commerce', 60, false], 'ent_adresse' => ['Adresse', 120, true],
        'ent_tel' => ['Téléphone', 40, true], 'ent_mail' => ['E-mail', 120, true], 'ent_rep' => ['Représentée par', 80, true], 'ent_fonction' => ['En qualité de', 80, true],
        'du' => ['Premier jour', 10, true], 'au' => ['Dernier jour', 10, true], 'jours' => ['Jours de présence', 40, false], 'horaires' => ['Horaires', 40, false],
        'tuteur' => ['Tuteur en entreprise', 60, true], 'tut_fonction' => ['Fonction du tuteur', 60, false], 'tut_tel' => ['Téléphone et e-mail du tuteur', 90, false],
        'missions' => ['Missions confiées, en lien avec votre filière', 330, true], 'mode' => ['Le stage se fait', 20, true], 'lieu' => ['Lieu du stage', 80, false],
        'transport' => ['Transport payé (FCFA par mois)', 9, false], 'indemnite' => ['Indemnité de stage (FCFA)', 9, false], 'assurance' => ['Assurance accidents et n° de contrat', 90, false],
    ];

    /** Le formulaire est modifiable par l'étudiant. */
    public const MODIFIABLE = ['brouillon', 'a_signer', 'a_corriger', 'rejetee'];

    /** Barème de la fiche de notation (article 10 de la convention) : critère => [libellé, maximum]. */
    public const BAREME = ['application' => ['Application', 30], 'delais' => ['Respect des délais', 20], 'autonomie' => ['Autonomie', 20], 'collaboration' => ['Collaboration', 15], 'rapport' => ['Rapport', 15]];

    /** L'étudiant peut déposer (ou remplacer) la convention signée. */
    public const DEPOT_CONVENTION = ['a_signer', 'deposee', 'a_corriger', 'rejetee'];

    /** L'étudiant peut déposer (ou remplacer) le rapport, une fois le stage terminé. */
    public const DEPOT_RAPPORT = ['validee', 'rapport_depose', 'rapport_a_reprendre'];

    /** En attente d'une décision de l'EVC. */
    public const A_TRAITER = ['deposee', 'verification', 'rapport_depose'];

    /** Condition de certification remplie. */
    public const ACQUIS = ['terminee', 'dispense'];

    /** Durée minimale du stage (jours, bornes comprises) : un mois, février compris. */
    public const MIN_DAYS = 28;

    /** Le dépôt du rapport et de la fiche s'ouvre ce nombre de jours avant la fin du stage. */
    public const DEPOT_AVANCE = 3;

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'infos' => 'array', 'notation' => 'array', 'filled_at' => 'datetime', 'submitted_at' => 'datetime', 'validated_at' => 'datetime', 'report_open_at' => 'datetime',
            'report_submitted_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function formation(): BelongsTo
    {
        return $this->belongsTo(Formation::class);
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function files(): HasMany
    {
        return $this->hasMany(ConventionFile::class)->orderByDesc('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ConventionEvent::class)->orderByDesc('id');
    }

    /** Dernière version d'un type de fichier. */
    public function latest(string $kind): ?ConventionFile
    {
        return $this->files->firstWhere('kind', $kind);
    }

    public function stageCommence(): bool
    {
        return $this->starts_on !== null && $this->starts_on->copy()->startOfDay()->isPast();
    }

    /** Le dernier jour du stage est atteint. */
    public function stageTermine(): bool
    {
        return $this->ends_on !== null && $this->ends_on->copy()->startOfDay()->isPast();
    }

    public function rapportOuvert(): bool
    {
        return in_array($this->status, self::DEPOT_RAPPORT, true) && ($this->report_open_at !== null || ($this->ends_on !== null && $this->ouvertureDepot()->isPast()));
    }

    /** Premier jour où l'étudiant peut déposer, hors ouverture anticipée par l'administration. */
    public function ouvertureDepot(): ?\Illuminate\Support\Carbon
    {
        return $this->ends_on?->copy()->startOfDay()->subDays(self::DEPOT_AVANCE);
    }

    /** Convention validée : le stage est fini, ou l'administration a ouvert le dépôt ; l'étudiant doit déposer. */
    public function rapportAttendu(): bool
    {
        return $this->status === 'validee' && ($this->report_open_at !== null || $this->stageTermine());
    }

    /** [libellé, ton] ; une convention validée précise où en est le stage. */
    public static function label(?self $c): array
    {
        if (! $c) {
            return ['À demander', 'mute'];
        }
        if ($c->status === 'validee') {
            return match (true) {
                $c->rapportAttendu() => ['Rapport à déposer', 'warn'],
                $c->stageCommence() => ['Stage en cours', 'ok'],
                default => self::STATUSES['validee'],
            };
        }

        return self::STATUSES[$c->status] ?? [$c->status, 'mute'];
    }

    /** L'étudiant doit agir. */
    public function attendEtudiant(): bool
    {
        return in_array($this->status, ['a_corriger', 'rejetee', 'rapport_a_reprendre'], true) || $this->rapportAttendu();
    }

    /**
     * Parcours affiché : [libellé, précision, état] avec état = done | now | bad | todo.
     */
    public static function etapes(?self $c): array
    {
        $st = $c->status ?? null;
        $at = match (true) {
            ! $c => 0,
            $st === 'brouillon' => 1,
            in_array($st, ['a_signer', 'a_corriger', 'rejetee'], true) => 2,
            in_array($st, ['deposee', 'verification'], true) => 3,
            $st === 'validee' => $c->rapportAttendu() ? 5 : 4,
            $st === 'rapport_a_reprendre' => 5,
            $st === 'rapport_depose' => 6,
            default => 7,
        };
        $d = fn ($x) => $x?->translatedFormat('j M Y');
        $steps = [
            ['Demande envoyée', $c ? $d($c->created_at) : 'À faire'],
            ['Convention remplie', $c?->filled_at ? $d($c->filled_at) : 'Dans votre espace'],
            ['Signée puis déposée', $c?->submitted_at ? $d($c->submitted_at) : 'Vous et l’entreprise'],
            ['Vérifiée par l’EVC', $c?->validated_at ? $d($c->validated_at) : 'Validation'],
            ['Stage d’un mois', $c?->starts_on ? $c->starts_on->translatedFormat('j M').' – '.$c->ends_on->translatedFormat('j M') : 'Après validation'],
            ['Rapport déposé', $c?->report_submitted_at ? $d($c->report_submitted_at) : 'Fin du stage'],
            ['Stage validé', $c?->completed_at ? $d($c->completed_at) : 'Certification'],
        ];

        return array_map(fn ($s, $i) => [$s[0], $s[1], $i < $at ? 'done' : ($i > $at ? 'todo' : (in_array($st, ['a_corriger', 'rejetee', 'rapport_a_reprendre'], true) ? 'bad' : 'now'))], $steps, array_keys($steps));
    }

    /** Remplis automatiquement et non modifiables dans le PDF : identité de l'étudiant et partie de l'EVC. */
    public const CHAMPS_AUTO = ['st_nom', 'st_filiere', 'st_promo', 'numero', 'date_reception', 'dossier', 'evc_nom', 'date_validation', 'cachet_evc'];

    /**
     * Signature du signataire de la convention. Elle reste dans le stockage privé du serveur (ni en ligne, ni dans le dépôt Git) ;
     * tant que le fichier n'existe pas, seul le cachet est apposé.
     */
    public static function signatureConvention(): ?string
    {
        $f = storage_path('app/private/signature-pedagogie.png');

        return is_file($f) ? $f : null;
    }

    /** « Amandine Kra, Directrice pédagogique » : signe la convention pour l'EVC. */
    public static function signataire(): string
    {
        return Setting::get('convention_responsable').', '.Setting::get('convention_fonction');
    }

    /** Session suivie pour cette formation. */
    public function promotion(): ?Promotion
    {
        return $this->student->enrollments->firstWhere('formation_id', $this->formation_id)?->promotion ?? $this->student->promotion;
    }

    /** Valeurs écrites dans le PDF officiel, à partir des réponses de l'étudiant et de son compte. */
    public function champsPdf(): array
    {
        $i = $this->infos ?? [];
        $date = fn ($v) => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $v, $m) ? "$m[3]/$m[2]/$m[1]" : null;
        $somme = fn ($v) => ($v ?? '') === '' ? null : number_format((int) $v, 0, ',', ' ');
        $mode = $i['mode'] ?? '';

        return array_merge(array_diff_key($i, ['mode' => 1]), [
            'st_nom' => $this->student->user->name, 'st_filiere' => $this->formation->name, 'st_promo' => $this->promotion()?->name,
            'du' => $date($i['du'] ?? null), 'au' => $date($i['au'] ?? null), 'transport' => $somme($i['transport'] ?? null), 'indemnite' => $somme($i['indemnite'] ?? null),
            'presentiel' => in_array($mode, ['presentiel', 'mixte'], true), 'en_ligne' => in_array($mode, ['en_ligne', 'mixte'], true),
            'numero' => $this->number, 'date_reception' => ($this->submitted_at ?? $this->filled_at ?? now())->format('d/m/Y'),
            'dossier' => Setting::get('convention_responsable'), 'evc_nom' => self::signataire(),
            // Dépôt en ligne : vaut lecture et approbation par le stagiaire
            'lu_stagiaire' => $this->submitted_at !== null, 'date_depot' => $this->submitted_at?->format('d/m/Y'),
            // Date, signature et cachet : seulement quand l'EVC a validé la convention
            'date_validation' => $this->validated_at?->format('d/m/Y'),
            'cachet_evc' => $this->validated_at ? array_values(array_filter([
                ($sig = self::signatureConvention()) ? [$sig, 14, 62, 108] : null,
                [public_path('assets/app/img/cachet.png'), 9, 10, 114],
            ])) : null,
            'sign_stagiaire' => $this->student->user->name, 'sign_entreprise' => $i['ent_rep'] ?? null,
        ]);
    }

    /**
     * Fiche de notation : la partie « Le stage » est remplie automatiquement et verrouillée. Quand l'administration a validé les notes,
     * elles s'inscrivent dans la fiche avec le visa du Directeur général (date, signature et cachet).
     */
    public function champsFiche(): array
    {
        $valide = $this->completed_at !== null && $this->notation;
        $notes = $valide ? collect($this->notation)->mapWithKeys(fn ($n, $k) => ['note_'.$k => (string) $n])->all() + ['note_total' => (string) $this->note()] : [];

        return $notes + ['evc_visa_nom' => Setting::get('director').', Directeur général', 'evc_visa_date' => $valide ? $this->completed_at->format('d/m/Y') : null,
            'evc_visa' => $valide ? [[public_path('assets/app/img/cachet.png'), 4, 2, 92], [public_path('assets/app/img/signature.png'), 66, 6, 84]] : null,
            'fn_stagiaire' => $this->student->user->name, 'fn_numero' => $this->number, 'fn_filiere' => $this->formation->name, 'fn_promo' => $this->promotion()?->name,
            'fn_entreprise' => $this->company_name, 'fn_tuteur' => $this->infos['tuteur'] ?? null, 'fn_du' => $this->starts_on?->format('d/m/Y'), 'fn_au' => $this->ends_on?->format('d/m/Y')];
    }

    /** Note du stage sur 100, une fois reportée par l'administration. */
    public function note(): ?int
    {
        return $this->notation ? (int) array_sum($this->notation) : null;
    }

    public static function nextNumber(): string
    {
        $prefix = 'EVC-STG-'.now()->year.'-';
        $last = static::where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT);
    }
}
