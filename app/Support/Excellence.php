<?php

namespace App\Support;

/** Barèmes, seuils et règles du document « EVC Excellence 2027 ». Un seul endroit à modifier si la direction les ajuste. */
class Excellence
{
    public const STUDIO = ['concept' => ['Concept et créativité', 25], 'technique' => ['Maîtrise technique', 25], 'brief' => ['Réponse au brief', 20], 'argumentation' => ['Argumentation', 20], 'conformite' => ['Conformité', 10]];

    public const INTENSIF = ['technique' => ['Technique', 25], 'livrable' => ['Livrable', 25], 'methode' => ['Méthode', 20], 'brief' => ['Brief', 15], 'adaptation' => ['Adaptation', 15]];

    public const PROFESSIONNALISME = ['assiduite' => ['Assiduité', 25], 'delais' => ['Délais', 25], 'ethique' => ['Éthique', 20], 'communication' => ['Communication', 15], 'autonomie' => ['Autonomie', 15]];

    public const PORTFOLIO = ['pertinence' => ['Pertinence métier', 30], 'qualite' => ['Qualité', 30], 'presentation' => ['Présentation', 25], 'authenticite' => ['Authenticité', 15]];

    /** Contrôles avant toute présentation publique d'un projet. */
    public const CONTROLES = ['brief' => ['Brief', 'Message, format, public'], 'qualite' => ['Qualité', 'Lisibilité, finition, orthographe'], 'droits' => ['Droits', 'Images, textes, polices, musiques, IA'],
        'personnes' => ['Personnes', 'Autorisations, droit à l’image'], 'image' => ['Image EVC', 'Ton, identité, validation finale']];

    /** Poids de chaque note dans le score global. */
    public const POIDS = ['intensif' => ['Studio Intensif', 25], 'tp' => ['TP et évaluations', 20], 'studio' => ['Studio Creative ou RECO 60', 20], 'immersion' => ['Immersion', 15], 'professionnalisme' => ['Professionnalisme', 10], 'portfolio' => ['Portfolio', 10]];

    /** Déroulé du Studio Intensif, en minutes. */
    public const DEROULE = ['Entretien' => 20, 'Brief' => 10, 'Face à l’écran' => 90, 'Retour' => 15, 'Débrief' => 15];

    public const SEUIL = 70;

    public const SEUIL_PERSO = 60;

    public const SEUIL_PUBLIC = 80;

    public const SEUIL_TALENT = 90;

    public const PART_PROJET = 60;

    public const DELAI_JURY_H = 72;

    public const PREAVIS_J = 7;

    public const DECISIONS = ['certifie' => ['Certifié', 'ok'], 'differe' => ['Différé', 'warn'], 'rattrapage' => ['Rattrapage', 'warn'], 'non_eligible' => ['Non éligible', 'bad']];

    public const COULEURS = ['vert' => ['En règle', 'ok'], 'orange' => ['Vigilance', 'warn'], 'rouge' => ['Certification compromise', 'bad']];

    public static function total(?array $notes, array $bareme): ?int
    {
        return $notes && count(array_intersect_key($notes, $bareme)) === count($bareme) ? (int) array_sum(array_intersect_key($notes, $bareme)) : null;
    }

    public static function mention(float $score): ?string
    {
        return match (true) {
            $score >= 90 => 'Mention Excellence', $score >= 80 => 'Mention Mérite', $score >= self::SEUIL => 'Certification EVC', default => null
        };
    }

    /** Règles de validation d'une grille : chaque critère est obligatoire et plafonné. */
    public static function regles(string $champ, array $bareme): array
    {
        return collect($bareme)->mapWithKeys(fn ($c, $k) => ["$champ.$k" => 'required|integer|min:0|max:'.$c[1]])->all();
    }

    public static function libelles(string $champ, array $bareme): array
    {
        return collect($bareme)->mapWithKeys(fn ($c, $k) => ["$champ.$k" => '« '.$c[0].' »'])->all();
    }
}
