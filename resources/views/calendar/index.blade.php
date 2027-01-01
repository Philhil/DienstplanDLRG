@extends('_layouts.application')

@section('head')
    <link href="/plugins/fullcalendar/css/main.css" rel="stylesheet" />
    <script src="/plugins/fullcalendar/js/main.min.js"></script>
    <script src="/plugins/fullcalendar/locales/de.js"></script>
@endsection

@section('content')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>Kalender</h2>
                @if($isAdmin || $isTrainingEditor)
                <ul class="header-dropdown m-r--5">
                    <a href="{{action('CalendarController@create')}}">
                        <button type="button" class="btn btn-success waves-effect">
                            <i class="material-icons">playlist_add</i>
                            <span>Termin Hinzufügen</span>
                        </button>
                    </a>
                </ul>
                @endif
            </div>
            <div class="container">
                <div id='calendar'></div>
            </div>
            <br>
        </div>
    </div>

@endsection

@section('post_body')
    <script>
        $(document).ready(function () {
            var calendarEl = document.getElementById('calendar');
            var calendar = new FullCalendar.Calendar(calendarEl, {
                locale: 'de',
                @if(Browser::isDesktop())
                initialView: 'dayGridMonth',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridDay,listMonth',
                },
                @else
                initialView: 'listMonth',
                headerToolbar: {
                    left: 'prev,next',
                    center: 'title',
                    right: 'listMonth',
                },
                @endif
                weekNumbers: true,
                firstDay: 1,
                //navLinks: true, // can click day/week names to navigate views
                dayMaxEvents: true, // allow "more" link when too many events
                eventClick: function(event) {
                    if(event.event.id) {
                        switch (event.event.groupId) {
                            @if($isAdmin || $isTrainingEditor)
                            case "calendar":
                                window.location.href='/calendar/'+event.event.id+'/edit';
                                break;
                            @endif
                            case "training":
                                window.location.href='training#training'+event.event.id;
                                break;
                            case "service":
                                window.location.href='service#service'+event.event.id;
                                break;
                        }
                    }
                },
                eventSources: [
                    {
                        events: @json($calendars),
                    },
                    {
                        events: @json($trainings),
                        color: '#607D8B',
                    },
                    {
                        events: @json($services_of_user),
                        color: '#F44336',
                        textColor: 'black'
                    },
                    {
                        events: @json($services_without_user),
                        color: '#c0c0c0',
                        textColor: 'black'
                    },
                ]
            });
            calendar.render();
        });
    </script>
@endsection