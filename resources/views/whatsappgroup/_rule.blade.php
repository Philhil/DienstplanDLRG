{{-- Regel einer Gruppe in Worten ($group) --}}
{{\App\WhatsappGroup::MODES[$group->mode]}}, Status {{$group->allow_yellow ? 'aktiv oder gelegentlich aktiv' : 'aktiv'}}@if($group->mode === \App\WhatsappGroup::MODE_RULE && $group->qualifications->isNotEmpty()), Qualifikation {{$group->qualifications->pluck('name')->implode(' oder ')}}@endif
