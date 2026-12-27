{{ html()->form('POST', action('ServiceController@storeServiceInformation', $serviceInformation->service_id))->open() }}
  <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <!-- TinyMCE -->
        <div class="row clearfix">
            <div class="form-group {{ $errors->has('content') ? 'has-error' : ''}}">
                <div class="form-line">
                    {{ html()->textarea('content', old('content', $serviceInformation->content))->class('form-control')->id('editor') }}
                    {!! $errors->first('content', '<p class="help-block">:message</p>') !!}
                </div>
            </div>
        </div>
        <!-- #END# TinyMCE -->
    </div>

    <div class="row clearfix">
        <div class="col-sm-1 pull-right">
            <div class="form-line">
                {{ html()->submit('Speichern')->class('form-control btn btn-success waves-effect') }}
            </div>
        </div>
    </div>
{{ html()->form()->close() }}


@section('post_body')

    @include('_layouts.editor')

@endsection
