<?php

namespace App\Support;

use App\Models\DeliveryZone;
use App\Models\Resource;
use Illuminate\Validation\ValidationException;

/** Commande d'un livre imprimé : contrôle la saisie, puis calcule le prix à partir des tarifs de l'administration. */
class CommandePapier
{
    public const MAX = 5;

    /** @return array{0: array, 1: array} [objet du paiement, livraison] */
    public static function preparer(Resource $livre, array $saisie, bool $public): array
    {
        $livre->refresh();
        if (! $livre->papierDisponible()) {
            throw ValidationException::withMessages(['quantite' => 'Ce livre imprimé est épuisé pour le moment.']);
        }
        $max = $livre->maxExemplaires();
        $zone = DeliveryZone::actives()->find((int) ($saisie['zone'] ?? 0));
        $adresse = $zone?->pickup ? 'nullable' : 'required';
        $d = validator($saisie, [
            'quantite' => 'required|integer|min:1|max:'.$max, 'zone' => ['required', fn ($a, $v, $non) => $zone || $non('Choisissez une zone de livraison.')],
            'telephone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9 ().-]{8,30}$/'], 'ville' => $adresse.'|string|max:100', 'adresse' => $adresse.'|string|max:250', 'precision' => 'nullable|string|max:300',
            'pays' => ($zone?->abroad && ! $zone->pickup ? 'required' : 'nullable').'|string|max:80',
        ], ['zone.required' => 'Choisissez une zone de livraison.', 'telephone.regex' => 'Indiquez un numéro de téléphone valide : le livreur vous appellera.', 'quantite.max' => 'Vous pouvez commander '.$max.' exemplaire'.($max > 1 ? 's' : '').' au plus.'],
            ['quantite' => 'nombre d’exemplaires', 'telephone' => 'téléphone', 'ville' => 'ville ou commune', 'adresse' => 'adresse de livraison', 'precision' => 'précisions', 'pays' => 'pays'])->validate();
        $n = (int) $d['quantite'];

        return [
            ['kind' => 'livre', 'resource_id' => $livre->id, 'support' => 'papier', 'quantity' => $n, 'shipping' => (int) $zone->fee, 'price' => $livre->prix('papier', $public) * $n + $zone->fee],
            ['zone' => $zone->name, 'retrait' => $zone->pickup, 'delai' => $zone->delay, 'telephone' => trim($d['telephone'])]
                + ($zone->pickup ? [] : ['ville' => trim($d['ville']), 'adresse' => trim($d['adresse'])] + ($zone->abroad ? ['pays' => trim($d['pays'])] : [])) + ['precision' => trim((string) ($d['precision'] ?? '')) ?: null],
        ];
    }

    /** Lignes lisibles : e-mails, administration, reçu. */
    public static function lignes(?array $l): array
    {
        return array_filter([$l['retrait'] ?? false ? 'Retrait' : 'Livraison' => $l['zone'] ?? null, 'Adresse' => implode(', ', array_filter([$l['adresse'] ?? null, $l['ville'] ?? null, $l['pays'] ?? null])),
            'Téléphone' => $l['telephone'] ?? null, 'Précisions' => $l['precision'] ?? null, 'Délai indiqué' => $l['delai'] ?? null]);
    }
}
