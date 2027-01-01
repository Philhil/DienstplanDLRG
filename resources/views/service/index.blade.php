@extends('_layouts.application')

@section('head')
@endsection

@section('content')
    @include('tag._filter', ['remember' => 'alle Dienste anzeigen'])
    @if(count($services) == 0)
        {{empty($filterTags) ? 'Aktuell keine Dienste' : 'Aktuell keine Dienste mit diesen Tags'}}
    @endif
    @foreach($services as $service)
        <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
            <span class="anchor" id="service{{$service->id}}"></span>
            <div class="card">
                <div class="header header-with-tags @if(in_array($service->id, $servicesHoliday)) bg-grey @endif ">
                    <h2 data-toggle="collapse" data-target="#card_{{$service->id}}">
                        @if(Browser::isDesktop() && !in_array($service->id, $servicesHoliday))
                            <span class="glyphicon glyphicon-collapse-up float-left"></span>
                        @else
                            <span class="glyphicon glyphicon-collapse-down float-left"></span>
                            @if($service->openpositions_required_count > 0)<span class="badge bg-red">{{$service->openpositions_required->count()}}</span>@endif
                        @endif

                        {{$service->date->isoFormat('ddd  DD.MM.YY H:mm')}} Uhr @if(!empty($service->dateEnd)) - {{$service->dateEnd->isoFormat('DD.MM.YY H:mm')}} Uhr @endif
                        <small>{{$service->comment}}</small>
                        @if(!empty($service->location)) <small>{{$service->location}}</small> @endif
                    </h2>
                    {{-- narrow: below the date, wide: next to the menu. With holiday icon and menu more room is needed --}}
                    @if($service->tags->isNotEmpty())
                        <div class="header-tags @if(in_array($service->id, $servicesHoliday) && $isAdmin) header-tags-two-icons @endif">@include('tag._labels', ['tags' => $service->tags])</div>
                    @endif

                    <ul class="header-dropdown m-r--5">
                        @if(in_array($service->id, $servicesHoliday))
                        <li><i class="material-icons">beach_access</i></li>
                        @endif
                        @if($isAdmin || !in_array($service->id, $servicesHoliday))
                        <li class="dropdown">
                            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">
                                <i class="material-icons">more_vert</i>
                            </a>
                            <ul class="dropdown-menu pull-right">
                                @if(!in_array($service->id, $servicesHoliday))
                                    <li><a href="{{action('HolidayController@storeService', [$service->id])}}" class="bg-grey waves-effect waves-block"><i class="material-icons">beach_access</i>Keine Zeit</a></li>
                                @endif
                                @if($isAdmin || $service->is_service_focal)
                                <li><a href="{{action('ServiceController@createServiceInformation', $service->id) }}" class=" waves-effect waves-block"><i class="material-icons">campaign</i>Helfer informieren</a></li>
                                @endif
                                @if($isAdmin)
                                <li><a href="{{action('ServiceController@edit', $service->id) }}" class=" waves-effect waves-block"><i class="material-icons">mode_edit</i>Bearbeiten</a></li>
                                <li><a href="{{action('ServiceController@delete', $service->id) }}" class=" waves-effect waves-block"><i class="material-icons">delete</i> Löschen</a></li>
                                @endif
                            </ul>
                        </li>
                        @endif
                    </ul>

                </div>
                <div class="body collapse @if(Browser::isDesktop() && !in_array($service->id, $servicesHoliday)) in @endif" id="card_{{$service->id}}" data-subscribe="{{$service->hastoauthorize ? 'Melden' : 'Eintragen'}}" @if($service->canBeLeft()) data-leave="{{$service->date->isoFormat('ddd DD.MM.YY H:mm')}}" @endif>

                    @if(Browser::isDesktop())
{{-- Start Desktop --}}
                        <div class="table-responsive table-bordered">
                            <table class="table">
                                <tr>
                                    @foreach($service->positions as $position)
                                        <th>
                                            <span @if($position->requiredposition) class="font-underline"@endif>{{$position->qualification->name}}</span>
                                            @if($position->service_focal)
                                                <i class="material-icons" style="font-size: 16px; vertical-align: middle; color: #555;" title="Dienstverantwortlicher">groups_2</i>
                                            @endif
                                        </th>
                                    @endforeach
                                </tr>
                                <tr>

                                    @foreach($service->positions as $position)
                                        <td>
                                            {{-- show candidates if nobody is approved --}}
                                            @if(!isset($position->user))
                                                @if($isAdmin)
                                                    @foreach($position->candidatures as $candidate)
                                                        <row>
                                                            <div class="col-md-12">
                                                                <span class="badge badge-person bg-orange">
                                                                    @include('user._picture', ['user' => $candidate->user, 'size' => 22, 'detail' => $position->qualification->name]) {{$candidate->user->first_name}} {{$candidate->user->name}}
                                                                    <button type="button" class="btn btn-xs bg-green btn-authorize" positionid="{{$position->id}}" candidateid="{{$candidate->id}}"><i class="material-icons">check</i></button>
                                                                </span>
                                                            </div>
                                                        </row>
                                                    @endforeach
                                                @else
                                                    <span class="badge bg-orange">{{count($position->candidatures)}}</span>
                                                @endif
                                            @endif
                                            @if(isset($position->user))
                                                <span class="badge badge-person @if($position->user->id == $user->id) bg-light-green @else bg-green @endif">
                                                    @include('user._picture', ['user' => $position->user, 'size' => 22, 'detail' => $position->qualification->name]) {{$position->user->first_name}} {{$position->user->name}}
                                                    @include('position._leave')
                                                </span>
                                                @if(($isAdmin || $service->is_service_focal) && !empty($position->user->mobilenumber) && $position->user->id != $user->id )
                                                    <br><span style="color:#555; font-size:13px; padding-top:3px; display:inline-block;">{{$position->user->mobilenumberText()}}</span>
                                                @endif
                                                @include('position._leave_hint')
                                                {{-- user has a Candidature for that pos --}}
                                            @elseif($position->candidatures->contains('user', Auth::user()))
                                                <button type="button" class="btn bg-orange waves-effect btn-unsubscribe" positionid="{{$position->id}}"><i class="material-icons">check_circle</i>
                                                    Meldung zurückziehen
                                                </button>
                                                {{-- Has user this qualification? and Has user NOT already a Position at this service --}}
                                            @elseif($user->qualifications->contains('id', $position->qualification->id) && !$service->positions->contains('user', Auth::user()))
                                                <button type="button" class="btn bg-deep-orange waves-effect btn-subscribe" positionid="{{$position->id}}"><i class="material-icons">touch_app</i>
                                                    @if($service->hastoauthorize) Melden
                                                    @else Eintragen
                                                    @endif
                                                </button>
                                            @else
                                                <button type="button" class="btn bg-deep-orange waves-effect btn-subscribe" positionid="{{$position->id}}" @if($user->qualifications->contains('id', $position->qualification->id)) data-qualified @endif disabled><i class="material-icons">touch_app</i>
                                                    @if($service->hastoauthorize) Melden
                                                    @else Eintragen
                                                    @endif
                                                </button>
                                            @endif
                                            @if($position->comment)
                                                <br>
                                                <smal>({{$position->comment}})</smal>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            </table>
                        </div>
{{-- End Desktop--}}
                    @else
{{-- Start Mobile--}}
                        <div class="row display-flex container-fluid">

                            @foreach($service->positions as $position)
                                <div class="col-xs-12 col-sm-4 col-md-3 col-lg-2">
                                    <div class="panel panel-default">

                                        <b>
                                            <span @if($position->requiredposition) class="font-underline"@endif>{{$position->qualification->name}}</span>
                                            @if($position->service_focal)
                                                <i class="material-icons" style="font-size: 16px; vertical-align: middle; color: #FFD700;" title="Dienstverantwortlicher">emoji_events</i>
                                            @endif
                                        </b>
                                        <div class="panel-body">

                                            {{-- show candidates if nobody is approved --}}
                                            @if(!isset($position->user))
                                                @if($isAdmin)
                                                    @foreach($position->candidatures as $candidate)
                                                        <row>
                                                            <div class="col-md-12">
                                                                <span class="badge badge-person bg-orange">
                                                                    @include('user._picture', ['user' => $candidate->user, 'size' => 22, 'detail' => $position->qualification->name]) {{$candidate->user->first_name}} {{$candidate->user->name}}
                                                                    <button type="button" class="btn btn-xs bg-green btn-authorize" positionid="{{$position->id}}" candidateid="{{$candidate->id}}"><i class="material-icons">check</i></button>
                                                                </span>
                                                            </div>
                                                        </row>
                                                    @endforeach
                                                @else
                                                    <span class="badge bg-orange">{{count($position->candidatures)}}</span>
                                                @endif
                                            @endif
                                            @if(isset($position->user))
                                                <span class="badge badge-person @if($position->user->id == $user->id) bg-light-green @else bg-green @endif">
                                                    @include('user._picture', ['user' => $position->user, 'size' => 22, 'detail' => $position->qualification->name]) {{$position->user->first_name}} {{$position->user->name}}
                                                    @include('position._leave')
                                                </span>
                                                @if($isAdmin && !empty($position->user->mobilenumber))
                                                    <br><span style="color:#555; font-size:13px; padding-top:3px; display:inline-block;">{{$position->user->mobilenumberText()}}</span>
                                                @endif
                                                @include('position._leave_hint')
                                                {{-- user has a Candidature for that pos --}}
                                            @elseif($position->candidatures->contains('user', Auth::user()))
                                                <button type="button" class="btn bg-orange waves-effect btn-unsubscribe" positionid="{{$position->id}}"><i class="material-icons">check_circle</i>
                                                    Meldung zurückziehen
                                                </button>
                                                {{-- Has user this qualification? and Has user NOT already a Position at this service --}}
                                            @elseif($user->qualifications->contains('id', $position->qualification->id) && !$service->positions->contains('user', Auth::user()))
                                                <button type="button" class="btn bg-deep-orange waves-effect btn-subscribe" positionid="{{$position->id}}"><i class="material-icons">touch_app</i>
                                                    @if($service->hastoauthorize) Melden
                                                    @else Eintragen
                                                    @endif
                                                </button>
                                            @else
                                                <button type="button" class="btn bg-deep-orange waves-effect btn-subscribe" positionid="{{$position->id}}" @if($user->qualifications->contains('id', $position->qualification->id)) data-qualified @endif disabled><i class="material-icons">touch_app</i>
                                                    @if($service->hastoauthorize) Melden
                                                    @else Eintragen
                                                    @endif
                                                </button>
                                            @endif
                                            @if($position->comment)
                                                <br>
                                                <smal>({{$position->comment}})</smal>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                            @endforeach

                        </div>
{{-- end mobile --}}
                    @endif
                </div>
            </div>
        </div>
    @endforeach

@endsection

@section('post_body')
    <template id="own-name"><span class="badge badge-person bg-light-green">@include('user._picture', ['size' => 22]) {{$user->first_name}} {{$user->name}}</span></template>
    @include('position._leave_script')
    <script>
        $( document ).ready(function() {
            $('.card').on('left', '.btn-leave', function () {
                var card = $(this).closest('.collapse'), button = $(this);
                var subscribe = $('<button type="button" class="btn bg-deep-orange waves-effect btn-subscribe" positionid="'+button.attr('positionid')+'" disabled><i class="material-icons">touch_app</i> '+card.attr('data-subscribe')+'</button>');
                if (button.is('[data-qualified]')) {
                    subscribe.attr('data-qualified', '');
                }
                //the name with the button, the comment of the position after it stays
                button.closest('.badge').replaceWith(subscribe);
                subscribe.prevAll().remove();

                //no other position in this service: the user can apply again
                if (card.find('.bg-light-green').length == 0) {
                    card.find('.btn-subscribe[data-qualified]').prop('disabled', false);
                }
            });

            $('.card').on('click', '.btn-subscribe', function () {
                $.ajax({
                    type: "POST",
                    url: '/position/'+$(this).attr('positionid')+'/subscribe',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    success : function(data){
                        if (data == "false") {
                            showNotification("alert-warning", "Fehler beim speichern der Zuordnung", "top", "center", "", "");
                        } else {
                            showNotification("alert-success", "Zuordnung gespeichert", "top", "center", "", "");

                            tr = $(".btn-subscribe[positionid="+data.id+"]").parent();
                            $(".btn-subscribe[positionid="+data.id+"]").remove();

                            //assigned without authorization
                            if (data.user_id) {
                                $(tr).html($('#own-name').html());
                                var leave = $(tr).closest('.collapse').attr('data-leave');
                                if (leave) {
                                    $(tr).find('.badge').append(' <button type="button" class="btn btn-xs btn-danger waves-effect btn-leave" positionid="'+data.id+'" date="'+leave+'" title="Austragen" aria-label="Austragen" data-qualified><i class="material-icons">delete</i></button>');
                                }
                            } else {
                                $(tr).html('<button type="button" class="btn bg-orange waves-effect btn-unsubscribe" positionid="'+data.id+'"><i class="material-icons">check_circle</i>Meldung zurückziehen</button>');
                            }
                        }
                    }
                });
            });

            $('.card').on('click', '.btn-unsubscribe', function () {
                $.ajax({
                    type: "POST",
                    url: '/position/'+$(this).attr('positionid')+'/unsubscribe',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    success : function(pos_id){
                        if (pos_id == "false") {
                            showNotification("alert-warning", "Fehler beim speichern der Zuordnung", "top", "center", "", "");
                        } else {
                            showNotification("alert-success", "Meldung zurückgenommen", "top", "center", "", "");

                            tr = $(".btn-unsubscribe[positionid="+pos_id+"]").parent();
                            $(".btn-unsubscribe[positionid="+pos_id+"]").remove();

                            $(tr).html('<button type="button" class="btn bg-deep-orange waves-effect btn-subscribe" positionid="'+pos_id+'"><i class="material-icons">touch_app</i>Melden</button>');
                        }
                    }
                });
            });

            @if($isAdmin)
            $('.btn-authorize').on('click', function () {
                $(this).parent().attr("positionid", $(this).attr('positionid'));
                $(this).remove();

                $.ajax({
                    type: "POST",
                    url: '/position/'+$(this).attr('candidateid')+'/authorize',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    success : function(data){
                        if (data == "false") {
                            showNotification("alert-warning", "Fehler beim freigeben", "top", "center", "", "");
                            $("span[positionid="+data.id+"]").removeAttr('positionid')
                        } else {
                            showNotification("alert-success", "Zuordnung freigegeben", "top", "center", "", "");

                            //remove unsubscripe btn (if admin is a candidate)
                            $(".btn-unsubscribe[positionid="+data.id+"]").remove();

                            //remove all authorize
                            $($(".btn-authorize[positionid="+data.id+"]").closest('row')).remove();

                            //remove all btn-subscribe
                            $(".btn-subscribe[positionid="+data.id+"]").remove();

                            //set authorized green
                            if(data.user_id == {{\Illuminate\Support\Facades\Auth::user()->id}}) {
                                $("span[positionid="+data.id+"]").removeClass('bg-orange').addClass('bg-light-green');
                            } else {
                                $("span[positionid="+data.id+"]").removeClass('bg-orange').addClass('bg-green');
                            }
                        }
                    }
                });
            });
            @endif
        });


        $('.collapse').on('shown.bs.collapse', function(){
            $(this).parent().find(".glyphicon-collapse-down").removeClass("glyphicon-collapse-down").addClass("glyphicon-collapse-up");
        }).on('hidden.bs.collapse', function(){
            $(this).parent().find(".glyphicon-collapse-up").removeClass("glyphicon-collapse-up").addClass("glyphicon-collapse-down");
        });
    </script>
@endsection