{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
@php($abs = fn ($p) => \App\Support\SiteSeo::absolute($p))
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>
<title>Actualités de l’École Virtuelle des Créatifs</title>
<link>{{ $abs('/actualites') }}</link>
<description>Rentrées, conseils, événements et réussites de l’EVC à Abidjan et en ligne.</description>
<language>fr</language>
<atom:link href="{{ $abs('/actualites/flux.xml') }}" rel="self" type="application/rss+xml"/>
@foreach ($news as $n)
<item><title>{{ $n->title }}</title><link>{{ $abs(route('site.actualite', $n, false)) }}</link><guid isPermaLink="true">{{ $abs(route('site.actualite', $n, false)) }}</guid><pubDate>{{ $n->published_at->toRssString() }}</pubDate><category>{{ $n->category }}</category><description>{{ $n->excerpt }}</description></item>
@endforeach
</channel></rss>
