@if($group->last_checked_at)
    {{$group->last_checked_at->format('d.m.Y H:i')}}@if($group->lastCheckedBy), {{$group->lastCheckedBy->first_name}} {{$group->lastCheckedBy->name}}@endif
@else
    noch nie
@endif
