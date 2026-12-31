<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampagneEnvoi extends Model
{
    protected $table = 'campagne_envois';

    protected $guarded = ['id'];

    protected $casts = ['sent_at' => 'datetime'];
}
