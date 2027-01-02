<div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
    <div class="card">
        <div class="header">
            <h2>Benachrichtigungen</h2>
        </div>
        <div class="body">
            <p>Worüber möchtest du per E-Mail informiert werden? Die Auswahl gilt für alle deine Gliederungen. Mails zu deinem Konto bekommst du immer.</p>
            @if($mailinglistClients->isNotEmpty())
                <p class="text-muted">
                    {{ $mailinglistClients->join(', ', ' und ') }}: News, Fortbildungen und Wachplan gehen hier an eine Mailingliste. Auf Mails über diese Liste hat die Auswahl keinen Einfluss.
                </p>
            @endif
            <form method="POST" action="{{ route('user.notifications') }}">
                @csrf
                @foreach($notificationTypes as $group => $types)
                    <h5>{{ $group }}</h5>
                    @foreach($types as $type)
                        <div class="switch notification-switch">
                            <input type="hidden" name="mail[{{ $type }}]" value="0">
                            <label>
                                <span>{{ \App\NotificationSetting::LABELS[$type] }}</span>
                                <input type="checkbox" name="mail[{{ $type }}]" value="1" @checked($mailChoices[$type] ?? \App\NotificationSetting::DEFAULT)>
                                <span class="lever"></span>
                            </label>
                        </div>
                    @endforeach
                @endforeach
                <button type="submit" class="btn btn-primary waves-effect m-t-20">Speichern</button>
            </form>
        </div>
    </div>
</div>
