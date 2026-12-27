@extends('_layouts.application')

@section('content')
    <h1>Fortbildung Historie</h1>
    @include('tag._filter')
    @if($trainings->isEmpty())
        {{empty($filterTags) ? 'Noch keine vergangenen Fortbildungen' : 'Keine vergangenen Fortbildungen mit diesen Tags'}}
    @endif
    {{ $trainings->links() }}

    @foreach($trainings as $training)
        @php($participants = $training->training_users->groupBy('position_id'))
        <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
            <span class="anchor" id="training{{$training->id}}"></span>
            <div class="card">
                <div class="header header-with-tags bg-blue-grey">
                    <h2 data-toggle="collapse" data-target="#card_{{$training->id}}">
                        <span class="glyphicon {{Browser::isDesktop() ? 'glyphicon-collapse-up' : 'glyphicon-collapse-down'}} float-left"></span>
                        {{$training->date->isoFormat('ddd  DD.MM.YY H:mm')}} Uhr @if(!empty($training->dateEnd)) - {{$training->dateEnd->isoFormat('DD.MM.YY H:mm')}} Uhr @endif
                        <small>{{$training->title}}</small>
                        @if(!empty($training->location)) <small>{{$training->location}}</small> @endif
                        <small>Teilnehmer: {{$training->training_users->unique('user_id')->count()}}</small>
                    </h2>
                    @if($training->tags->isNotEmpty())
                        <div class="header-tags">@include('tag._labels', ['tags' => $training->tags])</div>
                    @endif

                    <ul class="header-dropdown m-r--5">
                        <li class="dropdown">
                            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">
                                <i class="material-icons">more_vert</i>
                            </a>
                            <ul class="dropdown-menu pull-right">
                                <li><a href="{{action('TrainingController@edit', $training->id)}}" class="waves-effect waves-block"><i class="material-icons">mode_edit</i>Bearbeiten</a></li>
                            </ul>
                        </li>
                    </ul>
                </div>
                <div class="body collapse @if(Browser::isDesktop()) in @endif" id="card_{{$training->id}}">
                    <div class="table-responsive"><table class="table table-bordered">
                        <thead><tr><th>Position</th><th>Teilnehmer</th></tr></thead>
                        <tbody>
                        @foreach($training->positions as $position)
                            <tr>
                                <td>{{$position->qualification?->name ?? 'Alle'}} @if($position->comment) <small class="text-muted">({{$position->comment}})</small> @endif</td>
                                <td>@include('training._participants', ['training_users' => $participants->get($position->id, collect())])</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                </div>
            </div>
        </div>
    @endforeach

    {{ $trainings->links() }}
@endsection

@section('post_body')
    <script>
        $('.collapse').on('shown.bs.collapse', function(){
            $(this).parent().find(".glyphicon-collapse-down").removeClass("glyphicon-collapse-down").addClass("glyphicon-collapse-up");
        }).on('hidden.bs.collapse', function(){
            $(this).parent().find(".glyphicon-collapse-up").removeClass("glyphicon-collapse-up").addClass("glyphicon-collapse-down");
        });
    </script>
@endsection
