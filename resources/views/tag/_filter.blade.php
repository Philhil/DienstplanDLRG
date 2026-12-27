{{-- filter of a list by $filterTags; with $defaultSort (label of the normal order) it can also be sorted by tag,
     with $remember (label of the link to the whole list) the list keeps the chosen tags --}}
@if(\App\Tag::selectable()->exists())
    <form method="GET" action="{{url()->current()}}" class="clearfix tag-filter">
        @isset($remember)
            <input type="hidden" name="filter" value="1">
        @endisset
        <div class="col-lg-4 col-md-5 col-sm-6 col-xs-12">
            @include('tag._select', ['selected' => $filterTags])
        </div>
        @isset($defaultSort)
            <div class="col-lg-3 col-md-3 col-sm-6 col-xs-12">
                <select class="form-control show-tick" name="sort">
                    <option value="">{{$defaultSort}}</option>
                    <option value="tag" @if(request()->query('sort') == 'tag') selected @endif>nach Tag</option>
                </select>
            </div>
        @endisset
        <div class="col-lg-4 col-md-4 col-sm-12 col-xs-12">
            <button type="submit" class="btn btn-primary waves-effect"><i class="material-icons">filter_list</i><span>Filtern</span></button>
            @if(!empty($filterTags))
                <a href="{{url()->current()}}{{isset($remember) ? '?filter=1' : ''}}" class="btn btn-default waves-effect"><i class="material-icons">clear</i><span>Zurücksetzen</span></a>
            @endif
        </div>
    </form>
    @if(isset($remember) && !empty($filterTags))
        <p>
            Gefiltert nach:
            @foreach(\App\Tag::selectable()->whereIn('id', $filterTags)->get() as $tag)
                <span class="label tag {{$tag->color}}">{{$tag->name}}</span>
            @endforeach
            &ndash; <a href="{{url()->current()}}?filter=1">{{$remember}}</a>
        </p>
    @endif
@endif
