@foreach ($p->reviews->sortByDesc('moment') as $r)
  <x-panel :title="\App\Models\RecoReview::MOMENTS[$r->moment]" :sub="$r->note()">
    @foreach (\App\Models\RecoReview::CRITERES as $k => [$l])<div class="reco-day-row small"><span>{{ $l }}</span><x-etoiles :note="$r->scores[$k] ?? 0" /></div>@endforeach
    <p class="small mt-3 mb-0" style="white-space:pre-line">{{ $r->comment }}</p>
  </x-panel>
@endforeach
