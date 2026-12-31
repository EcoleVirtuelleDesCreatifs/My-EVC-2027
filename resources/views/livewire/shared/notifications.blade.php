<div wire:poll.30s.visible>
  <div class="nt-tete">
    <p class="muted mb-0">{{ $archives ? 'Les notifications que vous avez déjà ouvertes, de la plus récente à la plus ancienne.' : 'Une notification disparaît de cette liste dès que vous l’ouvrez.' }}</p>
    <div class="d-flex flex-wrap gap-2">
      @if (! $archives && $nb['nouvelles'])<button class="btn btn-ghost btn-sm d-sm-none" wire:click="toutLu"><i class="fa-solid fa-check-double"></i>Tout ranger</button>@endif
      @if ($archives)<button type="button" class="btn btn-primary btn-sm" wire:click="$set('vue', 'nouvelles')"><i class="fa-solid fa-arrow-left"></i>Nouvelles notifications ({{ $nb['nouvelles'] }})</button>
      @elseif ($nb['ouvertes'])<button type="button" class="btn btn-ghost btn-sm" wire:click="$set('vue', 'ouvertes')"><i class="fa-solid fa-box-archive"></i>Déjà ouvertes ({{ $nb['ouvertes'] }})</button>@endif
    </div>
  </div>
  <x-panel :p0="true" wire:loading.class="wire-loading" wire:target="vue">
    @forelse ($items as $g)
      @php($n = $g['n'])
      <div class="nt-ligne" wire:key="nt-{{ $n->id }}">
        <button type="button" class="row-item w-100 text-start border-0 bg-transparent {{ $archives ? '' : 'fw-sb' }}" wire:click="ouvrir('{{ $g['ids'] }}')" wire:loading.attr="disabled">
          <span class="nsq {{ $n->data['tone'] ?? 'lav' }}"><i class="fa-solid {{ $n->data['icon'] ?? 'fa-bell' }}"></i></span>
          <div class="ri-main"><div class="ri-t" style="white-space:normal">{{ $n->data['title'] ?? 'Notification' }}@if ($g['count'] > 1)<span class="badge text-bg-secondary ms-2">× {{ $g['count'] }}</span>@endif</div><div class="ri-s" style="white-space:normal">{{ $n->data['body'] ?? '' }}@if ($g['count'] > 1)<span class="muted"> — {{ $g['count'] }} notifications regroupées</span>@endif</div></div>
          <span class="small muted text-nowrap">{{ $n->created_at->diffForHumans() }}</span>
        </button>
        @if ($archives)<button type="button" class="btn btn-quiet btn-sm btn-icon" wire:click="remettre('{{ $g['ids'] }}')" title="Remettre dans la liste" aria-label="Remettre dans la liste"><i class="fa-solid fa-rotate-left"></i></button>
        @else<button type="button" class="btn btn-quiet btn-sm btn-icon" wire:click="ranger('{{ $g['ids'] }}')" title="Ranger sans ouvrir" aria-label="Ranger sans ouvrir"><i class="fa-solid fa-check"></i></button>@endif
      </div>
    @empty
      <div class="p-4"><x-empty :title="$archives ? 'Aucune notification ouverte' : 'Vous êtes à jour'" :text="$archives ? 'Les notifications ouvertes seront rangées ici.' : 'Aucune nouvelle notification. Celles que vous avez ouvertes sont dans « Déjà ouvertes ».'" /></div>
    @endforelse
  </x-panel>
  <div class="mt-3">{{ $items->links() }}</div>
</div>
