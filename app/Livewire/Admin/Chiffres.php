<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Support\StatsGlobales;
use Livewire\Attributes\Url;

/** « EVC en chiffres » : le bilan de l'école depuis 2022, puis le détail par mois, 3 mois, 6 mois ou année. */
class Chiffres extends Page
{
    #[Url(as: 'periode', except: 'tout')]
    public string $periode = 'tout';

    /** Années antérieures en cours de saisie : [2023 => ['apprenants' => '400', …]]. Null = fenêtre fermée. */
    public ?array $saisie = null;

    public function choisir(string $cle): void
    {
        $this->periode = StatsGlobales::bornes($cle)[0];
    }

    public function completer(): void
    {
        $this->autoriser();
        $s = StatsGlobales::saisies();
        $this->saisie = [];
        foreach ($this->anneesASaisir() as $a) {
            $this->saisie[$a] = ['apprenants' => $s[$a]['apprenants'] ?? null, 'projets' => $s[$a]['projets'] ?? null, 'certificats' => $s[$a]['certificats'] ?? null];
        }
        $this->resetValidation();
    }

    public function enregistrer(): void
    {
        $this->autoriser();
        $this->validate(['saisie.*.*' => 'nullable|integer|min:0|max:1000000'], ['saisie.*.*' => 'Un nombre entier est attendu.']);
        $total = 0;
        foreach ($this->anneesASaisir() as $a) {
            $total += (int) ($this->saisie[$a]['apprenants'] ?? 0);
        }
        if ($total > config('historique.ecole.apprenants')) {
            $this->addError('saisie', 'Les années dépassent le total de l’école ('.number_format(config('historique.ecole.apprenants'), 0, ',', ' ').' apprenants). Vérifiez les nombres.');

            return;
        }
        foreach ($this->anneesASaisir() as $a) {
            StatsGlobales::saisir($a, array_map(fn ($k) => ($v = $this->saisie[$a][$k] ?? null) === null || $v === '' ? null : (int) $v, ['apprenants' => 'apprenants', 'projets' => 'projets', 'certificats' => 'certificats']));
        }
        $this->saisie = null;
        $this->toast('Années enregistrées.');
    }

    public function closeModal(): void
    {
        $this->saisie = null;
    }

    public function exporter()
    {
        $this->autoriser();
        $e = StatsGlobales::ecole();
        $p = StatsGlobales::periode($this->periode);
        $l = [['EVC en chiffres', now()->format('d/m/Y')], [], ['Depuis '.$e['depuis'], 'Total'], ['Apprenants', $e['apprenants']], ['Pays représentés', $e['pays']], ['Continents', count($e['continents'])], [],
            ['Période', $p['libelle']], ['Projets', $p['projets']], ['Projets validés', $p['valides']], ['Nouveaux étudiants', $p['etudiants']], ['Préinscriptions', $p['preinscriptions']], ['Certificats délivrés', $p['certificats']], [],
            ['Formation', 'Nouveaux étudiants', 'Projets', 'Validés', 'En cours ou à revoir', 'À faire']];
        foreach ($p['formations'] as $f) {
            $l[] = [$f['nom'], $f['etudiants'], $f['total'], $f['valides'], $f['encours'], $f['afaire']];
        }
        array_push($l, [], ['Mois', 'Projets design', 'Projets community', 'Projets autres'], ...$p['courbe']->map(fn ($m, $k) => [$k, $m['DG'], $m['CM'], $m['autres']])->values()->all());
        array_push($l, [], ['Année', 'Apprenants', 'Projets', 'Préinscriptions', 'Certificats']);
        foreach (StatsGlobales::annees() as $a => $v) {
            $l[] = [$a, $v['apprenants'], $v['projets'], $v['preinscriptions'], $v['certificats']];
        }
        array_push($l, [], ['Pays', 'Nouveaux étudiants'], ...$p['pays']->map(fn ($n, $k) => [$k, $n])->values()->all());
        $csv = collect($l)->map(fn ($r) => implode(';', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $r)))->implode("\n");

        return response()->streamDownload(fn () => print ("\xEF\xBB\xBF".$csv), 'evc-en-chiffres-'.($p['cle'] === 'tout' ? '' : $p['cle'].'-').now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render()
    {
        $this->autoriser();
        $x = StatsGlobales::tout();

        return $this->page('livewire.admin.chiffres', ['x' => $x, 'e' => StatsGlobales::ecole(), 'p' => StatsGlobales::periode($this->periode), 'annees' => StatsGlobales::annees(), 'moisConnus' => $x['mois']->keys()->reverse()],
            'EVC en chiffres', 'Administration <span class="sep">›</span> EVC en chiffres', '<button class="btn btn-ghost t-cta" wire:click="exporter"><i class="fa-solid fa-file-csv"></i>Exporter</button>');
    }

    private function autoriser(): void
    {
        abort_unless(auth()->user()->can('admin.dashboard'), 403);
    }

    /** Les années dont MY EVC ne connaît pas tout : jusqu'à celle où commence l'ancienne base. */
    private function anneesASaisir(): array
    {
        return range(config('historique.ecole.depuis'), (int) substr(config('historique.debut'), 0, 4));
    }
}
