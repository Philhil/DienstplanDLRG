@if(\Illuminate\Support\Facades\Auth::user()->canChangeUser($user))
{{ html()->modelForm($user, 'PUT', action('UserController@update', $user->id))->open() }}
<div class="col-sm-10">
    <div class="form-group {{ $errors->has('name') ? 'has-error' : ''}}">
        <div class="form-line">
            {{ html()->label('Nachname:', 'name') }}
            {{ html()->text('name')->class('form-control')->placeholder('Nachname') }}
            {!! $errors->first('name', '<p class="help-block">:message</p>') !!}
        </div>
    </div>
</div>

<div class="col-sm-10">
    <div class="form-group {{ $errors->has('first_name') ? 'has-error' : ''}}">
        <div class="form-line">
            {{ html()->label('Vorname:', 'first_name') }}
            {{ html()->text('first_name')->class('form-control')->placeholder('Vorname') }}
            {!! $errors->first('first_name', '<p class="help-block">:message</p>') !!}
        </div>
    </div>
</div>

<div class="col-sm-10">
    <div class="form-group {{ $errors->has('mobilenumber') ? 'has-error' : ''}}">
        <div class="form-line">
            {{ html()->label('Handynummer (zur Weitergabe an Führungskräfte): ', 'mobilenumber') }}
            {{ html()->input('tel', 'mobilenumber', $user->mobilenumberText())->class('form-control')->placeholder('z. B. 0151 12345678') }}
            {!! $errors->first('mobilenumber', '<p class="help-block">:message</p>') !!}
        </div>
        <p class="help-block">Ausländische Nummern bitte mit Ländervorwahl, z. B. +43 664 1234567.</p>
    </div>
</div>

<div class="col-sm-10">
    <div class="form-group {{ $errors->has('email') ? 'has-error' : ''}}">
        <div class="form-line">
            {{ html()->label('E-Mail:', 'email') }}
            {{ html()->email('email')->class('form-control')->placeholder('mail@example.org') }}
            {!! $errors->first('email', '<p class="help-block">:message</p>') !!}
        </div>
    </div>
</div>



@if(\Illuminate\Support\Facades\Auth::user()->can('superadministration'))

    <div class="col-sm-10">
        <div class="form-group {{ $errors->has('approved') ? 'has-error' : ''}}">
            {{ html()->checkbox('approved', null, 1)->class('filled-in') }}
            {{ html()->label('Freigegeben', 'approved') }}
            {!! $errors->first('approved', '<p class="help-block">:message</p>') !!}
        </div>
    </div>

    <div class="col-sm-10">
        <div class="form-group {{ $errors->has('role') ? 'has-error' : ''}}">
            <div class="form-line">
                {{ html()->label('Rolle:', 'role') }}
                {{ html()->select('role', ['benutzer' => 'benutzer', 'admin' => 'admin'], $user->role)->class('form-control bootstrap-select') }}
                {!! $errors->first('role', '<p class="help-block">:message</p>') !!}
            </div>
        </div>
    </div>
@endif


{{-- only passed to admins of the current client --}}
@if(!empty($membership))
    <div class="col-sm-10">
        @include('tag._field', ['object' => $membership])
        <p class="help-block">Normale Tags sieht der Benutzer in seinem Profil, interne sehen nur Admins.</p>
    </div>
@endif

<div class="col-sm-10">
    <div class="form-line">
        {{ html()->submit('Speichern')->class('form-control btn btn-success waves-effect') }}

    </div>
</div>

{{ html()->closeModelForm() }}
@else
    <p>{{ $user->first_name }} {{ $user->name }}</p>
    <p>Diese Benutzerdaten kannst du nicht ändern.</p>
@endif
