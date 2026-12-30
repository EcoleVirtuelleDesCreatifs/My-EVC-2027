@if ($livres->isNotEmpty())
<section class="section lv-lies">
  <div class="container">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><h2 class="title mb-0">{{ $titre }}</h2><a href="/livres" class="link-arrow">Voir tous les livres <svg class="ico"><use href="#i-arrow"/></svg></a></div>
    <div class="lv-rayon">@foreach ($livres as $r)@include('site._livre-carte')@endforeach</div>
  </div>
</section>
@endif
