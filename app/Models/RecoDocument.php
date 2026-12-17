<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Document mis à disposition de l'étudiant par l'entreprise : logo, charte, photos, catalogue… */
class RecoDocument extends Model
{
    protected $guarded = ['id'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(RecoCompany::class, 'reco_company_id');
    }
}
