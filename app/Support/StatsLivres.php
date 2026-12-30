<?php

namespace App\Support;

use App\Models\Resource;
use App\Models\ResourcePurchase;
use App\Models\SiteVisit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Livres les plus consultés : vitrine (visiteurs) et bibliothèque (étudiants), rapprochés des ventes. */
class StatsLivres
{
    public static function consulter(int $resourceId, int $studentId): void
    {
        rescue(fn () => DB::table('resource_views')->upsert([['resource_id' => $resourceId, 'student_id' => $studentId, 'day' => today()->toDateString(), 'views' => 1]],
            ['resource_id', 'student_id', 'day'], ['views' => DB::raw(DB::getTablePrefix().'resource_views.views + 1')]));   // une statistique ne doit jamais bloquer une page
    }

    /** @return Collection une ligne par livre vendu ou consulté, du plus consulté au moins consulté */
    public static function depuis(?Carbon $debut): Collection
    {
        $vitrine = [];
        foreach (SiteVisit::where('path', 'like', '/livres/%')->when($debut, fn ($q) => $q->where('created_at', '>=', $debut))
            ->selectRaw('path, visitor, channel, COUNT(*) as n')->groupBy('path', 'visitor', 'channel')->toBase()->get() as $v) {
            if (preg_match('#^/livres/(\d+)-#', $v->path, $m)) {
                $l = &$vitrine[(int) $m[1]];
                $l['vues'] = ($l['vues'] ?? 0) + $v->n;
                $l['visiteurs'][$v->visitor] = true;
                $l['canaux'][$v->channel] = ($l['canaux'][$v->channel] ?? 0) + $v->n;
                unset($l);
            }
        }
        $etudiants = DB::table('resource_views')->when($debut, fn ($q) => $q->where('day', '>=', $debut->toDateString()))
            ->selectRaw('resource_id, SUM(views) as vues, COUNT(DISTINCT student_id) as personnes')->groupBy('resource_id')->get()->keyBy('resource_id');
        $ventes = ResourcePurchase::where('status', 'valide')->when($debut, fn ($q) => $q->where('decided_at', '>=', $debut))->toBase()
            ->selectRaw('resource_id, SUM(quantity) as n, SUM(amount) as montant, SUM(CASE WHEN student_id IS NULL THEN 1 ELSE 0 END) as publiques')->groupBy('resource_id')->get()->keyBy('resource_id');

        return Resource::with('formations')->get()->filter(fn ($r) => $r->isPaid() || isset($ventes[$r->id]))->map(function ($r) use ($vitrine, $etudiants, $ventes) {
            $v = $vitrine[$r->id] ?? [];
            $visiteurs = count($v['visiteurs'] ?? []);
            $canaux = $v['canaux'] ?? [];
            arsort($canaux);

            return (object) ['livre' => $r, 'vitrine' => $v['vues'] ?? 0, 'visiteurs' => $visiteurs, 'canal' => array_key_first($canaux),
                'bibliotheque' => (int) ($etudiants[$r->id]->vues ?? 0), 'etudiants' => (int) ($etudiants[$r->id]->personnes ?? 0),
                'total' => ($v['vues'] ?? 0) + (int) ($etudiants[$r->id]->vues ?? 0), 'ventes' => (int) ($ventes[$r->id]->n ?? 0), 'montant' => (int) ($ventes[$r->id]->montant ?? 0),
                'conversion' => $visiteurs ? round(100 * (int) ($ventes[$r->id]->publiques ?? 0) / $visiteurs, 1) : null];
        })->sortBy([['total', 'desc'], ['ventes', 'desc']])->values();
    }
}
