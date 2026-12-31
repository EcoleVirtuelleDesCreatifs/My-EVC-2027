<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Support\StatsGlobales;

/** « EVC en chiffres » : le bilan de l'école, ancienne plateforme et MY EVC réunies. */
class Chiffres extends Page
{
    public function exporter()
    {
        abort_unless(auth()->user()->can('admin.dashboard'), 403);
        $x = StatsGlobales::tout();
        $l = [['EVC en chiffres', now()->format('d/m/Y')], [], ['Indicateur', 'Valeur'], ['Projets d’étudiants', $x['projets']], ['Projets validés', $x['valides']], ['Étudiants inscrits', $x['etudiants']], ['Étudiants en cours de formation', $x['actifs']],
            ['Pays représentés', $x['pays']->count()], ['Certificats délivrés', $x['certificats']], ['Préinscriptions', $x['preinscriptions']], ['Demandes de programme', $x['programmes']], ['Abonnés aux actualités', $x['abonnes']], [],
            ['Formation', 'Étudiants', 'Projets validés', 'En cours ou à revoir', 'À faire', 'Total']];
        foreach ($x['formations'] as $f) {
            $l[] = [$f['nom'], $f['etudiants'], $f['valides'], $f['encours'] + $f['refuses'], $f['afaire'], $f['total']];
        }
        array_push($l, [], ['Pays', 'Étudiants'], ...$x['pays']->map(fn ($n, $p) => [$p, $n])->values()->all());
        array_push($l, [], ['Mois', 'Projets design', 'Projets community', 'Projets autres', 'Préinscriptions'], ...$x['mois']->map(fn ($m, $k) => [$k, $m['DG'], $m['CM'], $m['autres'], $x['inscriptionsParMois'][$k] ?? 0])->values()->all());
        $csv = collect($l)->map(fn ($r) => implode(';', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $r)))->implode("\n");

        return response()->streamDownload(fn () => print ("\xEF\xBB\xBF".$csv), 'evc-en-chiffres-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render()
    {
        abort_unless(auth()->user()->can('admin.dashboard'), 403);

        return $this->page('livewire.admin.chiffres', ['x' => StatsGlobales::tout()], 'EVC en chiffres', 'Administration <span class="sep">›</span> EVC en chiffres',
            '<button class="btn btn-ghost t-cta" wire:click="exporter"><i class="fa-solid fa-file-csv"></i>Exporter</button>');
    }
}
