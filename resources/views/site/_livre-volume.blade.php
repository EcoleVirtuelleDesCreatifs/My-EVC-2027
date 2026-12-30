{{-- Livre en volume : couverture, tranche et pages. Épaisseur et couleurs : App\Support\DecorLivre. --}}
<span class="vol" @isset($nom) style="view-transition-name:{{ $nom }}" @endisset>
  <span class="vol-corps">
    <span class="vol-face">@include('site._livre-couverture')</span>
    <span class="vol-pages" aria-hidden="true"></span>
    <span class="vol-dos" aria-hidden="true"><span>{{ $r->title }}</span></span>
  </span>
</span>
