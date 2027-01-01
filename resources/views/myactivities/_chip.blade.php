{{-- button that switches one filter on or off, $query: the filters after the click --}}
<a href="{{$url}}?{{http_build_query(['season' => $season] + $query)}}" role="button" aria-pressed="{{$active ? 'true' : 'false'}}"
   class="filter-chip {{$active ? 'active ' . $color : ''}}">
    @if($active)<i class="material-icons">check</i>@else<span class="tag-dot {{$color}}"></span>@endif{{$label}}
</a>
