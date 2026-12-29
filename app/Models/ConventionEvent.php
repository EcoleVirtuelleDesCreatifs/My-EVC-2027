<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Étape franchie par une e-convention, visible par l'étudiant et l'administration. */
class ConventionEvent extends Model
{
    protected $guarded = ['id'];

    public function convention(): BelongsTo
    {
        return $this->belongsTo(Convention::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
