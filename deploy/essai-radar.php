<?php /* Essai du Radar Job EVC sur les vrais sites, sans rien enregistrer. */ require getenv('HOME').'/htdocs/evc/vendor/autoload.php'; foreach (['Lecteur', 'Analyste', 'Reglages'] as $f) { require __DIR__.'/../app/Services/Radar/'.$f.'.php'; } (require getenv('HOME').'/htdocs/evc/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\Radar\{Lecteur,Analyste};
function lire($u){$c=curl_init($u);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_FOLLOWLOCATION=>1,CURLOPT_TIMEOUT=>20,CURLOPT_USERAGENT=>'RadarJobEVC/1.0 (+https://www.ecolevirtuelledescreatifs.com)']);$r=curl_exec($c);return [curl_getinfo($c,CURLINFO_HTTP_CODE),(string)$r];}
$voir=$argv[1]??null;
foreach(Lecteur::SOURCES as $k=>[$n,$z,$u,$f]){ if($voir&&$voir!==$k)continue; [$code,$c]=lire($u); $l=Lecteur::liste($k,$c); foreach(Lecteur::RUBRIQUES[$k]??[] as $r){[$cr,$cc]=lire($r);$x=Lecteur::liste($k,$cc);echo "   + $cr ",count($x),' ',substr($r,-45),"\n";$l=array_merge($l,$x);} $l=array_values(array_column($l,null,'url')); $ok=[]; foreach($l as $o){$a=Analyste::analyser($o); if($a['score'])$ok[]=[$a['score'],implode('+',$a['formations']),$o];}
 echo "== $k $code offres=",count($l)," utiles=",count($ok),"\n";
 foreach(array_slice($ok,0,$voir?40:12) as [$s,$fo,$o]) echo "  * $s $fo ",mb_substr($o['title'],0,50),' | ',$o['company']??'?',' | ',mb_substr($o['location']??'?',0,30),"\n";
 if($voir&&$f==='html'&&$l){[$code,$h]=lire($l[0]['url']);$d=Lecteur::detail($k,$h);$d['description']=mb_strlen($d['description']??'').'c '.mb_substr(str_replace("\n",'/',$d['description']??''),0,$voir?500:110);echo '  D ',json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),"\n";}
}
