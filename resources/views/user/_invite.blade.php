<button type="button" class="btn btn-default waves-effect" data-toggle="collapse" data-target="#invite" aria-expanded="false" aria-controls="invite">
    <i class="material-icons">person_add</i> <span>Helfer einladen</span>
</button>
<div class="collapse" id="invite">
    <p class="m-t-15">
        Wer sich über diesen Link registriert, landet direkt bei <b>{{ $authuser->currentclient()->name }}</b> und muss die Gliederung nicht selbst auswählen.
        Freischalten musst du neue Benutzer wie bisher.
    </p>
    <div class="input-group m-b-10">
        <div class="form-line">
            <input type="text" id="invite-url" class="form-control" readonly aria-label="Einladungslink" value="{{ route('register', ['client' => $authuser->currentclient_id]) }}">
        </div>
    </div>
    <button type="button" class="btn btn-primary waves-effect" id="invite-copy"><i class="material-icons">content_copy</i> <span>Link kopieren</span></button>
    <button type="button" class="btn btn-default waves-effect" id="invite-share" style="display: none;"><i class="material-icons">share</i> <span>Teilen</span></button>
    <span id="invite-feedback" class="col-green" role="status"></span>
</div>

<script>
    (function () {
        var input = document.getElementById('invite-url');
        var share = document.getElementById('invite-share');

        document.getElementById('invite-copy').addEventListener('click', function () {
            navigator.clipboard.writeText(input.value).then(function () {
                var feedback = document.getElementById('invite-feedback');
                feedback.textContent = 'Kopiert!';
                setTimeout(function () { feedback.textContent = ''; }, 2500);
            });
        });
        input.addEventListener('focus', function () { input.select(); });

        if (navigator.share) {
            share.style.display = '';
            share.addEventListener('click', function () {
                navigator.share({title: 'Dienstplan', text: @json('Registriere dich hier im Dienstplan von ' . $authuser->currentclient()->name . ':'), url: input.value})
                    .catch(function () {}); //closed without sharing
            });
        }
    })();
</script>
