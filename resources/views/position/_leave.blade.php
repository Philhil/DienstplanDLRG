{{-- own assignment: button to leave the service, or until when it was possible --}}
@if($position->canBeLeftBy(Auth::user()))
    <button type="button" class="btn btn-default waves-effect btn-leave" positionid="{{$position->id}}" date="{{$position->service->date->isoFormat('ddd DD.MM.YY H:mm')}}" @if(Auth::user()->hasqualification($position->qualification_id)) data-qualified @endif><i class="material-icons">event_busy</i>
        Austragen
    </button>
@elseif($position->user_id == Auth::id() && $position->service->leavingIsTooLate())
    <br><small class="text-muted" style="white-space: normal">Austragen war bis {{$position->service->leavableUntil()->format('d.m.Y')}} möglich. Bitte melde dich bei <a href="mailto:{{$position->service->client->mailReplyAddress}}">deiner Gliederung</a>.</small>
@endif
