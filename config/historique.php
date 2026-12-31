<?php

/* Bilan de l'ancienne plateforme, calculé le 31 décembre 2026 depuis sa base de données. Il n'est plus appelé à changer.
   Un même travail enregistré deux fois par un étudiant (travail rendu puis portfolio) n'est compté qu'une fois ; les rapports de formation sont à part. */
return [
    'debut' => '2025-12-24', 'fin' => '2026-11-29',
    // Formation => [réalisés et validés, déposés sans validation, refusés]
    'projets' => ['DG' => [751, 231, 6], 'CM' => [100, 39, 3]],
];
