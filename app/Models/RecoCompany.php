<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** Entreprise partenaire du RECO 60. Son responsable agit par un lien privé, sans compte MY EVC. */
class RecoCompany extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['access_token', 'access_hash'];

    public const PLATFORMS = ['Facebook', 'Instagram', 'TikTok', 'LinkedIn', 'YouTube', 'WhatsApp Business', 'Site web', 'Autre'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'access_token' => 'encrypted', 'last_access_at' => 'datetime'];
    }

    public function pages(): HasMany
    {
        return $this->hasMany(RecoPage::class)->orderBy('id');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(RecoProject::class)->latest('id');
    }

    /** Attribution en cours : une entreprise n'accueille qu'un étudiant à la fois. */
    public function current(): HasOne
    {
        return $this->hasOne(RecoProject::class)->whereIn('status', RecoProject::OPEN)->latest('id');
    }

    /* ---------- Lien privé du responsable ---------- */

    public static function parJeton(string $token): ?self
    {
        return strlen($token) === 48 ? static::where('access_hash', hash('sha256', $token))->first() : null;
    }

    /** Crée un nouveau lien ; l'ancien cesse aussitôt de fonctionner. */
    public function renouvelerLien(): void
    {
        $token = Str::random(48);
        $this->update(['access_token' => $token, 'access_hash' => hash('sha256', $token), 'last_access_at' => null]);
    }

    public function couperLien(): void
    {
        $this->update(['access_token' => null, 'access_hash' => null]);
    }

    public function lien(): ?string
    {
        return $this->access_hash ? route('reco.responsable', $this->access_token) : null;
    }

    /** Numéro au format wa.me ; un numéro ivoirien à 10 chiffres reçoit l'indicatif 225. */
    public function whatsapp(string $text = ''): string
    {
        $n = preg_replace('/^00/', '', preg_replace('/\D/', '', (string) $this->manager_phone));
        if (strlen($n) === 10 && str_starts_with($n, '0')) {
            $n = '225'.$n;
        }

        return 'https://wa.me/'.$n.($text !== '' ? '?text='.rawurlencode($text) : '');
    }
}
