@extends('_layouts.application')

@section('head')
    <link rel="stylesheet" href="/plugins/bootstrap-table/bootstrap-table.min.css">
    <style>
        /* Das Theme blendet Checkboxen ohne eigenes Label aus */
        .bs-checkbox input[type="checkbox"], .card-view input[type="checkbox"] {
            position: static !important;
            opacity: 1 !important;
        }

        .helper-status::before {
            content: "";
            display: inline-block;
            width: 12px;
            height: 12px;
            margin-right: 6px;
            border-radius: 50%;
        }
        .helper-status-green::before { background-color: #4CAF50; }
        .helper-status-yellow::before { background-color: #FFC107; }
        .helper-status-red::before { background-color: #F44336; }
    </style>
@endsection

@section('content')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    Benutzer
                </h2>
            </div>
            <div class="body table-responsive">
                @if($showHelperStatus)
                    @if($errors->any())
                        <div class="alert alert-danger">{{$errors->first()}}</div>
                    @endif
                    <button type="button" class="btn btn-primary waves-effect" id="status-button" disabled>
                        <i class="material-icons">traffic</i> Status setzen (<strong id="status-count">0</strong>)
                    </button>
                @endif
                @if($unclearNumbers->isNotEmpty())
                    <div class="alert alert-warning m-t-15" id="unclear-numbers">
                        Handynummer nicht eindeutig, bitte prüfen und mit Ländervorwahl eintragen (z. B. +49 151 12345678):
                        @foreach($unclearNumbers as $user)<a href="{{ route('user.edit', $user->id) }}" class="alert-link">{{$user->first_name}} {{$user->name}}</a>{{$loop->last ? '' : ', '}}@endforeach
                    </div>
                @endif
                @if($showTags)
                    <div class="m-t-15">@include('tag._filter')</div>
                @endif
                <table class="table table-striped table-hover" data-show-toggle="true"
                       data-show-columns="true"
                       data-search="true" data-search-highlight="true" data-show-search-clear-button="true"
                       data-cookie="true" data-cookie-id-table="{{$showHelperStatus ? 'userViewStatus' : 'userView'}}"
                       data-filter-control="true" data-sort-select-options="true"
                       data-show-export="true"
                       @if(!Browser::isDesktop())
                       data-card-view="true"
                       @endif
                >
                    <thead>
                    <tr>
                        @if($showHelperStatus)
                            <th data-field="selected" data-checkbox="true"></th>
                            <th data-field="status" data-sortable="true" data-filter-control="select" data-filter-strict-search="true">Status</th>
                        @endif
                        <th data-sortable="true" data-field="Name" data-filter-control="input">Name</th>
                        <th data-sortable="true" data-field="Vorname" data-filter-control="input">Vorname</th>
                        <th data-field="mail">E-Mail</th>
                        @if($showHelperStatus)
                            <th data-field="origin" data-sortable="true" data-filter-control="select" data-filter-strict-search="true" data-visible="false">Herkunft</th>
                            <th data-field="origin_type" data-sortable="true" data-filter-control="select" data-filter-strict-search="true">Typ</th>
                        @endif
                        @if($showTags)
                            {{-- not searchable: the highlighting of the plugin puts the text of a label into the page unescaped --}}
                            <th data-sortable="true" data-sorter="tagSorter" data-searchable="false" data-switchable="false" data-field="tags">Tags</th>
                        @endif
                        @foreach($qualifications as $qualification)
                            <th data-field="quali_{{$qualification->id}}" data-filter-control="select" data-visible="false">{{$qualification->short}}</th>
                        @endforeach
                        <th data-field="action" data-force-hide="true" data-searchable="false">Aktion</th>
                    </tr>
                    </thead>
                    <tbody>

                    @foreach($users as $user)
                        @php $membership = $showHelperStatus ? $user->clientUserOf($authuser->currentclient_id) : null; @endphp
                        <tr data-user-id="{{$user->id}}" data-user-name="{{$user->first_name}} {{$user->name}}">
                            @if($showHelperStatus)
                                <td></td>
                                {{-- nur Text, der Spaltenfilter kann kein HTML --}}
                                <td class="helper-status helper-status-{{$membership->activityStatus}}">{{$membership->statusLabel()}}</td>
                            @endif
                            <td>{{$user->name}}</td>
                            <td>{{$user->first_name}}</td>
                            <td>{{$user->email}}</td>
                            @if($showHelperStatus)
                                <td>{{$membership->helperOriginName ?? \App\Client_user::ORIGIN_UNKNOWN_LABEL}}</td>
                                <td>{{$membership->originTypeLabel()}}</td>
                            @endif
                            @if($showTags)
                                <td>@include('tag._labels', ['tags' => $user->client_user->firstWhere('client_id', $authuser->currentclient_id)->tags])</td>
                            @endif
                            @foreach($qualifications as $qualification)
                                <td>
                                    @if($user->qualifications->contains('id', $qualification->id))
                                        ✓
                                    @else
                                        ✗
                                    @endif
                                </td>
                            @endforeach
                            <td style="white-space: nowrap;">
                                @if(!$showHelperStatus)
                                    @foreach($user->client_user->filter->isBlocked() as $blocked)
                                        <div>Gesperrt in {{$user->clients->firstWhere('id', $blocked->client_id)?->name}}</div>
                                    @endforeach
                                @endif
                                <a href="/user/{{$user->id}}/edit">
                                    <button type="button" class="btn btn-warning waves-effect">
                                        <i class="material-icons">mode_edit</i>
                                    </button>
                                </a>
                                @if($membership?->approved)
                                    <a href="{{ route('user.activities', $user->id) }}" class="btn btn-info waves-effect" title="Aktivitäten ansehen" aria-label="Aktivitäten ansehen"><i class="material-icons">event_note</i></a>
                                @endif

                                @if(Auth::user()->isSuperAdmin() && \Illuminate\Support\Facades\Route::current()->getPrefix() == '/superadmin')
                                    <button type="button" class="btn btn-danger waves-effect btn-remove" data-kind="delete" data-url="/user/{{$user->id}}"
                                            data-id="{{$user->id}}" data-name="{{$user->first_name}} {{$user->name}}">
                                        <i class="material-icons">delete</i> Konto löschen
                                    </button>
                                @endif

                                @if($user->clients->contains('id', Auth::user()->currentclient_id) && $user->client_user->contains(
                                function($value, $key) use ($authuser) {
                                        return (
                                                   $value->client_id == $authuser->currentclient_id &&
                                                   $value->approved == false && !$value->isBlocked()
                                               );
                                }))
                                     <a href="{{action('UserController@approve_user', $user->id)}}">
                                        <button type="button" class="btn btn-success waves-effect" title="Freigeben" aria-label="Freigeben">
                                            <i class="material-icons">check</i>
                                        </button>
                                    </a>
                                    <button type="button" class="btn btn-danger waves-effect btn-remove" data-kind="decline" title="Anfrage ablehnen"
                                            data-url="{{ route('client.declineuser', [$authuser->currentclient_id, $user->id], false) }}"
                                            data-id="{{$user->id}}" data-name="{{$user->first_name}} {{$user->name}}">
                                        <i class="material-icons">close</i> Ablehnen
                                    </button>
                                @elseif($user->id != $authuser->id && $user->clientUserOf($authuser->currentclient_id))
                                    @if($membership?->approved && !$user->isSuperAdmin())
                                        <button type="button" class="btn btn-danger waves-effect btn-remove" data-kind="block" title="In der Gliederung sperren"
                                                data-url="{{ route('client.blockuser', [$authuser->currentclient_id, $user->id], false) }}"
                                                data-id="{{$user->id}}" data-name="{{$user->first_name}} {{$user->name}}">
                                            <i class="material-icons">block</i> Sperren
                                        </button>
                                    @endif
                                    <button type="button" class="btn btn-danger waves-effect btn-remove" data-kind="remove" title="Aus Gliederung entfernen"
                                            data-url="/client/{{$authuser->currentclient_id}}/removeuser/{{$user->id}}"
                                            data-id="{{$user->id}}" data-name="{{$user->first_name}} {{$user->name}}">
                                        <i class="material-icons">highlight_off</i> Entfernen
                                    </button>
                                @endif

                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if($blockedUsers->isNotEmpty())
                    <details class="m-t-20" id="blocked-users">
                        <summary style="display: list-item; cursor: pointer;">Gesperrte Benutzer ({{$blockedUsers->count()}})</summary>
                        <ul class="list-unstyled m-t-10">
                            @foreach($blockedUsers as $user)
                                <li class="m-b-10">
                                    <form method="POST" action="{{ route('client.unblockuser', [$authuser->currentclient_id, $user->id], false) }}">
                                        @csrf
                                        {{$user->first_name}} {{$user->name}}, gesperrt seit {{\Carbon\Carbon::parse($user->pivot->blocked_at)->format('d.m.Y')}}
                                        @if($user->id != $authuser->id)
                                            <button type="submit" class="btn btn-default waves-effect m-l-10">Sperre aufheben</button>
                                        @endif
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
                @if($showHelperStatus)
                    <p class="text-muted m-t-20">
                        @foreach(\App\Client_user::STATUS_DESCRIPTIONS as $status => $description)
                            @include('helper._status', ['status' => $status]) {{$description}} &nbsp;
                        @endforeach
                    </p>
                @endif
            </div>
        </div>
    </div>

    @include('user._remove_modal')

    @if($showHelperStatus)
    <div class="modal fade" id="statusModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <form method="POST" action="{{ route('helper.status') }}">
                    @csrf
                    <div id="status-user-ids"></div>
                    <div class="modal-header">
                        <h4 class="modal-title">Status ändern</h4>
                    </div>
                    <div class="modal-body">
                        <p>Ausgewählt: <strong id="status-user-names"></strong></p>
                        @foreach(\App\Client_user::STATUS_LABELS as $status => $label)
                            <div>
                                <input type="radio" name="activityStatus" id="bulk_status_{{$status}}" value="{{$status}}" class="with-gap" required>
                                <label for="bulk_status_{{$status}}">{{$label}} - {{\App\Client_user::STATUS_DESCRIPTIONS[$status]}}</label>
                            </div>
                        @endforeach
                        <div class="form-group m-t-20">
                            <div class="form-line">
                                <label for="bulk_reason">Grund *</label>
                                <input type="text" id="bulk_reason" name="reason" class="form-control" maxlength="191" required>
                            </div>
                            <small class="text-muted">Bitte keine persönlichen oder sensiblen Angaben eintragen.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-link waves-effect" data-dismiss="modal">Abbrechen</button>
                        <button type="submit" class="btn btn-success waves-effect">Status setzen</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
@endsection

@section('post_body')
    <script src="/plugins/bootstrap-table/bootstrap-table.min.js"></script>
    <script src="/plugins/bootstrap-table/extensions/filter-control/bootstrap-table-filter-control.min.js"></script>
    <script src="/plugins/bootstrap-table/extensions/cookie/bootstrap-table-cookie.min.js"></script>

    <script src="/plugins/jquery-tableexport/tableExport.min.js"></script>
    <script src="/plugins/bootstrap-table/extensions/export/bootstrap-table-export.js"></script>

    <script>
        //sort by the text, not by the colour in the HTML of the labels
        function tagSorter(a, b) {
            return $('<div>').html(a).text().trim().localeCompare($('<div>').html(b).text().trim(), 'de');
        }

        $( document ).ready(function() {
            var $table = $('.table').bootstrapTable({});

            //the table draws its rows again, so the click is handled by the page
            var upcoming = @json($upcoming);
            $(document).on('click', '.btn-remove', function () {
                var button = $(this).data();
                var entries = (upcoming[button.id] || []).filter(function (entry) {
                    return button.kind === 'delete' || entry.client == {{$authuser->currentclient_id}};
                });
                var $modal = $('#removeModal');
                $modal.find('form').attr('action', button.url);
                $modal.find('[name=_method]').prop('disabled', button.kind === 'block' || button.kind === 'decline');
                $modal.find('[name=reason]').val('').prop('disabled', function () {
                    return $(this).closest('[data-kind]').data('kind') !== button.kind;
                });
                $modal.find('.remove-name').text(button.name);
                $modal.find('[data-kind]').hide().filter('[data-kind~=' + button.kind + ']').show();
                $modal.find('.remove-upcoming').toggle(entries.length > 0 && button.kind !== 'decline').find('ul').empty().append(entries.map(function (entry) {
                    return $('<li>').append(entry.url ? $('<a target="_blank">').attr('href', entry.url).text(entry.text) : document.createTextNode(entry.text));
                }));
                $modal.modal('show');
            });

            @if($showHelperStatus)
            function selectedUsers() {
                return $table.bootstrapTable('getSelections').map(function (row) { return row._data; });
            }

            $table.on('check.bs.table uncheck.bs.table check-all.bs.table uncheck-all.bs.table post-body.bs.table', function () {
                var count = selectedUsers().length;
                $('#status-count').text(count);
                $('#status-button').prop('disabled', count === 0);
            });

            $('#status-button').on('click', function () {
                var users = selectedUsers();
                $('#status-user-names').text(users.map(function (user) { return user['user-name']; }).join(', '));
                $('#status-user-ids').empty().append(users.map(function (user) {
                    return $('<input type="hidden" name="user_ids[]">').val(user['user-id']);
                }));
                $('#statusModal').modal('show');
            });
            @endif
        });
    </script>
@endsection