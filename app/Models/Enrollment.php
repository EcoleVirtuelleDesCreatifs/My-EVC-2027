<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Enrollment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ended_on' => 'date'];
    }

    /** Inscription clôturée manuellement (fin anticipée) ou par fin de session ? */
    public function terminee(): bool
    {
        return $this->status !== 'en_cours';
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function formation(): BelongsTo
    {
        return $this->belongsTo(Formation::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }
}
