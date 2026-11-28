<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobApplication extends Model
{
    public const STATUTS = [
        'envoyee' => 'Envoyée',
        'vue' => 'Prise en compte',
        'retenue' => 'Retenue',
        'refusee' => 'Non retenue',
    ];

    protected $fillable = ['job_offer_id', 'student_id', 'message', 'cv_path', 'cv_name', 'join_dossier_cv', 'status'];

    protected $casts = ['join_dossier_cv' => 'boolean'];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(JobOffer::class, 'job_offer_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
