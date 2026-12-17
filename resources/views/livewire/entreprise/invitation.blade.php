<div class="invit">
  @if ($co->declined_at)
    <x-panel><x-empty title="Merci pour votre réponse" text="Vous ne participez pas au RECO 60. Si vous changez d'avis, contactez l'École Virtuelle des Créatifs." /></x-panel>
  @elseif ($co->user_id || $co->invitationExpiree())
    <x-panel><x-empty title="Cette invitation a expiré" text="Demandez-en une nouvelle à l'École Virtuelle des Créatifs, au +225 07 47 25 95 07." /></x-panel>
  @else
    <section class="invit-hero"><span>Bonjour {{ $co->manager_name }}</span><h1>{{ $co->name }} est sélectionnée pour le RECO 60</h1>
      <p>Un étudiant de l'École Virtuelle des Créatifs travaillera gratuitement avec vous pendant 60 jours, sur les tâches que vous lui confierez.</p></section>
    <div class="u-grid u-2-1 align-items-start">
      <x-panel title="Accepter et créer votre espace">
        <form wire:submit="accepter" class="row g-3">
          <div class="col-sm-6"><label class="form-label" for="in-n">Votre nom</label><input id="in-n" class="form-control @error('name') is-invalid @enderror" wire:model="name" autocomplete="name">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-sm-6"><label class="form-label" for="in-e">Votre e-mail</label><input id="in-e" type="email" class="form-control @error('email') is-invalid @enderror" wire:model="email" autocomplete="username">@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-sm-6"><label class="form-label" for="in-p">Mot de passe</label><input id="in-p" type="password" class="form-control @error('password') is-invalid @enderror" wire:model="password" autocomplete="new-password">@error('password')<div class="invalid-feedback">{{ $message }}</div>@else<div class="small muted mt-1">8 caractères au moins, avec lettres et chiffres.</div>@enderror</div>
          <div class="col-sm-6"><label class="form-label" for="in-c">Confirmer le mot de passe</label><input id="in-c" type="password" class="form-control" wire:model="password_confirmation" autocomplete="new-password"></div>
          <div class="col-12"><label class="form-check"><input type="checkbox" class="form-check-input" wire:model="accord"><span class="form-check-label">J'accepte d'accueillir un étudiant pendant 60 jours, de lui donner des tâches et de l'évaluer.</span></label>@error('accord')<div class="small text-danger">{{ $message }}</div>@enderror</div>
          <div class="col-12"><button class="btn btn-primary btn-lg" type="submit" wire:loading.attr="disabled" wire:target="accepter">Accepter l'invitation</button></div>
        </form>
      </x-panel>
      <div class="stack">
        <x-panel title="Votre rôle"><ol class="reco-steps">@foreach (['Présenter votre entreprise' => 'Activité, pages, objectifs, logo', 'Donner des tâches' => 'Publications, visuels, messages…', 'Confirmer le travail' => 'Et les jours de présence', 'Noter l\'étudiant' => 'À mi-parcours et à la fin'] as $t => $d)<li><span class="rs-n">{{ $loop->iteration }}</span><div><b class="small">{{ $t }}</b><div class="small muted">{{ $d }}</div></div></li>@endforeach</ol></x-panel>
        @if (! $refus)<button class="btn btn-quiet" wire:click="$set('refus', true)">Je ne souhaite pas participer</button>
        @else<x-panel title="Refuser l'invitation"><label class="form-label" for="in-m">Motif <span class="small muted">(facultatif)</span></label><input id="in-m" class="form-control mb-3" wire:model="motif"><button class="btn btn-ghost" wire:click="refuser">Confirmer le refus</button></x-panel>@endif
      </div>
    </div>
  @endif
</div>
