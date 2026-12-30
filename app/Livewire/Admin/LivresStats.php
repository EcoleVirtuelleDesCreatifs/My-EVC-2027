<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Support\StatsLivres;
use Livewire\Attributes\Url;

/** Livres les plus consultés, sur la vitrine et dans la bibliothèque des étudiants. */
class LivresStats extends Page
{
    /** 7, 30 ou 90 jours ; 0 = depuis le début. */
    #[Url(as: 'jours')]
    public int $periode = 30;

    #[Url(except: 'total')]
    public string $tri = 'total';

    public function render()
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $periode = in_array($this->periode, [0, 7, 30, 90], true) ? $this->periode : 30;
        $tri = in_array($this->tri, ['total', 'vitrine', 'bibliotheque', 'ventes', 'montant'], true) ? $this->tri : 'total';

        return $this->page('livewire.admin.livres-stats', ['lignes' => StatsLivres::depuis($periode ? now()->subDays($periode - 1)->startOfDay() : null)->sortByDesc($tri)->values(), 'p' => $periode, 't' => $tri],
            'Statistiques des livres', 'Administration <span class="sep">›</span> Finances <span class="sep">›</span> Statistiques des livres');
    }
}
