@if ($r->cover_image)<img src="{{ $r->cover_image }}" alt="Couverture : {{ $r->title }}" loading="lazy" decoding="async">
@else @php([$fond, $accent] = $r->cover())<div class="lv-aplat" style="background:{{ $fond }};color:{{ $accent }}" aria-hidden="true"><i></i>{{ $r->coverTitle() }}</div>@endif
