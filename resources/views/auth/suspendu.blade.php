@extends('layouts.auth')
@section('title', 'Compte suspendu')
@section('content')
<span class="d-inline-grid mb-3" style="width:56px;height:56px;place-items:center;border-radius:16px;background:var(--warn-soft);color:var(--warn);font-size:22px" aria-hidden="true"><i class="fa-solid fa-user-lock"></i></span>
<h2 class="l2-t">Votre compte est suspendu</h2>
<p class="muted mb-3">L’accès à votre espace MY EVC est momentanément fermé : cours, projets, messagerie et documents ne sont pas consultables.</p>
<p class="mb-4">Pour connaître le motif et faire réactiver votre compte, contactez la relation étudiants. Indiquez votre nom complet et votre matricule (EVC-…).</p>
<div class="d-flex flex-column gap-3">
  <a class="btn btn-primary btn-lg w-100" target="_blank" rel="noopener" href="https://wa.me/{{ \App\Models\Setting::get('whatsapp_ci') }}?text={{ rawurlencode('Bonjour EVC, mon compte MY EVC est suspendu. Mon nom et mon matricule : ') }}"><i class="fa-brands fa-whatsapp"></i>Écrire sur WhatsApp</a>
  <a class="btn btn-ghost btn-lg w-100" href="{{ route('login') }}">Revenir à la connexion</a>
</div>
@endsection
