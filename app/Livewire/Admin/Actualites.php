<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\News;
use App\Support\StatsArticles;
use Livewire\Attributes\Url;

class Actualites extends Page
{
    #[Url(except: 'tous')]
    public string $etat = 'tous';

    #[Url(except: '')]
    public string $q = '';

    /** Période des lectures : semaine en cours ou précédente (du lundi au dimanche), 30 ou 90 derniers jours. */
    #[Url(as: 'lectures', except: 'semaine')]
    public string $periode = 'semaine';

    public function supprimer(int $id): void
    {
        abort_unless(auth()->user()->can('admin.actualites'), 403);
        $x = News::findOrFail($id);
        $x->delete();
        AuditLog::record('Actualité supprimée', $x->title);
        $this->toast('Actualité supprimée.');
    }

    public function render()
    {
        // Les brouillons en tête : ce sont eux qui attendent une suite.
        $tous = News::orderByRaw('published_at is null desc')->orderByDesc('published_at')->orderByDesc('id')->get();
        $groupes = [
            'tous' => ['Tous', $tous],
            'publies' => ['Publiés', $tous->filter(fn ($x) => $x->published_at && ! $x->published_at->isFuture())],
            'programmes' => ['Programmés', $tous->filter(fn ($x) => $x->published_at?->isFuture())],
            'brouillons' => ['Brouillons', $tous->whereNull('published_at')],
        ];
        $mot = mb_strtolower(trim($this->q));
        $items = ($groupes[$this->etat] ?? $groupes['tous'])[1]->when($mot !== '', fn ($c) => $c->filter(fn ($x) => str_contains(mb_strtolower($x->title.' '.$x->category.' '.$x->excerpt), $mot)));

        $p = in_array($this->periode, ['semaine', 'precedente', '30', '90'], true) ? $this->periode : 'semaine';
        $lundi = today()->startOfWeek(\Carbon\CarbonInterface::MONDAY)->subWeeks($p === 'precedente' ? 1 : 0);
        $stats = str_contains('30 90', $p) ? StatsArticles::depuis(today()->subDays((int) $p - 1)) : StatsArticles::depuis($lundi, $lundi->copy()->addDays(6));
        // Blocs du haut : semaine du lundi au dimanche et mois civil, comparés aux précédents.
        $cetteSemaine = today()->startOfWeek(\Carbon\CarbonInterface::MONDAY);
        $ceMois = today()->startOfMonth();
        $vues = fn ($du, $au) => StatsArticles::depuis($du, $au)['total'];
        $vues = ['lundi' => $cetteSemaine, 'semaine' => $vues($cetteSemaine, $cetteSemaine->copy()->addDays(6)), 'semaineAvant' => $vues($cetteSemaine->copy()->subWeek(), $cetteSemaine->copy()->subDay()),
            'mois' => $vues($ceMois, $ceMois->copy()->endOfMonth()), 
            // Le suivi par jour a commencé le 29 novembre 2026 : un mois incomplet ne sert pas de comparaison.
            'moisAvant' => $ceMois->copy()->subMonth()->gte('2026-12-01') ? $vues($ceMois->copy()->subMonth(), $ceMois->copy()->subDay()) : null];
        $parus = $groupes['publies'][1];
        $parJour = $parus->groupBy(fn ($x) => $x->published_at->toDateString())->take(7);

        return $this->page('livewire.admin.actualites', compact('items', 'tous', 'groupes', 'vues', 'stats', 'p', 'parus', 'parJour'), 'Actualités', 'Administration <span class="sep">›</span> Contenus <span class="sep">›</span> Actualités',
            '<a class="btn btn-primary t-cta" href="'.route('admin.actualite.nouvelle').'" wire:navigate><i class="fa-solid fa-pen-nib"></i>Rédiger un article</a>');
    }
}
