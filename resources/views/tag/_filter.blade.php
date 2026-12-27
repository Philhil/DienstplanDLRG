{{-- filter of a list by $filterTags; with $defaultSort (label of the normal order) it can also be sorted by tag,
     with $remember (label of the link to the whole list) the list keeps the chosen tags --}}
@if(\App\Tag::selectable()->exists())
    <form method="GET" action="{{url()->current()}}" class="tag-filter">
        @isset($remember)
            <input type="hidden" name="filter" value="1">
        @endisset
        <div class="tag-filter-select">
            @include('tag._select', ['selected' => $filterTags])
        </div>
        @isset($defaultSort)
            <div class="tag-filter-select">
                <select class="form-control show-tick" name="sort">
                    <option value="">{{$defaultSort}}</option>
                    <option value="tag" @if(request()->query('sort') == 'tag') selected @endif>nach Tag</option>
                </select>
            </div>
        @endisset
        <button type="submit" class="btn btn-primary waves-effect"><i class="material-icons">filter_list</i><span>Filtern</span></button>
        @if(!empty($filterTags))
            @isset($remember)
                <div class="tag-filter-active">
                    Gefiltert nach:
                    @foreach(\App\Tag::selectable()->whereIn('id', $filterTags)->get() as $tag)
                        <span class="label tag {{$tag->color}}">{{$tag->name}}</span>
                    @endforeach
                    <a href="{{url()->current()}}?filter=1">{{$remember}}</a>
                </div>
            @else
                <a href="{{url()->current()}}" class="btn btn-default waves-effect"><i class="material-icons">clear</i><span>Zurücksetzen</span></a>
            @endisset
        @endif
    </form>
@endif
