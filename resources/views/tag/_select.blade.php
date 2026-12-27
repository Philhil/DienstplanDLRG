{{-- select for the tags the user can choose, $selected: ids of the chosen tags --}}
<select class="form-control show-tick" name="tags[]" id="tags" multiple title="Tags auswählen..." data-size="8">
    @foreach(\App\Tag::selectable()->get() as $tag)
        <option value="{{$tag->id}}" class="{{$tag->color}}" @if(in_array($tag->id, $selected)) selected @endif>{{$tag->name}}@if($tag->internal) (intern)@endif</option>
    @endforeach
</select>
