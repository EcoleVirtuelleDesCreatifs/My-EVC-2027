@props(['s', 'faits' => null, 'complet' => false])
{{-- Deux boutons de rappel, WhatsApp et e-mail. Le message s'adapte : projets en retard, projets à rendre, ou conditions restantes. --}}
@php($r = $s->rappel())
@if ($r)
  @php($wa = $s->rappelWhatsapp($r)) @php($dernier = $faits?->first())
  <div {{ $attributes->merge(['class' => 'rappel'.($r['retard'] ? ' retard' : '').($complet ? ' rappel-large' : '')]) }}>
    @if ($complet)
      <div class="rappel-txt"><b>{{ $r['retard'] ? ($r['n'] > 1 ? $r['n'].' projets en retard' : '1 projet en retard') : ($r['bouton'] === 'Voir mon éligibilité' ? 'Des conditions restent à remplir' : ($r['n'] > 1 ? $r['n'].' projets à rendre' : '1 projet à rendre')) }}</b>
        <ul>@foreach ($r['details'] as $k => $v)<li>{{ $k }} : {{ mb_strtolower(mb_substr($v, 0, 1)).mb_substr($v, 1) }}</li>@endforeach</ul>
        @if ($r['retard'])<p>Sans ce{{ $r['n'] > 1 ? 's' : '' }} projet{{ $r['n'] > 1 ? 's' : '' }}, le certificat ne peut pas être délivré.</p>@endif</div>
    @elseif ($r['retard'])
      <x-pill tone="bad" :nodot="true"><i class="fa-solid fa-clock"></i>{{ $r['n'] }} projet{{ $r['n'] > 1 ? 's' : '' }} en retard</x-pill>
    @endif
    <div class="rappel-b">
      @if ($wa)<a class="btn btn-wa btn-sm" href="{{ $wa }}" target="_blank" rel="noopener" wire:click="noterRappelWhatsapp({{ $s->id }})" title="Ouvrir WhatsApp avec le message de rappel prêt"><i class="fa-brands fa-whatsapp"></i>{{ $complet ? 'Rappeler par WhatsApp' : 'WhatsApp' }}</a>
      @else<span class="small muted">Numéro WhatsApp absent ou incomplet</span>@endif
      <button type="button" class="btn btn-ghost btn-sm" wire:click="rappelerMail({{ $s->id }})" wire:loading.attr="disabled" wire:target="rappelerMail({{ $s->id }})" wire:confirm="Envoyer un e-mail de rappel à {{ $s->user->name }} ({{ $s->user->email }}) ?" title="Envoyer le rappel par e-mail"><i class="fa-solid fa-envelope"></i>{{ $complet ? 'Rappeler par e-mail' : 'E-mail' }}</button>
    </div>
    @if ($dernier)<div class="small muted">Dernier rappel : {{ $dernier->created_at->translatedFormat('j M à H\hi') }}, {{ str_ends_with($dernier->action, 'WhatsApp') ? 'WhatsApp ouvert' : 'e-mail envoyé' }}{{ $complet && $dernier->user ? ' par '.$dernier->user->name : '' }}</div>@endif
  </div>
@endif
