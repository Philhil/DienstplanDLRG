{{-- everybody uploads only the own picture, whoever may change $user can delete it --}}
@if(Auth::id() == $user->id || ($user->profile_picture && Auth::user()->canChangeUser($user)))
<div class="picture-form">
    @include('user._picture', ['size' => 110])
    <div>
        <p>
            <b>Profilbild</b><br>
            @if(Auth::id() == $user->id)
                Freiwillig. Sichtbar für angemeldete Mitglieder deiner Gliederungen.
            @else
                Ungeeignete Bilder kannst du löschen.
            @endif
        </p>
        @if(Auth::id() == $user->id)
            <form method="POST" action="{{ route('user.storePicture') }}" enctype="multipart/form-data">
                @csrf
                <input type="file" id="picture-file" name="picture" class="sr-only" accept="image/jpeg,image/png,image/webp" data-max-kilobytes="{{\App\ProfilePicture::MAX_KILOBYTES}}" required>
                <label for="picture-file" class="btn btn-primary waves-effect">Bild auswählen</label>
                <noscript><button type="submit" class="btn btn-success">Hochladen</button></noscript>
            </form>
        @endif
        @if($user->profile_picture)
            <form method="POST" action="{{ route('user.deletePicture', $user->id) }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-default waves-effect">Bild löschen</button>
            </form>
        @endif
        {!! $errors->first('picture', '<p class="help-block col-red" role="alert">:message</p>') !!}
    </div>
</div>
@endif
