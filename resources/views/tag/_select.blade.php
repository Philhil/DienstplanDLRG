{{-- select for the tags of the current client, $selected: ids of the chosen tags --}}
<select class="form-control show-tick" name="tags[]" id="tags" multiple title="Tags auswählen..." data-size="8">
    @foreach(\Illuminate\Support\Facades\Auth::user()->currentclient()->Tags as $tag)
        <option value="{{$tag->id}}" class="{{$tag->color}}" @if(in_array($tag->id, $selected)) selected @endif>{{$tag->name}}</option>
    @endforeach
</select>
