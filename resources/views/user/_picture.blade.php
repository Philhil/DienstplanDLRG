{{-- circle with the picture of $user or the initials. $size in pixels, $detail: line below the name in the large picture,
     $static: cannot be enlarged. The initials stay behind the picture in case it cannot be loaded. --}}
@if($user)
    @php($pictureUrl = $user->pictureUrl())
    @if($pictureUrl && empty($static))
        <button type="button" class="avatar" style="--avatar-size: {{$size}}px" data-name="{{$user->first_name}} {{$user->name}}" data-detail="{{$detail ?? ''}}" aria-label="Bild von {{$user->first_name}} {{$user->name}} groß anzeigen">{{$user->initials()}}<img src="{{$pictureUrl}}" width="{{$size}}" height="{{$size}}" alt="" loading="lazy" onerror="this.remove()"></button>
    @else
        <span class="avatar" style="--avatar-size: {{$size}}px" aria-hidden="true">{{$user->initials()}}@if($pictureUrl)<img src="{{$pictureUrl}}" width="{{$size}}" height="{{$size}}" alt="" loading="lazy" onerror="this.remove()">@endif</span>
    @endif
@endif
