<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/** Évaluation d'un projet par un membre du jury : envoyée, reçue, rendue ou déclinée. */
class StudioEvaluation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['envoye_at' => 'datetime', 'envoi_echoue' => 'boolean', 'recu_at' => 'datetime', 'rappel_at' => 'datetime', 'decline_at' => 'datetime', 'rendu_at' => 'datetime', 'notes' => 'array', 'perso' => 'array', 'controles' => 'array'];
    }

    public function groupe(): BelongsTo
    {
        return $this->belongsTo(StudioGroupe::class, 'studio_groupe_id');
    }

    public function membre(): BelongsTo
    {
        return $this->belongsTo(JuryMembre::class, 'jury_membre_id');
    }

    /** [libellé, ton] */
    public function etat(): array
    {
        return match (true) {
            (bool) $this->decline_at => ['S’est désisté', 'bad'], (bool) $this->rendu_at => ['Note rendue', 'ok'], (bool) $this->recu_at => ['Reçu', 'info'],
            $this->envoi_echoue => ['Envoi échoué', 'bad'], (bool) $this->envoye_at => ['Envoyé', 'warn'], default => ['À envoyer', 'mute'],
        };
    }

    /** Lien privé signé : lui seul ouvre l'évaluation, pendant 30 jours. */
    public function lien(string $route = 'jury.evaluation'): string
    {
        return url(URL::temporarySignedRoute($route, now()->addDays(30), ['evaluation' => $this->id], absolute: false));   // signature sans nom d'hôte : valable derrière tout proxy
    }

    public function ouverte(): bool
    {
        return $this->groupe->status === 'jury' && ! $this->rendu_at && ! $this->decline_at;
    }
}
