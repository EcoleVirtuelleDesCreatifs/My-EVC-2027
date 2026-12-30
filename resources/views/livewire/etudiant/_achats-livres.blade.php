{{-- Historique des paiements de livres ($historique : App\Support\AchatsLivres). --}}
<div class="table-responsive"><table class="table align-middle mb-0 tbl-achats"><thead><tr><th>Livre</th><th>Paiement</th><th class="text-end">Montant</th><th>Statut</th><th></th></tr></thead><tbody>
  @foreach ($historique as $x)
    <tr wire:key="h-{{ $x->cle }}">
      <td data-l="Livre"><div class="lib-adm-t">@if ($x->livre)<x-book :r="$x->livre" size="xs" />@endif<div class="lr-m"><b title="{{ $x->titre }}">{{ $x->titre }}</b><small class="mono">{{ $x->reference }}</small>@if ($x->papier)<small>Livre imprimé{{ $x->quantite > 1 ? ' × '.$x->quantite : '' }}</small>@endif</div></div></td>
      <td data-l="Paiement" class="small"><div>{{ $x->date->translatedFormat('j M Y, H\hi') }}<div class="muted">{{ $x->moyen }}</div></div></td>
      <td data-l="Montant" class="text-end text-nowrap"><div><b class="fw-sb">{{ fcfa($x->total) }}</b>@if ($x->frais > 0)<div class="small muted">dont {{ fcfa($x->frais) }} de frais</div>@endif @if ($x->livraison)<div class="small muted">dont {{ fcfa($x->livraison) }} de livraison</div>@endif</div></td>
      <td data-l="Statut"><div><x-pill :tone="$x->ton">{{ $x->statut }}</x-pill>@if ($x->papier && $x->achat) <x-pill :tone="\App\Models\ResourcePurchase::LIVRAISON[$x->achat->delivery_status][1]" nodot>{{ $x->achat->etatLivraison() }}</x-pill>@endif @if ($x->essai) <x-pill tone="warn" nodot>Essai</x-pill>@endif @if ($x->message)<div class="small muted">{{ $x->message }}</div>@endif</div></td>
      <td class="table-actions">
        @if ($x->achat)
          <a class="btn btn-ghost btn-sm" href="{{ route('pdf.recu.livre', $x->achat) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>Reçu</a>
          @if ($x->livre && ! $x->papier)<a class="btn btn-primary btn-sm" href="{{ route('etudiant.ressource', $x->livre) }}"><i class="fa-solid fa-download"></i>Télécharger</a>@endif
        @elseif ($x->reprendre)
          <a class="btn btn-primary btn-sm" href="{{ $x->reprendre }}">Reprendre</a>
        @endif
      </td>
    </tr>
  @endforeach
</tbody></table></div>
