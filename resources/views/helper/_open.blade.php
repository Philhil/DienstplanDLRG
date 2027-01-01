{{-- helpers without an origin or with a recommended status; one selection for all actions --}}
<span class="anchor" id="helper-open"></span>
<div class="row clearfix">
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    Offene Zuordnungen ({{$open->count()}})
                    <small>Personen ohne Herkunft und Empfehlungen für den Status. Der Status ändert sich nur, wenn du eine Empfehlung übernimmst.</small>
                </h2>
            </div>
            <div class="body">
                @if($errors->hasAny(['user_ids', 'reason', 'helperOriginName', 'helperOriginType', 'tags']))
                    <div class="alert alert-danger" id="helper-open-errors">
                        @foreach(array_unique($errors->all()) as $message)<div>{{$message}}</div>@endforeach
                    </div>
                @endif
                @if($open->isEmpty())
                    Alles zugeordnet, es gibt keine Empfehlungen.
                @else
                    <form method="post" action="{{ route('helper.recommendations') }}">
                        @csrf
                        <input type="hidden" name="origin_type" value="{{$filter['origin_type']}}">
                        <input type="hidden" name="origin" value="{{$filter['origin']}}">
                        {{-- relative: otherwise the hidden checkboxes stick out of the list and the page jumps when one is clicked --}}
                        <div class="table-responsive" style="max-height: 500px; overflow-y: auto; position: relative;">
                            <table class="table table-striped" id="helper-open-table">
                                <thead>
                                <tr>
                                    <th><input type="checkbox" id="helper-all" class="filled-in"><label for="helper-all" class="m-b-0" title="Alle auswählen"></label></th>
                                    <th>Name</th><th>Status und Empfehlung</th><th>Herkunft</th>
                                    @if($showTags)<th>Tags</th>@endif
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($open as $helper)
                                    @php($recommendation = $recommendations->get($helper->user->id))
                                    <tr>
                                        <td>
                                            <input type="checkbox" class="filled-in helper-select" name="user_ids[]" value="{{$helper->user->id}}" id="helper-{{$helper->user->id}}"
                                                   @checked(in_array($helper->user->id, (array) old('user_ids', [])))>
                                            <label for="helper-{{$helper->user->id}}" class="m-b-0" title="Auswählen"></label>
                                        </td>
                                        <td>@include('user._picture', ['user' => $helper->user, 'size' => 30]) <a href="{{ route('user.edit', $helper->user->id) }}">{{$helper->user->name}}, {{$helper->user->first_name}}</a></td>
                                        <td>
                                            @include('helper._status', ['status' => $helper->membership->activityStatus])
                                            @if($recommendation)
                                                <input type="hidden" name="recommended[{{$helper->user->id}}]" value="{{$recommendation->status}}">
                                                <span class="text-nowrap">&rarr; @include('helper._status', ['status' => $recommendation->status])</span>
                                                <br><small>{{$recommendation->reason}}</small>
                                            @endif
                                        </td>
                                        <td>
                                            @if($helper->membership->helperOriginType === null)
                                                <span class="badge bg-grey">Zuordnung offen</span>
                                            @else
                                                {{$helper->membership->helperOriginName}}
                                            @endif
                                        </td>
                                        @if($showTags)<td>@include('tag._labels', ['tags' => $helper->membership->tags])</td>@endif
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>

                        <p class="m-t-20"><strong>Für die ausgewählten Personen:</strong></p>
                        <div style="display: flex; flex-wrap: wrap; gap: 25px;">
                            @if($recommendations->isNotEmpty())
                                <div class="helper-action-group" style="flex: 1 1 260px;">
                                    <label for="helper-reason">Empfehlung übernehmen</label>
                                    <input type="text" class="form-control" id="helper-reason" name="reason" maxlength="100"
                                           value="{{old('reason', 'Empfehlung übernommen')}}" placeholder="Grund">
                                    <button type="submit" class="btn btn-primary waves-effect m-t-10 helper-action"><i class="material-icons">done_all</i> Status übernehmen</button>
                                    <button type="submit" formaction="{{ route('helper.dismiss') }}" class="btn btn-default waves-effect m-t-10 helper-action"><i class="material-icons">close</i> Empfehlung ablehnen</button>
                                </div>
                            @endif
                            <div class="helper-action-group" style="flex: 1 1 260px;">
                                <label for="helper-origin-name">Fehlende Herkunft zuordnen</label>
                                <input type="text" class="form-control" id="helper-origin-name" name="helperOriginName" maxlength="191" list="helper-origin-names"
                                       value="{{old('helperOriginName')}}" placeholder="Gliederung" autocomplete="off">
                                <datalist id="helper-origin-names">
                                    @foreach($origin_names as $origin_name)<option value="{{$origin_name}}"></option>@endforeach
                                </datalist>
                                <select name="helperOriginType" class="form-control show-tick">
                                    <option value="">Intern oder extern?</option>
                                    @foreach(\App\Client_user::ORIGIN_LABELS as $type => $label)
                                        <option value="{{$type}}" @selected(old('helperOriginType') === $type)>{{$label}}</option>
                                    @endforeach
                                </select>
                                <button type="submit" formaction="{{ route('helper.origin') }}" class="btn btn-primary waves-effect m-t-10 helper-action"><i class="material-icons">home</i> Herkunft zuordnen</button>
                            </div>
                            @if($showTags && \App\Tag::selectable()->exists())
                                <div class="helper-action-group" style="flex: 1 1 260px;">
                                    <label for="tags">Tags ergänzen</label>
                                    @include('tag._select', ['selected' => \App\Tag::ids(old('tags', []))])
                                    <button type="submit" formaction="{{ route('helper.tags') }}" class="btn btn-primary waves-effect m-t-10 helper-action"><i class="material-icons">label</i> Tags ergänzen</button>
                                </div>
                            @endif
                        </div>
                    </form>
                    <p class="text-muted m-t-15">
                        So entsteht die Empfehlung: ab {{$client->activeFrom}} Teilnahmen in dieser Saison aktiv ({{$counted}}), darunter gelegentlich aktiv (<a href="{{ route('client.show', $client->id) }}">für die Gliederung ändern</a>),
                        mehr als eine Saison ohne Teilnahme nicht aktiv. In den ersten {{\App\HelperRecommendation::SEASON_START_MONTHS}} Monaten einer Saison zählt auch die letzte.
                        Keine Empfehlung gibt es für neue Mitglieder in ihrer ersten Saison und {{\App\HelperRecommendation::QUIET_DAYS}} Tage nach einer Statusänderung.
                        Eine abgelehnte Empfehlung kommt erst wieder, wenn ein anderer Status empfohlen wird, sich der Status ändert oder eine neue Saison beginnt.
                    </p>
                @endif
            </div>
        </div>
    </div>
</div>
