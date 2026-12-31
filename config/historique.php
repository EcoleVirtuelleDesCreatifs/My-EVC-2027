<?php

/* Bilan de l'ancienne plateforme, calculé le 31 décembre 2026 depuis sa base de données. Il n'est plus appelé à changer.
   Un même travail enregistré deux fois par un étudiant (travail rendu puis portfolio) n'est compté qu'une fois ; les rapports de formation sont à part. */
return [
    'debut' => '2025-12-24', 'fin' => '2026-11-29',
    // Mois de premier dépôt => [design, community management]
    'mois' => ['2025-12' => [80, 8], '2026-01' => [132, 0], '2026-02' => [152, 0], '2026-03' => [100, 21], '2026-04' => [63, 17], '2026-05' => [50, 2], '2026-06' => [9, 7],
        '2026-07' => [31, 6], '2026-08' => [129, 1], '2026-09' => [138, 26], '2026-10' => [46, 25], '2026-11' => [58, 29]],
    // Formation => [réalisés et validés, déposés sans validation, refusés]
    'projets' => ['DG' => [751, 231, 6], 'CM' => [100, 39, 3]],
];
