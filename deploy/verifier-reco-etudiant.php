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
ob_end_clean(); echo implode("\n", $out), "\nFIN\n";
