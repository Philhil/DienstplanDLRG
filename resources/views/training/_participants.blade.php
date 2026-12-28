{{-- names of the participants $training_users --}}
@forelse($training_users as $training_user)
    <span class="badge badge-person bg-green m-t-5">@include('user._picture', ['user' => $training_user->user, 'size' => 22]) {{$training_user->user?->first_name}} {{$training_user->user?->name}}</span>
@empty
    <span class="text-muted">niemand</span>
@endforelse
