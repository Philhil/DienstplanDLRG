{{-- Asked before a request is declined or a user is blocked in the client, removed from it or deleted, filled by the script of the user list --}}
@php $clientName = $authuser->currentclient()->name; @endphp
<div class="modal fade" id="removeModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form method="POST">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h4 class="modal-title" data-kind="block"><span class="remove-name"></span> in {{$clientName}} sperren?</h4>
                    <h4 class="modal-title" data-kind="decline">Anfrage von <span class="remove-name"></span> für {{$clientName}} ablehnen?</h4>
                    <h4 class="modal-title" data-kind="remove"><span class="remove-name"></span> aus {{$clientName}} entfernen?</h4>
                    <h4 class="modal-title" data-kind="delete">Konto von <span class="remove-name"></span> löschen?</h4>
                </div>
                <div class="modal-body">
                    <ul data-kind="block">
                        <li>Die Person hat keinen Zugriff mehr auf <strong>{{$clientName}}</strong>, steht in keiner Auswahl mehr und bekommt keine Mails.</li>
                        <li>In geleisteten Diensten bleibt der Name stehen.</li>
                        <li>Offene Meldungen für künftige Dienste werden gelöscht.</li>
                        <li>Andere Gliederungen sind nicht betroffen. Jeder Admin kann die Sperre hier wieder aufheben, Rechte, Status und Tags bleiben dafür gespeichert.</li>
                    </ul>
                    <div class="form-group" data-kind="block">
                        <div class="form-line">
                            <label for="block_reason">Grund (freiwillig, steht im Änderungsprotokoll)</label>
                            <input type="text" id="block_reason" name="reason" class="form-control" maxlength="191">
                        </div>
                        <small class="text-muted">Bitte keine persönlichen oder sensiblen Angaben eintragen.</small>
                    </div>
                    <ul data-kind="decline">
                        <li>Die Anfrage wird gelöscht und die Person bekommt eine Mail.</li>
                        <li>Sie kann jederzeit eine neue Anfrage stellen, auch für eine andere Gliederung.</li>
                        <li>War das Konto noch nie freigegeben und gehört zu keiner anderen Gliederung, wird es ebenfalls gelöscht.</li>
                    </ul>
                    <div class="form-group" data-kind="decline">
                        <div class="form-line">
                            <label for="decline_reason">Grund (freiwillig)</label>
                            <input type="text" id="decline_reason" name="reason" class="form-control" maxlength="191" placeholder="z. B. Bitte registriere dich bei der Ortsgruppe Nord">
                        </div>
                        <small class="text-muted">Die Person liest diesen Text in der Mail. Er steht auch im Änderungsprotokoll.</small>
                    </div>
                    <ul data-kind="remove">
                        <li>Das Konto bleibt für andere Gliederungen bestehen, die Freigabe für <strong>{{$clientName}}</strong> wird gelöscht.</li>
                        <li>Rechte, Status, Herkunft und Tags in dieser Gliederung gehen verloren.</li>
                        <li>Für eine Rückkehr muss die Person die Aufnahme neu beantragen und freigegeben werden.</li>
                        <li>Offene Meldungen für Dienste bleiben stehen.</li>
                    </ul>
                    <ul data-kind="delete">
                        <li>Das Konto wird <strong>in allen Gliederungen endgültig gelöscht</strong>, mit Qualifikationen, Meldungen und Urlaub.</li>
                        <li>In allen Diensten, auch in vergangenen, ist die Position danach wieder frei.</li>
                        <li>Soll die Person nur eine Gliederung verlassen, nutze „Entfernen“ in der Benutzerliste der Gliederung.</li>
                    </ul>
                    <div class="remove-upcoming">
                        <p data-kind="remove block"><strong>Die Person bleibt hier eingeteilt.</strong> Bitte bei Bedarf selbst umbesetzen:</p>
                        <p data-kind="delete"><strong>Hier fehlt die Person danach:</strong></p>
                        <ul style="max-height: 200px; overflow-y: auto;"></ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-link waves-effect" data-dismiss="modal">Abbrechen</button>
                    <button type="submit" class="btn btn-danger waves-effect" data-kind="block">Sperren</button>
                    <button type="submit" class="btn btn-danger waves-effect" data-kind="decline">Anfrage ablehnen</button>
                    <button type="submit" class="btn btn-danger waves-effect" data-kind="remove">Aus Gliederung entfernen</button>
                    <button type="submit" class="btn btn-danger waves-effect" data-kind="delete">Konto löschen</button>
                </div>
            </form>
        </div>
    </div>
</div>
