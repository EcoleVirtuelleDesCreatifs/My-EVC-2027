<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Note de l'étudiant par le responsable : cinq critères sur 5, ramenés sur 20. */
class RecoReview extends Model
{
    protected $guarded = ['id'];

    public const MOMENTS = ['mi_parcours' => 'Bilan de mi-parcours', 'final' => 'Évaluation finale'];

    public const CRITERES = ['ponctualite' => ['Ponctualité et assiduité', 'Présence, respect des horaires et des délais'],
        'qualite' => ['Qualité du travail', 'Soin, respect des consignes et de votre image'],
        'autonomie' => ['Autonomie et initiative', 'Propose des idées, avance sans être relancé'],
        'communication' => ['Communication', 'Écoute, clarté des échanges, attitude'],
        'resultats' => ['Résultats obtenus', 'Effets visibles pour votre entreprise']];

    protected function casts(): array
    {
        return ['scores' => 'array', 'score' => 'float'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(RecoProject::class, 'reco_project_id');
    }

    public static function surVingt(array $scores): float
    {
        return round(array_sum($scores) / (5 * count(self::CRITERES)) * 20, 1);
    }

    /** Appréciation déduite de la note (valeurs de RecoProject::APPRECIATIONS). */
    public static function appreciation(float $score): string
    {
        return $score >= 17 ? 'Excellent' : ($score >= 14 ? 'Très bien' : ($score >= 10 ? 'Acquis' : 'À renforcer'));
    }

    public function note(): string
    {
        return rtrim(rtrim(number_format($this->score, 1, ',', ''), '0'), ',').' / 20';
    }
}
