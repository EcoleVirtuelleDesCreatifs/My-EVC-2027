@props(['note' => 0])
<span class="etoiles" role="img" aria-label="{{ $note }} sur 5">@for ($i = 1; $i <= 5; $i++)<i class="fa-{{ $i <= $note ? 'solid' : 'regular' }} fa-star" aria-hidden="true"></i>@endfor</span>
