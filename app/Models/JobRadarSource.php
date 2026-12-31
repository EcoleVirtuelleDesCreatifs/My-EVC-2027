<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** État de chaque site suivi par le Radar Job EVC. */
class JobRadarSource extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'cle';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $attributes = ['active' => true, 'etat' => 'attente', 'lues' => 0, 'nouvelles' => 0];

    protected $casts = ['active' => 'boolean', 'passage_at' => 'datetime', 'pause_jusqua' => 'datetime'];
}
