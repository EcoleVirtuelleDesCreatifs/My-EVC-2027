<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Zone de livraison des livres imprimés, avec ses frais ; ou point de retrait, sans adresse. */
class DeliveryZone extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['pickup' => 'boolean', 'abroad' => 'boolean', 'active' => 'boolean'];
    }

    public function scopeActives(Builder $q): Builder
    {
        return $q->where('active', true)->orderByDesc('pickup')->orderBy('fee')->orderBy('name');
    }

    public function libelle(): string
    {
        return $this->name.' — '.($this->fee ? fcfa($this->fee) : 'gratuit').($this->delay ? ' ('.$this->delay.')' : '');
    }
}
