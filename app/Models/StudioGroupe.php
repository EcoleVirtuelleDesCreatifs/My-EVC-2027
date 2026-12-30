<?php

namespace App\Models;

use App\Support\Excellence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Studio Creative : un groupe d'étudiants, son projet, son dépôt et l'évaluation du jury. */
class StudioGroupe extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['ouvert' => ['En création', 'info'], 'depose' => ['Déposé, à contrôler', 'warn'], 'a_corriger' => ['À corriger', 'bad'], 'jury' => ['Au jury', 'warn'], 'evalue' => ['Évalué', 'ok']];

    /** L'étudiant peut déposer ou remplacer le projet. */
    public const DEPOT = ['ouvert', 'depose', 'a_corriger'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'depose_at' => 'datetime', 'jury_at' => 'datetime', 'jury_due_at' => 'datetime', 'jury_rappel_at' => 'datetime', 'evalue_at' => 'datetime', 'notes' => 'array', 'controles' => 'array'];
    }

    public function formation(): BelongsTo
    {
        return $this->belongsTo(Formation::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function membres(): HasMany
    {
        return $this->hasMany(StudioMembre::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(StudioEvaluation::class);
    }

    /** Parcours montré aux étudiants : [étape, précision, état] avec état = done | now | bad | todo. Aucun nom ni note de juré. */
    public function parcours(): array
    {
        $d = fn ($x) => $x?->translatedFormat('j M à H\hi');
        $actives = $this->evaluations->whereNull('decline_at');
        $n = $actives->count();
        $recus = $actives->filter(fn ($e) => $e->recu_at || $e->rendu_at)->count();
        $rendus = $actives->whereNotNull('rendu_at')->count();
        $at = match (true) {
            in_array($this->status, ['ouvert', 'a_corriger'], true) => 0,
            $this->status === 'depose' => 1,
            $this->status === 'evalue' => 7,
            $n > 0 && $rendus === $n => 5,
            $recus > 0 => 4,
            default => 3,
        };
        $etapes = [
            ['Projet déposé', $this->status === 'a_corriger' ? 'À corriger' : ($this->status === 'ouvert' ? ($this->due_on ? 'Avant le '.$this->due_on->translatedFormat('j M') : 'À faire') : $d($this->depose_at))],
            ['Analyse par l’EVC', match (true) { $at === 1 => 'En cours d’analyse', $at > 1 => 'Projet conforme', default => 'Après le dépôt' }],
            ['Envoyé au jury', $this->jury_at && $at > 1 ? $d($this->jury_at) : 'Après l’analyse'],
            ['Reçu par le jury', match (true) { $at > 5 => 'Confirmé', $n > 0 && $at >= 3 => $recus.' sur '.$n, $at === 3 => 'En attente', default => 'À venir' }],
            ['Évaluation', match (true) { $at > 5 => 'Terminée', $n > 0 && $at >= 3 => $rendus.' note'.($rendus > 1 ? 's' : '').' sur '.$n, default => 'Sous 72 h' }],
            ['Délibération', $at === 5 ? 'En cours' : ($at > 5 ? 'Terminée' : 'À huis clos')],
            ['Résultat', $at > 5 ? $d($this->evalue_at) : 'Votre note'],
        ];

        return array_map(fn ($s, $i) => [$s[0], $s[1], $i < $at ? 'done' : ($i > $at ? 'todo' : ($this->status === 'a_corriger' || $this->enRetard() ? 'bad' : 'now'))], $etapes, array_keys($etapes));
    }

    public function noteProjet(): ?int
    {
        return Excellence::total($this->notes, Excellence::STUDIO);
    }

    public function enRetard(): bool
    {
        return in_array($this->status, ['ouvert', 'a_corriger'], true) && $this->due_on && $this->due_on->copy()->endOfDay()->isPast();
    }

    /** 80/100 et les cinq contrôles cochés : le projet peut être montré au public. */
    public function presentable(): bool
    {
        return $this->status === 'evalue' && $this->noteProjet() >= Excellence::SEUIL_PUBLIC && count(array_filter($this->controles ?? [])) === count(Excellence::CONTROLES);
    }
}
