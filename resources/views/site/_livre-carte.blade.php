<article class="lv-carte">
  <div class="lv-couv">@include('site._livre-couverture')</div>
  <h3><a href="{{ $r->lienPublic() }}">{{ $r->title }}</a></h3>
  @if ($r->papier())<p class="lv-formats">Livre {{ $r->formatsVendus() }}</p>@endif
  <p class="lv-resume">{{ $r->description }}</p>
  <div class="lv-pied"><b>{{ $r->prixAffiche(true) }}</b><span class="btn btn-evc btn-sm" aria-hidden="true">Acheter</span></div>
</article>
