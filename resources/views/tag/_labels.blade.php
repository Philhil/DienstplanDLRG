{{-- shows $tags as coloured labels --}}
@foreach($tags as $tag)
    <span class="label tag {{$tag->color}}">{{$tag->name}}</span>
@endforeach
