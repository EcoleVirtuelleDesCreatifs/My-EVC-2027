<?php
// Contrôle en lecture seule après installation : lance les pages en tant qu'administrateur, sans session ni écriture.
chdir($argv[1]); require 'vendor/autoload.php'; $app = require 'bootstrap/app.php';
ob_start();
$k = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['session.driver' => 'array']);
$admin = App\Models\User::all()->first(fn ($u) => $u->can('admin.actualites') && $u->space() === 'admin');
$get = function (string $url, $u) use ($k) { $u ? auth()->setUser($u) : auth()->forgetGuards(); $r = $k->handle(Illuminate\Http\Request::create($url, 'GET', [], [], [], ['HTTP_USER_AGENT' => 'controle-bot'])); return [$r->getStatusCode(), (string) $r->getContent()]; };
$out = []; $n = App\Models\News::count(); $avant = App\Models\News::sum('views');
[$s, $h] = $get(route('admin.actualites'), $admin); $out[] = "LISTE $s, ".substr_count($h, 'ri-main').' articles sur '.$n;
[$s, $h] = $get(route('admin.actualite.nouvelle'), $admin); $out[] = "EDITEUR $s, ".(str_contains($h, 'evcArticleEditor') ? 'ok' : 'ABSENT');
$ok = $pub = 0; $total = 0;
foreach (App\Models\News::all() as $x) {
    [$s] = $get(route('admin.actualite.modifier', $x->id), $admin); $ok += $s === 200;
    if ($x->published_at?->isPast()) { $total++; [$s, $h] = $get(route('site.actualite', $x), null); $pub += $s === 200 && str_contains($h, $x->bodyHtml()); }
}
$out[] = "MODIFIER $ok/$n"; $out[] = "PUBLIC $pub/$total"; $out[] = 'LECTEURS inchangés : '.($avant == App\Models\News::sum('views') ? 'oui' : 'NON');
ob_end_clean(); echo implode("\n", $out), "\nFIN\n";
