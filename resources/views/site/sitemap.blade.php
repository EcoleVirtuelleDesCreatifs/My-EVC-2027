{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
@foreach ($urls as $u)
  <url><loc>{{ $u['loc'] }}</loc><lastmod>{{ $u['lastmod'] }}</lastmod></url>
@endforeach
@foreach ($news as $n)
  <url><loc>{{ \App\Support\SiteSeo::absolute(route('site.actualite', $n, false)) }}</loc><lastmod>{{ ($n->updated_at ?? $n->published_at)->max($n->published_at)->toAtomString() }}</lastmod></url>
@endforeach
@if ($livres->isNotEmpty())
  <url><loc>{{ \App\Support\SiteSeo::absolute('/livres') }}</loc><lastmod>{{ $livres->max('updated_at')->toAtomString() }}</lastmod></url>
@foreach ($livres as $l)
  <url><loc>{{ \App\Support\SiteSeo::absolute($l->lienPublic()) }}</loc><lastmod>{{ $l->updated_at->toAtomString() }}</lastmod>@if ($l->cover_image)<image:image><image:loc>{{ \App\Support\SiteSeo::absolute($l->cover_image) }}</image:loc></image:image>@endif</url>
@endforeach
@endif
</urlset>
