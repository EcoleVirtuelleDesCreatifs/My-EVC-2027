<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampagneEnvoi extends Model
{
    protected $table = 'campagne_envois';

    protected $guarded = ['id'];

    public function campagne()
    {
        return $this->belongsTo(Campagne::class);
    }

    protected $casts = ['sent_at' => 'datetime'];
}
