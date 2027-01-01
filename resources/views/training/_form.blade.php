@if(\Illuminate\Support\Facades\Route::current()->getName() == 'training.edit')
    {{ html()->modelForm($training->toArray() + $positions->toArray(), 'PUT', action('TrainingController@update', $training->id))->open() }}
@else
    {{ html()->modelForm($training->toArray() + $positions->toArray(), 'POST', action('TrainingController@store', $training->id))->open() }}
@endif

<div class="col-lg-5 col-md-12 col-sm-12 col-xs-12">

    <div class="row clearfix">
        <div class="col-sm-10">
            <div class="form-group {{ $errors->has('date') ? 'has-error' : ''}}">
                <div class="form-line">
                    {{ html()->label('Von:', 'date') }}
                    {{ html()->datetime('date', old('date', !empty($training->date) ? $training->date->format('Y-m-d\TH:i') : ''), false)->class('form-control')->id('date-start')->required()->attributes(['min' => !empty($training->id) ? '2000-01-01T00:00' : today()->format('Y-m-d\TH:i'), 'max' => '2099-12-31T23:59', 'data-end' => '#date-end', 'data-minutes' => 180, 'data-latest' => '#sendbydatetime']) }}
                    {!! $errors->first('date', '<p class="help-block">:message</p>') !!}
                </div>
            </div>
        </div>
    </div>
    <div class="row clearfix">
        <div class="col-sm-10">
            <div class="form-group {{ $errors->has('dateEnd') ? 'has-error' : ''}}">
                <div class="form-line">
                    {{ html()->label('Bis:', 'dateEnd') }}
                    {{ html()->datetime('dateEnd', old('dateEnd', !empty($training->dateEnd) ? $training->dateEnd->format('Y-m-d\TH:i') : ''), false)->class('form-control')->id('date-end')->attributes(['max' => '2099-12-31T23:59']) }}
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
                    {{ html()->text('title', old('title'))->attributes(['placeholder' => "Titel...", 'class' => 'form-control no-resize', 'required'=>"true"]) }}
                    {!! $errors->first('title', '<p class="help-block">:message</p>') !!}
                </div>
            </div>
        </div>
    </div>

    <!-- TinyMCE -->
    <div class="row clearfix">
        <div class="col-sm-10">
            <div class="form-group {{ $errors->has('content') ? 'has-error' : ''}}">
                <div class="form-line">
                    {{ html()->textarea('content', old('content'))->class('form-control')->id('editor') }}
                    {!! $errors->first('content', '<p class="help-block">:message</p>') !!}
                </div>
            </div>
        </div>
    </div>
    <!-- #END# TinyMCE -->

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
    <div class="row clearfix">
        <div class="col-sm-10">
            <div class="form-group {{ $errors->has('sendbydatetime') ? 'has-error' : ''}}">
                <div class="form-line">
                    {{ html()->label('Automatisch E-Mail versenden am (Leer = deaktiviert):', 'sendbydatetime') }}
                    {{ html()->datetime('sendbydatetime', old('sendbydatetime', !empty($training->sendbydatetime) ? $training->sendbydatetime->format('Y-m-d\TH:i') : ''), false)->class('form-control')->id('sendbydatetime')->attributes(['min' => !empty($training->id) ? '2000-01-01T00:00' : today()->format('Y-m-d\TH:i')]) }}
                    {!! $errors->first('sendbydatetime', '<p class="help-block">:message</p>') !!}
                </div>
            </div>
        </div>
    </div>
    <div class="row clearfix">
        <div class="col-sm-10">
            @include('tag._field', ['object' => $training])
        </div>
    </div>
</div>

<div class="col-lg-7 col-md-12 col-sm-12 col-xs-12">

    <div class="row clearfix">
        <div class="col-sm-12 text-center">
            <div class="form-group">
                <button type="button" class="btn btn-danger waves-effect btn-success" id="add_qualification"><i class="material-icons">add</i><span> Position Hinzufügen</span> </button>
            </div>
        </div>
    </div>

    <div class="body table-responsive" style="padding-bottom: 100px; overflow: auto">
        <table class="table table-striped" id="tblPositions">
            <thead>
            <tr>
                <th>Qualifikation</th>
                <th>Kommentar</th>
                <th>Punkte</th>
                <th>Aktion</th>
            </tr>
            </thead>
            <tbody>
            @if(isset($positions) && $positions instanceof \Illuminate\Database\Eloquent\Collection)
                @foreach($positions as $position)
                    <tr pos_id="{{$position->id}}" class="strikeout">
                        <td>
                            {{html()->hidden('position[]',$position->id)}}
                            <select class="bootstrap-select show-tick" data-live-search="true" name="qualification[]">
                                @foreach($qualifications as $qualification)
                                    <option value="{{$qualification->id}}" @if($position->qualification_id == $qualification->id) selected @endif>{{$qualification->name}}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <input class="form-control" placeholder="Kommentar..." type="text" value="{{$position->comment}}" name="position_comment[]" >
                        </td>
                        <td>
                            <input class="form-control" placeholder="Punkte..." type="number" step="0.01" name="credit[]" required="" aria-required="true" aria-invalid="true" value="{{$position->getCredit->points}}">
                        </td>
                        <td>
                            <button type="button" class="btn btn-danger waves-effect btn-delete delete_position">
                                <i class="material-icons">delete</i>
                            </button>
                        </td>
                    </tr>
                @endforeach
            @endif
            </tbody>
        </table>
    </div>
</div>

<div class="row clearfix">
    <div class="col-sm-1 pull-right">
        <div class="form-line">
            {{ html()->button('Speichern', 'submit')->class('form-control btn btn-success waves-effect') }}
        </div>
    </div>
</div>

<div id="delete_position"></div>
{{ html()->closeModelForm() }}


@section('post_body')
    <!-- Start and end of the date fields -->
    <script src="/js/datetime.js"></script>

    <!-- Select Plugin Js -->
    <script src="/plugins/bootstrap-select/js/bootstrap-select.js"></script>

    @include('_layouts.editor')

    <template id="qualification-options">
        @foreach($qualifications as $qualification)
            <option value="{{$qualification->id}}">{{$qualification->name}}</option>
        @endforeach
    </template>

    <script>
        $( document ).ready(function() {
            $('#add_qualification').on("click", function () {

                var prot = '<tr pos_id="-1" >';
                prot += '<td><select class="bootstrap-select show-tick" data-live-search="true" name="qualification[]">';
                prot += $('#qualification-options').html();
                prot += ' </select> </td>';
                prot += ' <td> <input class="form-control" placeholder="Kommentar..." type="text" value="" name="position_comment[]" > </td>';
                prot += ' <td><input class="form-control" placeholder="Punkte..." type="number" step="0.01" name="credit[]" required="" aria-required="true" aria-invalid="true" value="1"> </td>';
                prot += '<td><button type="button" class="btn btn-danger waves-effect btn-delete delete_position"><i class="material-icons">delete</i></button></td>';
                prot += '</tr>';

                $("#tblPositions tbody").append(prot);

                $('.bootstrap-select').selectpicker();
            });

            $('#tblPositions').on('click', '.delete_position', function() {
                $('#delete_position').append('<input type="hidden" name="delete_position[]" value="'+$(this).closest('tr').attr('pos_id')+'" />')
                $(this).closest('tr').remove();
            });
        });
    </script>
@endsection
