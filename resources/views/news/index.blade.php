@extends('_layouts.application')

@section('head')
@endsection

@section('content')
    @include('tag._filter', ['defaultSort' => 'nach Datum'])

    @foreach($newss as $news)
        <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
            <div class="card">
                <div class="header header-with-tags bg-blue-grey">
                    <h2>
                        {{$news->title}} <small>{{$news->created_at->isoFormat('ddd  DD.MM.YY H:mm')}} @if(isset($news->user))von {{$news->user->first_name}} {{$news->user->name}} @endif @if($news->qualifications->isNotEmpty())<span class="label bg-orange">an: {{$news->qualifications->implode('name', ', ')}}</span> @endif</small>
                    </h2>
                    @if($news->tags->isNotEmpty())
                        <div class="header-tags">@include('tag._labels', ['tags' => $news->tags])</div>
                    @endif
                    @if(\Illuminate\Support\Facades\Auth::user()->isAdmin())
                        <ul class="header-dropdown m-r--5">
                            <li class="dropdown">
                                <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">
                                    <i class="material-icons">more_vert</i>
                                </a>
                                <ul class="dropdown-menu pull-right">
                                    <li><a href="{{ action('NewsController@edit', $news->id) }}" class="btn-warning waves-effect waves-block"><i class="material-icons">mode_edit</i>Bearbeiten</a></li>
                                    <li><a href="{{ action('NewsController@delete', $news->id) }}" class="btn-danger waves-effect waves-block"><i class="material-icons">delete</i> Löschen</a></li>
                                </ul>
                            </li>
                        </ul>
                    @endif
                </div>
                <div class="body">
                    {!! $news->content !!}
                </div>
            </div>
        </div>
    @endforeach

    {{-- Pagination --}}
    <div class="d-felx justify-content-center">
        {{ $newss->links() }}
    </div>

@endsection

@section('post_body')
    <script>
        $( document ).ready(function() {

        });
    </script>
@endsection