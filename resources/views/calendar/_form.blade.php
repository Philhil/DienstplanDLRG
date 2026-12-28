@if(\Illuminate\Support\Facades\Route::current()->getName() == 'calendar.edit')
    {{ html()->modelForm($calendar->toArray(), 'PUT', action('CalendarController@update', $calendar->id))->open() }}
@else
    {{ html()->modelForm($calendar->toArray(), 'POST', action('CalendarController@store', $calendar->id))->open() }}
@endif

<div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
    <div class="row clearfix">
        <div class="col-sm-10">
            <div class="form-group {{$errors->has('date') ? 'has-error' : ''}}">
                <div class="form-line">
                    {{ html()->label('Von:', 'date') }}
                    {{ html()->datetime('date', old('date', !empty($calendar->date) ? $calendar->date->format('Y-m-d\TH:i') : ''), false)->class('form-control')->id('date-start')->required()->attributes(['min' => '2000-01-01T00:00', 'max' => '2099-12-31T23:59', 'data-end' => '#date-end', 'data-minutes' => 180]) }}
                    {!! $errors->first('date', '<p class="help-block">:message</p>') !!}
                </div>
            </div>
        </div>
    </div>
    <div class="row clearfix">
        <div class="col-sm-10">
            <div class="form-group {{ $errors->has('dateEnd') ? 'has-error' : '' }}">
                <div class="form-line">
                    {{ html()->label('Bis:', 'dateEnd') }}
                    {{ html()->datetime('dateEnd', old('dateEnd', !empty($calendar->dateEnd) ? $calendar->dateEnd->format('Y-m-d\TH:i') : ''), false)->class('form-control')->id('date-end')->attributes(['max' => '2099-12-31T23:59']) }}
                    {!! $errors->first('dateEnd', '<p class="help-block">:message</p>') !!}
                </div>
            </div>
        </div>
    </div>
    <div class="row clearfix">
        <div class="col-sm-10">
            <div class="form-group {{ $errors->has('title') ? 'has-error' : ''}}">
                <div class="form-line">
                    {{ html()->label('Titel:', 'title') }}
                    {{ html()->text('title')->attributes(['placeholder' => "Titel...", 'class' => 'form-control no-resize', 'required'=>"true"]) }}
                    {!! $errors->first('title', '<p class="help-block">:message</p>') !!}
                </div>
            </div>
        </div>
    </div>
    <div class="row clearfix">
        <div class="col-sm-10">
            <div class="form-group {{ $errors->has('verantwortlicher') ? 'has-error' : ''}}">
                <div class="form-line">
                    {{ html()->label('Verantwortlicher:', 'verantwortlicher') }}
                    {{ html()->text('verantwortlicher')->class('form-control no-resize')->required()->placeholder("Verantwortlicher...") }}
                    {!! $errors->first('verantwortlicher', '<p class="help-block">:message</p>') !!}
                </div>
            </div>
        </div>
    </div>
    <div class="row clearfix">
        <div class="col-sm-10">
            <div class="form-group {{ $errors->has('location') ? 'has-error' : ''}}">
                <div class="form-line">
                    {{ html()->label('Ort (Mit Koordinaten darstellbar auf Karte):', 'location') }}
                    {{ html()->text('location')->class('location form-control')->id('location')->attributes(['placeholder'=>'Ort eingeben...']) }}
                    {!! $errors->first('location', '<p class="help-block">:message</p>') !!}
                </div>
            </div>
        </div>
    </div>

</div>

<div class="row clearfix">
    <div class="col-sm-1">
        <div class="form-line">
            {{ html()->button('Speichern', 'submit')->class('form-control btn btn-success waves-effect') }}
        </div>
    </div>
    @if(\Illuminate\Support\Facades\Route::current()->getName() == 'calendar.edit')
        <div class="col-sm-1">
            <div class="form-line">
                <a href="{{ route('calendar.delete', $calendar->id) }}" class="form-control btn btn-danger waves-effect">Löschen</a>
            </div>
        </div>
    @endif
</div>

{{ html()->closeModelForm() }}


@section('post_body')
    <!-- Start and end of the date fields -->
    <script src="/js/datetime.js"></script>

    <!-- Select Plugin Js -->
    <script src="/plugins/bootstrap-select/js/bootstrap-select.js"></script>
@endsection