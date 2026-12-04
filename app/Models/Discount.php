<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Discount extends Model
{
    protected $guarded = ['id'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function formation(): BelongsTo
    {
        return $this->belongsTo(Formation::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Libellé lisible de la remise : « −20 % » ou « −15 000 F ». */
    public function intitule(): string
    {
        return $this->type === 'percent' ? '−'.$this->value.' %' : '−'.fcfa($this->value);
    }
}
