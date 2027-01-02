@php
    $channels = array_intersect_key(['mail' => 'E-Mail', 'push' => 'Gerät'], array_flip(\App\NotificationSetting::channels()));
    $withPush = isset($channels['push']);
@endphp
<div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
    <div class="card">
        <div class="header">
            <h2>Benachrichtigungen</h2>
        </div>
        <div class="body">
            @if($withPush)
                <div id="push-device" class="m-b-20" data-key="{{ config('webpush.vapid.public_key') }}" data-token="{{ csrf_token() }}"
                     data-url="{{ route('push.store', [], false) }}" data-check-url="{{ route('push.check', [], false) }}">
                    <button type="button" class="btn btn-primary waves-effect" data-action="on" hidden>Benachrichtigungen auf diesem Gerät einschalten</button>
                    <button type="button" class="btn btn-default waves-effect" data-action="off" hidden>Benachrichtigungen auf diesem Gerät ausschalten</button>
                    <p class="text-muted" data-hint="install" hidden>
                        Benachrichtigungen auf dem Handy gibt es, wenn der Dienstplan als App installiert ist. iPhone (ab iOS 16.4): in Safari auf Teilen und dann auf
                        „Zum Home-Bildschirm“ tippen. Android: im Menü des Browsers „App installieren“ oder „Zum Startbildschirm hinzufügen“ wählen.
                        Danach den Dienstplan über das neue Symbol öffnen und die Benachrichtigungen hier einschalten.
                    </p>
                    <p class="text-muted" data-hint="denied" hidden>Du hast Benachrichtigungen für den Dienstplan abgelehnt. Erlaube sie in den Einstellungen deines Geräts oder Browsers und öffne diese Seite neu.</p>
                    <p class="text-muted" data-hint="unsupported" hidden>Dein Gerät oder Browser unterstützt keine Benachrichtigungen. Auf dem iPhone ist mindestens iOS 16.4 nötig.</p>
                    <p class="text-danger" data-hint="error" role="alert" hidden>Das hat nicht geklappt. Bitte prüfe deine Verbindung und versuche es noch einmal.</p>
                </div>
                <p>Worüber möchtest du informiert werden, per E-Mail oder mit einer Benachrichtigung auf deinen eingeschalteten Geräten? Die Auswahl gilt für alle deine Gliederungen. Mails zu deinem Konto bekommst du immer.</p>
            @else
                <p>Worüber möchtest du per E-Mail informiert werden? Die Auswahl gilt für alle deine Gliederungen. Mails zu deinem Konto bekommst du immer.</p>
            @endif
            @if($mailinglistClients->isNotEmpty())
                <p class="text-muted">
                    {{ $mailinglistClients->join(', ', ' und ') }}: News, Fortbildungen und Wachplan gehen hier an eine Mailingliste. Auf Mails über diese Liste hat die Auswahl keinen Einfluss.
                </p>
            @endif
            <form method="POST" action="{{ route('user.notifications') }}">
                @csrf
                @foreach($notificationTypes as $group => $types)
                    <div class="notification-switch">
                        <h5>{{ $group }}</h5>
                        @if($withPush)
                            @foreach($channels as $name)
                                <small class="text-muted">{{ $name }}</small>
                            @endforeach
                        @endif
                    </div>
                    @foreach($types as $type)
                        <div class="switch notification-switch">
                            {{-- with one switch the text belongs to it --}}
                            <label @if(!$withPush) for="mail-{{ $type }}" @endif>{{ \App\NotificationSetting::LABELS[$type] }}</label>
                            @foreach($channels as $channel => $name)
                                @isset(\App\NotificationSetting::DEFAULTS[$type][$channel])
                                    <label>
                                        <input type="hidden" name="{{ $channel }}[{{ $type }}]" value="0">
                                        <input type="checkbox" id="{{ $channel }}-{{ $type }}" aria-label="{{ \App\NotificationSetting::LABELS[$type] }}: {{ $name }}" name="{{ $channel }}[{{ $type }}]" value="1" @checked($notificationChoices[$channel][$type] ?? \App\NotificationSetting::DEFAULTS[$type][$channel])>
                                        <span class="lever"></span>
                                    </label>
                                @else
                                    <span class="text-muted" aria-hidden="true">–</span>
                                @endisset
                            @endforeach
                        </div>
                    @endforeach
                @endforeach
                <button type="submit" class="btn btn-primary waves-effect m-t-20">Speichern</button>
            </form>
        </div>
    </div>
</div>
