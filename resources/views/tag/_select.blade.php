{{-- select for the tags the user can choose, $selected: ids of the chosen tags, $selectId and $name: if there are two on a page,
     $tags: if not all of them can be chosen --}}
<select class="form-control show-tick" name="{{$name ?? 'tags'}}[]" id="{{$selectId ?? 'tags'}}" multiple title="Tags auswählen..." data-size="8" data-selected-text-format="count > 2" data-count-selected-text="{0} Tags ausgewählt">
    @foreach($tags ?? \App\Tag::selectable()->get() as $tag)
        {{-- data-content is inserted as HTML, so the name is escaped once more in it --}}
        <option value="{{$tag->id}}" data-content="{{'<span class="tag-dot ' . e($tag->color) . '"></span>' . e($tag->name . ($tag->internal ? ' (intern)' : ''))}}" @if(in_array($tag->id, $selected)) selected @endif>{{$tag->name}}@if($tag->internal) (intern)@endif</option>
    @endforeach
</select>
