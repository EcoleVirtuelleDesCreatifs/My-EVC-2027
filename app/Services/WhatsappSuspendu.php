<?php

namespace App\Services;

/** Le compte, le paiement, la cadence ou le modèle bloque tous les envois : inutile d'essayer les personnes suivantes. */
class WhatsappSuspendu extends \RuntimeException
{
    /** $passager : une simple limite de cadence ou une panne, les envois reprennent seuls plus tard. */
    public function __construct(string $message, public bool $passager = false)
    {
        parent::__construct($message);
    }
}
