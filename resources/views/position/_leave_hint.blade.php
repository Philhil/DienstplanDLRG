{{-- own assignment that can no longer be left: until when it was possible --}}
@if($position->user_id == Auth::id() && $position->service->leavingIsTooLate())
    <br><small class="text-muted" style="white-space: normal">Austragen war bis {{$position->service->leavableUntil()->format('d.m.Y')}} möglich. Bitte melde dich bei <a href="mailto:{{$position->service->client->mailReplyAddress}}">deiner Gliederung</a>.</small>
@endif
