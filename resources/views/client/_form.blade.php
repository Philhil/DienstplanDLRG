@if(\Illuminate\Support\Facades\Route::current()->getName() == 'client.create')
    {{ html()->modelForm($client, 'POST', action('ClientController@store', $client->id))->open() }}
@else
    {{ html()->modelForm($client, 'PUT', action('ClientController@update', $client->id))->open() }}
@endif

<div class="col-md-12">
    <div class="form-group {{ $errors->has('name') ? 'has-error' : ''}}">
        <div class="form-line">
            {{ html()->label('Name:', 'name') }}
            {{ html()->text('name')->class('form-control')->placeholder('Client Name') }}
            {!! $errors->first('name', '<p class="help-block">:message</p>') !!}
        </div>
    </div>
</div>

<div class="col-md-4">
    <b>{{ html()->label('Start der Saison:', 'seasonStart') }}</b>
    <div class="input-group {{ $errors->has('seasonStart') ? 'has-error' : ''}}">
        <span class="input-group-addon">
            <i class="material-icons">date_range</i>
        </span>
        <div class="form-line">
            {{ html()->text('seasonStart', isset($client['seasonStart']) ? $client['seasonStart']->format('d.m') : null)->class('form-control saison')->placeholder('z.B: 01.03') }}
            {!! $errors->first('seasonStart', '<p class="help-block">:message</p>') !!}
        </div>
    </div>
</div>

<div class="col-md-4">
    <b>{{ html()->label('Default Dienstbeginn (24 hour):', 'defaultServiceStart') }}</b>
    <div class="input-group {{ $errors->has('defaultServiceStart') ? 'has-error' : ''}}">
        <span class="input-group-addon">
            <i class="material-icons">alarm</i>
        </span>
        <div class="form-line">
            {{ html()->text('defaultServiceStart')->class('form-control time24')->placeholder('z.B. 09:30') }}
            {!! $errors->first('defaultServiceStart', '<p class="help-block">:message</p>') !!}
        </div>
    </div>
</div>

<div class="col-md-4">
    <b>{{ html()->label('Default Dienstende (24 hour):', 'defaultServiceEnd') }}</b>
    <div class="input-group {{ $errors->has('defaultServiceEnd') ? 'has-error' : ''}}">
        <span class="input-group-addon">
            <i class="material-icons">alarm_off</i>
        </span>
        <div class="form-line">
            {{ html()->text('defaultServiceEnd')->class('form-control time24')->placeholder('z.B. 19:30') }}
            {!! $errors->first('defaultServiceEnd', '<p class="help-block">:message</p>') !!}
        </div>
    </div>
</div>

<div class="col-md-12">
    <b>{{ html()->label('Helfer gilt als aktiv ab … Teilnahmen pro Saison', 'activeFrom') }}</b>
    <div class="form-group {{ $errors->has('activeFrom') ? 'has-error' : ''}}">
        <div class="form-line">
            {{ html()->number('activeFrom', null, 2, 100)->class('form-control')->required() }}
        </div>
        {!! $errors->first('activeFrom', '<p class="help-block">:message</p>') !!}
        <p class="help-block">Für die Empfehlungen in der Helferübersicht. Dienste und Fortbildungen zählen gleich viel, bei weniger Teilnahmen wird „gelegentlich aktiv“ empfohlen.</p>
    </div>
</div>

<div class="col-md-12">
    <b>{{ html()->label('Austragen aus Diensten', 'leaveServiceAllowed') }}</b>
    <div class="input-group">
        <span class="input-group-addon pull-left">
            {{ html()->checkbox('leaveServiceAllowed', $errors->any() ? old('leaveServiceAllowed') : $client->leaveServiceAllowed, 1)->class('filled-in')->id("leaveServiceAllowed") }}
            {{ html()->label('Helfer dürfen sich selbst aus einem Dienst austragen', 'leaveServiceAllowed') }}
        </span>
    </div>
</div>

<div class="col-md-12">
    <b>{{ html()->label('Austragen möglich bis … Tage vor dem Dienst', 'leaveServiceDays') }}</b>
    <div class="form-group {{ $errors->has('leaveServiceDays') ? 'has-error' : ''}}">
        <div class="form-line">
            {{ html()->number('leaveServiceDays', null, 0, 365)->class('form-control')->required() }}
        </div>
        {!! $errors->first('leaveServiceDays', '<p class="help-block">:message</p>') !!}
        <p class="help-block">0 = bis zum Beginn des Dienstes. Die Position wird wieder frei und die Administratoren bekommen eine Mail. Gilt nicht für Fortbildungen.</p>
    </div>
</div>

<div class="col-md-12">
    <b>{{ html()->label('Automatismen', 'weeklyServiceviewEmail') }}</b>
    <div class="input-group {{ $errors->has('weeklyServiceviewEmail')  ? 'has-error' : ''}}">
        <span class="input-group-addon pull-left">
            {{ html()->checkbox('weeklyServiceviewEmail', old('weeklyServiceviewEmail') or $client->weeklyServiceviewEmail != 0 ? true : false, 1)->class('filled-in')->id("weeklyServiceviewEmail") }}
            {{ html()->label('Wöchentliches versenden des Wachplans', 'weeklyServiceviewEmail') }}
            {!! $errors->first('weeklyServiceviewEmail', '<p class="help-block">:message</p>') !!}
        </span>
    </div>
</div>

<div class="col-md-12">
    <b>{{ html()->label('Inhalt der wöchentlichen Mail', 'weeklyServiceviewContent') }}</b>
    <div class="form-group {{ $errors->has('weeklyServiceviewContent') ? 'has-error' : ''}}">
        {{ html()->select('weeklyServiceviewContent', \App\Client::WEEKLY_CONTENTS)->class('form-control') }}
        {!! $errors->first('weeklyServiceviewContent', '<p class="help-block">:message</p>') !!}
        <p class="help-block">Gibt es in den nächsten zwei Wochen keinen passenden Dienst, wird keine Mail versendet.</p>
    </div>
</div>

<div class="col-md-12">
    <b>{{ html()->label('E-Mail Verteiler über Mailingliste (News und Wachpläne)', 'isMailinglistCommunication') }}</b>
    <div class="input-group {{ $errors->has('isMailinglistCommunication') || $errors->has('mailinglistAddress')  ? 'has-error' : ''}}">
        <span class="input-group-addon">
            {{ html()->checkbox('isMailinglistCommunication', old('isMailinglistCommunication') or $client->isMailinglistCommunication != 0 ? true : false, 1)->class('filled-in')->id("isMailinglistCommunication") }}
            {{ html()->label(' ','isMailinglistCommunication') }}
            {!! $errors->first('isMailinglistCommunication', '<p class="help-block">:message</p>') !!}
        </span>

        <div class="form-line">
            {{ html()->text('mailinglistAddress')->class('form-control email')->placeholder('Mailinglist E-Mail') }}
            {!! $errors->first('mailinglistAddress', '<p class="help-block">:message</p>') !!}
        </div>
    </div>
</div>


<h2 class="card-inside-title">Absender Einstellungen</h2>

<div class="col-md-6">
    <div class="input-group {{ $errors->has('mailSenderName') ? 'has-error' : ''}}">
        <span class="input-group-addon">
            <i class="material-icons">contact_mail</i>
        </span>
        <div class="form-line">
            {{ html()->text('mailSenderName')->class('form-control')->placeholder('Absender Name') }}
            {!! $errors->first('mailSenderName', '<p class="help-block">:message</p>') !!}
        </div>
    </div>
</div>

<div class="col-md-6">
    <div class="input-group {{ $errors->has('mailReplyAddress') ? 'has-error' : ''}}">
        <span class="input-group-addon">
            <i class="material-icons">email</i>
        </span>
        <div class="form-line">
            {{ html()->text('mailReplyAddress')->class('form-control email')->placeholder('Antworten an E-Mail Adresse') }}
            {!! $errors->first('mailReplyAddress', '<p class="help-block">:message</p>') !!}
        </div>
    </div>
</div>

<div class="col-sm-10">
    <div class="form-line">
        {{ html()->button('Speichern', 'submit')->class('form-control btn btn-success waves-effect') }}
    </div>
</div>

{{ html()->closeModelForm() }}