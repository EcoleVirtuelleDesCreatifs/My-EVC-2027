<?php
// Contrôle en lecture seule après installation, sans session ni écriture.
chdir($argv[1]); require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; ob_start();
$k = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); config(['session.driver' => 'array']);
$get = function (string $url, $u) use ($k) { auth()->setUser($u); $r = $k->handle(Illuminate\Http\Request::create($url)); return [$r->getStatusCode(), (string) $r->getContent()]; };
$admin = App\Models\User::all()->first(fn ($u) => $u->can('admin.reco') && $u->can('admin.actualites') && $u->space() === 'admin');
[$s, $h] = $get(route('admin.reco.entreprises'), $admin); $out[] = "ENTREPRISES $s, menu éditeur : ".(str_contains($h, 'Éditeur d’article') ? 'PRESENT' : 'retiré');
[$s] = $get(route('admin.actualite.nouvelle'), $admin); $out[] = "ACTUALITES, rédiger $s";
foreach (App\Models\RecoCompany::with('user', 'current.student.user')->get() as $i => $co) {
    $avant = trim(preg_replace('/\s+/u', ' ', (string) $co->description)); $apres = trim(preg_replace('/\s+/u', ' ', App\Support\ProjectBrief::text($co->presentation())));
    [$s, $h] = $get(route('admin.reco.entreprises', ['fiche' => $co->id]), $admin); $l = 'ENTREPRISE '.($i + 1)." : fiche $s, texte ".($avant === $apres ? 'conservé' : 'A VERIFIER').' ('.mb_strlen($apres).' car.)';
    if ($co->user) { [$s, $h] = $get(route('entreprise.fiche'), $co->user); $l .= ", responsable $s ".(str_contains($h, 'evcArticleEditor') ? 'éditeur ok' : 'SANS EDITEUR'); }
    if ($u = $co->current?->student->user) { [$s] = $get(route('etudiant.reco'), $u); $l .= ", étudiant $s"; }
    $out[] = $l;
}
ob_end_clean(); echo implode("\n", $out), "\nFIN\n";
