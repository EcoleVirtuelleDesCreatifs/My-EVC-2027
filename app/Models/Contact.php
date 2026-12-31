<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Contact extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['formations' => 'array', 'origines' => 'array', 'contacted_at' => 'datetime'];

    /** Origine => libellé. Un même contact peut en avoir plusieurs. */
    public const ORIGINES = ['programme' => 'Demande de programme', 'ancien_etudiant' => 'Ancien étudiant', 'import' => 'Contact importé'];

    public function scopeOrigine($q, string $o)
    {
        return $q->whereJsonContains('origines', $o);
    }
}
