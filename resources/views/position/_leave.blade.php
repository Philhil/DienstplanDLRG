{{-- small button to leave the service, only for the own assignment --}}
@if($position->canBeLeftBy(Auth::user()))
    <button type="button" class="btn btn-xs btn-danger waves-effect btn-leave" positionid="{{$position->id}}" date="{{$position->service->date->isoFormat('ddd DD.MM.YY H:mm')}}" title="Austragen" aria-label="Austragen" @if(Auth::user()->hasqualification($position->qualification_id)) data-qualified @endif><i class="material-icons">delete</i></button>
@endif
