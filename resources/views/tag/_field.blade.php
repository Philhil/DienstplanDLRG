{{-- form field for the tags of $object --}}
<div class="form-group">
    {{ html()->label('Tags:', 'tags') }}
    {{-- without this, removing all tags would send nothing --}}
    <input type="hidden" name="tags[]" value="">
    @include('tag._select', ['selected' => \App\Tag::ids(old('tags', $object ? $object->tags->modelKeys() : []))])
</div>
