<div wire:poll.15s="actualiser" class="student-alerts" aria-live="polite" aria-relevant="additions removals">
  @if ($total)
    <section aria-label="Nouveautés et prochaines actions" class="sa-panel mb-4">
      <div class="sa-heading">
        <h2><i class="fa-regular fa-bell" aria-hidden="true"></i> Du nouveau pour vous <span>{{ $total }}</span></h2>
        <a href="{{ route('myevc.notifications') }}" wire:navigate aria-label="Toutes mes notifications">Tout voir</a>
      </div>
      @foreach ($items as $item)
        <article class="sa-row" wire:key="alerte-{{ $item['id'] }}">
          <div class="sa-txt">
            <h3>{{ $item['title'] }} <time datetime="{{ $item['date']->toAtomString() }}">{{ $item['date']->diffForHumans() }}</time></h3>
            <p class="sa-message">{{ \Illuminate\Support\Str::limit($item['body'], 220) }}</p>
            <p class="sa-instruction">{{ $item['instruction'] }}</p>
          </div>
          <div class="sa-actions">
            <button type="button" class="btn btn-primary btn-sm" wire:click="ouvrir('{{ $item['id'] }}')" wire:loading.attr="disabled">{{ $item['action'] }}</button>
            <button type="button" class="sa-lu" wire:click="marquerLue('{{ $item['id'] }}')" wire:loading.attr="disabled" title="Marquer comme lue" aria-label="Marquer comme lue : {{ $item['title'] }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
          </div>
        </article>
      @endforeach
    </section>
  @endif
</div>
