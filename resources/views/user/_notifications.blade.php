@php
    $channels = array_intersect_key(['mail' => 'E-Mail', 'push' => 'Push-Meldung'], array_flip(\App\NotificationSetting::channels()));
    $icons = [
        'position_assigned' => 'event_available', 'service_information' => 'info_outline', 'service_created' => 'event_note', 'news' => 'announcement',
        'training' => 'school', 'qualification_assigned' => 'verified_user', 'training_registered' => 'group_add',
        'position_candidature' => 'pan_tool', 'user_registered' => 'person_add', 'position_left' => 'exit_to_app',
    ];
@endphp
<div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
    <div class="card">
        <div class="header">
            <h2>Benachrichtigungen</h2>
        </div>
        <div class="body">
            @isset($channels['push'])
                <div id="push-device" data-devices="{{ Auth::user()->pushSubscriptions()->count() }}" data-key="{{ config('webpush.vapid.public_key') }}" data-token="{{ csrf_token() }}"
                     data-url="{{ route('push.store', [], false) }}" data-check-url="{{ route('push.check', [], false) }}">
                    <i class="material-icons push-when-off" aria-hidden="true">notifications_off</i>
                    <i class="material-icons push-when-on" aria-hidden="true">notifications_active</i>
                    <div class="push-text">
                        <strong>Push-Meldungen auf diesem Gerät <span class="push-badge push-when-off">AUS</span><span class="push-badge push-when-on">AN</span></strong>
                        <span data-hint="on" hidden>Auf diesem Gerät kommt nichts an.</span>
                        <span data-hint="off" hidden>Was hier ankommt, wählst du unten.</span>
                        <div data-hint="install" hidden>
                            Gibt es nur in der installierten App.
                            <details>
                                <summary>So installierst du sie</summary>
                                <p><b>iPhone</b> (ab iOS 16.4): in Safari auf Teilen und dann auf „Zum Home-Bildschirm“ tippen.</p>
                                <p><b>Android</b>: im Menü des Browsers „App installieren“ oder „Zum Startbildschirm hinzufügen“ wählen.</p>
                                <p>Öffne danach den Dienstplan über das neue Symbol und schalte die Push-Meldungen hier ein.</p>
                            </details>
                        </div>
                        <span data-hint="denied" hidden>Du hast Push-Meldungen für den Dienstplan abgelehnt. Erlaube sie in den Einstellungen deines Geräts oder Browsers und öffne diese Seite neu.</span>
                        <span data-hint="unsupported" hidden>Dein Gerät oder Browser unterstützt keine Push-Meldungen. Auf dem iPhone ist mindestens iOS 16.4 nötig.</span>
                        <span data-hint="error" class="text-danger" role="alert" hidden>Das hat nicht geklappt. Bitte prüfe deine Verbindung und versuche es noch einmal.</span>
                    </div>
                    <button type="button" class="btn btn-primary waves-effect" data-action="on" hidden>Einschalten</button>
                    <button type="button" class="btn btn-default waves-effect" data-action="off" hidden>Ausschalten</button>
                </div>
            @endisset
            <p>Worüber möchtest du informiert werden? Die Auswahl gilt für alle deine Gliederungen. Mails zu deinem Konto bekommst du immer.</p>
            @if($mailinglistClients->isNotEmpty())
                <p class="text-muted">
                    {{ $mailinglistClients->join(', ', ' und ') }}: News und Fortbildungen gehen hier an eine Mailingliste. Auf Mails über diese Liste hat die Auswahl keinen Einfluss.
                </p>
            @endif
            <form method="POST" action="{{ route('user.notifications') }}">
                @csrf
                <div class="notify-groups">
                    @foreach($notificationTypes as $group => $types)
                        <section class="notify-group">
                            <h5>{{ $group }}</h5>
                            @foreach($types as $type)
                                <div class="notify-row" role="group" aria-label="{{ \App\NotificationSetting::LABELS[$type] }}">
                                    <i class="material-icons" aria-hidden="true">{{ $icons[$type] ?? 'notifications_none' }}</i>
                                    <span class="notify-label">{{ \App\NotificationSetting::LABELS[$type] }}</span>
                                    <div class="notify-chips">
                                        @foreach($channels as $channel => $name)
                                            @isset(\App\NotificationSetting::DEFAULTS[$type][$channel])
                                                <label class="notify-chip notify-{{ $channel }}">
                                                    <input type="hidden" name="{{ $channel }}[{{ $type }}]" value="0">
                                                    <input type="checkbox" name="{{ $channel }}[{{ $type }}]" value="1" @checked($notificationChoices[$channel][$type] ?? \App\NotificationSetting::DEFAULTS[$type][$channel])>
                                                    <span><i class="material-icons chip-off" aria-hidden="true">close</i><i class="material-icons chip-on" aria-hidden="true">check</i>{{ $name }}</span>
                                                </label>
                                            @endisset
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </section>
                    @endforeach
                </div>
                <button type="submit" class="btn btn-primary waves-effect m-t-20">Speichern</button>
            </form>
        </div>
    </div>
</div>
