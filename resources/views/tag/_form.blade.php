<div class="container-fluid">
    <div class="row clearfix">
        <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
            <div class="card">
                <div class="header">
                    <h2>
                        Tag
                    </h2>
                </div>
                <div class="body">
                    @if($tag->exists)
                        {{ html()->modelForm($tag, 'PUT', action('TagController@update', $tag->id))->open() }}
                    @else
                        {{ html()->modelForm($tag, 'POST', action('TagController@store'))->open() }}
                    @endif
                    <div class="row clearfix">
                        <div class="col-sm-4">
                            <div class="form-group {{ $errors->has('name') ? 'has-error' : ''}}">
                                <div class="form-line">
                                    {{ html()->label('Name:', 'name') }}
                                    {{ html()->text('name')->class('form-control')->placeholder('Name')->required()->maxlength(50) }}
                                    {!! $errors->first('name', '<p class="help-block">:message</p>') !!}
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row clearfix">
                        <div class="col-sm-4">
                            <div class="form-group {{ $errors->has('color') ? 'has-error' : ''}}">
                                {{ html()->label('Farbe:', 'color') }}
                                <select class="form-control show-tick" name="color" id="color">
                                    @foreach(\App\Tag::COLORS as $class => $color)
                                        <option value="{{$class}}" class="{{$class}}" @if(old('color', $tag->color) == $class) selected @endif>{{$color}}</option>
                                    @endforeach
                                </select>
                                {!! $errors->first('color', '<p class="help-block">:message</p>') !!}
                            </div>
                        </div>
                    </div>
                    <div class="row clearfix">
                        <div class="col-sm-4">
                            <div class="form-group {{ $errors->has('sortorder') ? 'has-error' : ''}}">
                                <div class="form-line">
                                    {{ html()->label('Reihenfolge (kleine Zahlen zuerst, bei gleicher Zahl nach Name):', 'sortorder') }}
                                    {{ html()->number('sortorder', old('sortorder', $tag->sortorder ?? 0), 0, 999)->class('form-control') }}
                                    {!! $errors->first('sortorder', '<p class="help-block">:message</p>') !!}
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row clearfix">
                        <div class="col-sm-12">
                            <div class="form-group {{ $errors->has('internal') ? 'has-error' : ''}}">
                                {{-- plain, the helper would repeat the old input and internal could not be switched off --}}
                                <input type="hidden" name="internal" value="0">
                                {{ html()->checkbox('internal', (bool) old('internal', $tag->internal), 1)->class('filled-in')->id('internal') }}
                                {{ html()->label('Intern (nur Admins sehen diesen Tag)', 'internal') }}
                                <p class="help-block">Einen normalen Tag an einem Benutzer sehen der Benutzer selbst und die Admins, andere Mitglieder nicht.</p>
                                {!! $errors->first('internal', '<p class="help-block">:message</p>') !!}
                            </div>
                        </div>
                    </div>
                    <div class="row clearfix">
                        <div class="col-sm-2">
                            {{ html()->button('Speichern', 'submit')->class('form-control btn btn-success waves-effect') }}
                        </div>
                    </div>
                    {{ html()->closeModelForm() }}
                </div>
            </div>
        </div>
    </div>
</div>
