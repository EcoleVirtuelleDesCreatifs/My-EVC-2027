<?php

/* Bilan de l'ancienne plateforme, calculé le 31 décembre 2026 depuis sa base de données. Il n'est plus appelé à changer.
   Un même travail enregistré deux fois par un étudiant (travail rendu puis portfolio) n'est compté qu'une fois ; les rapports de formation sont à part. */
return [
    'debut' => '2025-12-24', 'fin' => '2026-11-29',
    // Mois de premier dépôt => [design, community management]
    'mois' => ['2025-12' => [80, 8], '2026-01' => [132, 0], '2026-02' => [152, 0], '2026-03' => [100, 21], '2026-04' => [63, 17], '2026-05' => [50, 2], '2026-06' => [9, 7],
        '2026-07' => [31, 6], '2026-08' => [129, 1], '2026-09' => [138, 26], '2026-10' => [46, 25], '2026-11' => [58, 29]],
    // Les mêmes, déjà validés : mois de premier dépôt => [design, community management]
    'valides' => ['2025-12' => [80, 5], '2026-01' => [123, 0], '2026-02' => [114, 0], '2026-03' => [86, 17], '2026-04' => [49, 15], '2026-05' => [33, 1], '2026-06' => [9, 7],
        '2026-07' => [21, 6], '2026-08' => [72, 1], '2026-09' => [89, 23], '2026-10' => [33, 13], '2026-11' => [42, 12]],
    // Formation => [réalisés et validés, déposés sans validation, refusés]
    'projets' => ['DG' => [751, 231, 6], 'CM' => [100, 39, 3]],
    // Bilan communiqué par l'école, de 2022 au 31 décembre 2026. Les nouveaux étudiants inscrits après cette date s'y ajoutent.
    // Les apprenants dont l'année n'est pas connue sont comptés dans l'année « reste » (choix de l'école).
    'ecole' => ['depuis' => 2022, 'reste' => 2023, 'arrete' => '2026-12', 'apprenants' => 2042, 'continents' => [
        'Afrique' => ['Côte d’Ivoire', 'Bénin', 'Burkina Faso', 'Gabon', 'Ghana', 'Guinée', 'Mali', 'Maroc', 'RD Congo', 'Sénégal', 'Tchad', 'Togo'],
        'Europe' => ['Belgique', 'France'], 'Amérique' => ['Canada', 'États-Unis'], 'Asie' => ['Émirats arabes unis', 'Inde']]],
];
