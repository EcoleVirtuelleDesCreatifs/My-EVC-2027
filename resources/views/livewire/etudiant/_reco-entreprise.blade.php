{{-- L'entreprise : ce qu'elle est, ce qu'elle attend, comment parler en son nom. --}}
@if ($co)
@php($texte = fn ($v) => \App\Support\TexteRiche::texte($v))
<div class="rk-grille">
  <div class="stack">
    @if ($co->need || $co->objectives)<x-panel title="Votre mission">@foreach (['need' => 'Le besoin', 'objectives' => 'Les objectifs'] as $k => $l)@if ($co->$k)<section class="rk-sec"><h3>{{ $l }}</h3><x-texte :v="$co->$k" /></section>@endif @endforeach</x-panel>@endif
    @if ($co->description)<x-panel :title="'Découvrir '.$co->name"><x-texte :v="$co->description" class="reco-presentation" /></x-panel>@endif
    @if ($co->products || $co->audience)<x-panel title="Offre et clients">@foreach (['products' => 'Produits et services', 'audience' => 'Clients visés'] as $k => $l)@if ($co->$k)<section class="rk-sec"><h3>{{ $l }}</h3><x-texte :v="$co->$k" /></section>@endif @endforeach</x-panel>@endif
    @if (! collect(['need', 'objectives', 'description', 'products', 'audience'])->contains(fn ($k) => filled($co->$k)))<x-panel title="Présentation"><p class="muted mb-0">{{ $co->manager_name ?: 'Votre responsable' }} n'a pas encore présenté l'entreprise. Profitez de votre premier échange pour lui poser vos questions.</p></x-panel>@endif
    @php($consignes = collect(['description' => 'need', 'objectives' => 'objectives'])->filter(fn ($b, $a) => filled($p->$a) && $texte($p->$a) !== $texte($co->$b))->keys())
    @if ($consignes->isNotEmpty() || $p->channels)<x-panel title="Consignes de l'EVC">@if ($p->channels)<p><b>{{ $f->code === 'CM' ? 'Canaux' : 'Outils' }} :</b> {{ $p->channels }}</p>@endif @foreach ($consignes as $k)<x-texte :v="$p->$k" class="mb-2" />@endforeach</x-panel>@endif
  </div>
  <div class="stack">
    <x-panel title="Contact">
      <div class="d-flex gap-3 align-items-center mb-3">@if ($co->logoUrl())<img src="{{ $co->logoUrl() }}" alt="Logo {{ $co->name }}" class="reco-logo lg" loading="lazy">@endif<div class="min-w-0"><b>{{ $co->name }}</b><div class="small muted">{{ collect([$co->sector, $co->city])->filter()->implode(' · ') }}</div></div></div>
      <dl class="rk-dl">
        <div><dt>Responsable</dt><dd>{{ $co->manager_name }}@if ($co->manager_role)<span class="muted">, {{ $co->manager_role }}</span>@endif</dd></div>
        @foreach (['hours' => 'Horaires', 'address' => 'Adresse'] as $k => $l)@if ($co->$k)<div><dt>{{ $l }}</dt><dd>{{ $co->$k }}</dd></div>@endif @endforeach
        @if ($co->website)<div><dt>Site</dt><dd><a href="{{ $co->website }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://#', '', $co->website) }}</a></dd></div>@endif
      </dl>
      <a class="btn btn-ghost btn-sm mt-3" href="{{ $co->whatsapp() }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i>{{ $co->manager_phone }}</a>
    </x-panel>
    @if ($co->tone || $co->brand_colors || $co->to_avoid)<x-panel title="Parler en son nom">
      @if ($co->tone)<section class="rk-sec"><h3>Ton à adopter</h3><x-texte :v="$co->tone" /></section>@endif
      @if ($co->brand_colors)@php(preg_match_all('/#(?:[0-9a-f]{6}|[0-9a-f]{3})\b/i', $co->brand_colors, $hex))<section class="rk-sec"><h3>Couleurs</h3>@if ($hex[0])<div class="rk-couleurs" aria-hidden="true">@foreach (array_unique($hex[0]) as $c)<i style="background:{{ $c }}"></i>@endforeach</div>@endif<p class="mb-0">{{ $co->brand_colors }}</p></section>@endif
      @if ($co->to_avoid)<section class="rk-sec"><h3>À éviter</h3><x-texte :v="$co->to_avoid" /></section>@endif
    </x-panel>@endif
    @if ($co->documents->isNotEmpty())<x-panel title="Documents"><div class="d-flex flex-wrap gap-2">@foreach ($co->documents as $d)<a class="file-chip" href="{{ route('fichier.reco.document', $d) }}"><i class="fa-solid fa-file-arrow-down"></i>{{ $d->title }}</a>@endforeach</div></x-panel>@endif
  </div>
</div>
@else
<x-panel :title="$p->name">
  <dl class="rk-dl mb-3">@if ($p->sector)<div><dt>Secteur</dt><dd>{{ $p->sector }}</dd></div>@endif<div><dt>Début</dt><dd>{{ $p->started_on->translatedFormat('j F Y') }}</dd></div>@if ($p->channels)<div><dt>{{ $f->code === 'CM' ? 'Canaux' : 'Outils' }}</dt><dd>{{ $p->channels }}</dd></div>@endif</dl>
  <x-texte :v="$p->description" class="mb-3" />
  @if ($p->objectives)<section class="rk-sec"><h3>Objectifs</h3><x-texte :v="$p->objectives" /></section>@endif
</x-panel>
@endif
