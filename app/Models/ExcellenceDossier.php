<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dossier de certification EVC Excellence : notes de professionnalisme et de portfolio, alerte, décision du conseil. */
class ExcellenceDossier extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['professionnalisme' => 'array', 'portfolio' => 'array', 'decide_at' => 'datetime', 'score' => 'float'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function formation(): BelongsTo
    {
        return $this->belongsTo(Formation::class);
    }
}
