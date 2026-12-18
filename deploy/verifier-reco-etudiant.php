<?php
// Contrôle en lecture seule après installation, sans session ni écriture : page RECO 60 de chaque étudiant concerné.
chdir($argv[1]); require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; ob_start();
$k = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); config(['session.driver' => 'array']);
$out = []; $ids = App\Models\RecoProject::pluck('student_id')->unique();
$out[] = 'RECO en base : '.App\Models\RecoProject::count().', entreprises : '.App\Models\RecoCompany::count();
foreach (App\Models\Student::with('user')->whereIn('id', $ids)->get()->values() as $i => $s) {
    $ouvert = App\Models\RecoProject::ouvertsPour($s->id)->isNotEmpty();
    auth()->setUser($s->user); $r = $k->handle(Illuminate\Http\Request::create(route('etudiant.reco'))); $h = (string) $r->getContent();
    $out[] = 'ETUDIANT '.($i + 1).' : '.$r->getStatusCode().($ouvert ? (substr_count($h, 'role="tabpanel"') === 4 ? ', page ok' : ', A VERIFIER') : ', RECO fermée');
}
// Sans attribution en cours, la page est rendue avec une entreprise réelle dans une transaction annulée aussitôt.
if (! App\Models\RecoProject::all()->contains(fn ($p) => $p->estOuvert()) && ($co = App\Models\RecoCompany::first())) {
    DB::beginTransaction();
    try {
        $s = App\Models\Student::with('user', 'formations')->get()->first(fn ($s) => $s->user?->status === 'actif' && $s->formations->contains('code', 'CM'));
        $f = $s->formations->firstWhere('code', 'CM');
        App\Models\RecoProject::create(['student_id' => $s->id, 'formation_id' => $f->id, 'reco_company_id' => $co->id, 'name' => 'Contrôle', 'status' => 'en_cours', 'started_on' => now()->subDays(4), 'steps' => App\Models\RecoProject::TEMPLATES['CM'], 'kpis' => []]);
        auth()->setUser($s->user->fresh()); $r = $k->handle(Illuminate\Http\Request::create(route('etudiant.reco')));
        $out[] = 'ESSAI ANNULE : '.$r->getStatusCode().(substr_count((string) $r->getContent(), 'role="tabpanel"') === 4 ? ', page ok' : ', A VERIFIER');
    } finally { DB::rollBack(); }
    $out[] = 'RECO en base après essai : '.App\Models\RecoProject::count();
}
ob_end_clean(); echo implode("\n", $out), "\nFIN\n";
