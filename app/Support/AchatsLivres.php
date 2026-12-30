<?php

namespace App\Support;

use App\Models\OnlinePayment;
use App\Models\ResourcePurchase;
use App\Models\Student;
use Illuminate\Support\Collection;

/** Historique des paiements de livres d'un étudiant : essais en ligne (aboutis ou non) et achats déclarés à la main. */
class AchatsLivres
{
    public static function pour(Student $s): Collection
    {
        $enLigne = OnlinePayment::with('resource', 'purchase')->where('student_id', $s->id)->where('kind', 'livre')->get()->map(function (OnlinePayment $x) {
            [$libelle, $ton] = OnlinePayment::STATUSES[$x->status];
            $paye = $x->status === 'reussi' && $x->livemode && $x->purchase;

            return (object) ['cle' => 'p'.$x->id, 'date' => $x->paid_at ?? $x->created_at, 'livre' => $x->resource, 'titre' => $x->resource?->title ?? 'Livre retiré', 'prix' => $x->prix(), 'frais' => $x->amount - $x->prix(),
                'total' => $x->amount, 'moyen' => $x->moyen(), 'reference' => $x->reference, 'statut' => $libelle, 'ton' => $ton, 'essai' => ! $x->livemode, 'message' => $x->status === 'echoue' ? $x->message : null,
                'achat' => $paye ? $x->purchase : null, 'paye' => $paye ? $x->amount : 0, 'papier' => $x->support === 'papier', 'quantite' => $x->quantity, 'livraison' => $x->shipping,
                'reprendre' => $x->status === 'cree' && $x->checkout_url && $x->expires_at?->isFuture() ? $x->checkout_url : null];
        });
        $lies = OnlinePayment::where('student_id', $s->id)->whereNotNull('resource_purchase_id')->pluck('resource_purchase_id');
        $manuels = ResourcePurchase::with('resource')->where('student_id', $s->id)->whereNotIn('id', $lies)->get()->map(function (ResourcePurchase $a) {
            [$libelle, $ton] = ResourcePurchase::STATUSES[$a->status];
            $valide = $a->status === 'valide';

            return (object) ['cle' => 'a'.$a->id, 'date' => $a->decided_at ?? $a->updated_at, 'livre' => $a->resource, 'titre' => $a->resource->title, 'prix' => (int) $a->amount, 'frais' => 0, 'total' => (int) $a->amount,
                'moyen' => $a->method, 'reference' => $a->reference(), 'statut' => $a->status === 'en_attente' ? 'En vérification' : $libelle, 'ton' => $ton, 'essai' => false, 'message' => $a->reason,
                'achat' => $valide ? $a : null, 'paye' => $valide ? (int) $a->amount : 0, 'papier' => false, 'quantite' => 1, 'livraison' => 0, 'reprendre' => null];
        });

        return $enLigne->concat($manuels)->sortByDesc('date')->values();
    }
}
