{{-- names of the participants $training_users --}}
@forelse($training_users as $training_user)
    <span class="badge bg-green m-t-5">{{$training_user->user?->first_name}} {{$training_user->user?->name}}</span>
@empty
    <span class="text-muted">niemand</span>
@endforelse
