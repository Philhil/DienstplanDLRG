{{-- Asked before a user is removed from the client or deleted, filled by the script of the user list --}}
@php $clientName = $authuser->currentclient()->name; @endphp
<div class="modal fade" id="removeModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form method="POST">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h4 class="modal-title" data-kind="remove"><span class="remove-name"></span> aus {{$clientName}} entfernen?</h4>
                    <h4 class="modal-title" data-kind="delete">Konto von <span class="remove-name"></span> löschen?</h4>
                </div>
                <div class="modal-body">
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
                        <p data-kind="remove"><strong>Die Person bleibt hier eingeteilt.</strong> Bitte bei Bedarf selbst umbesetzen:</p>
                        <p data-kind="delete"><strong>Hier fehlt die Person danach:</strong></p>
                        <ul style="max-height: 200px; overflow-y: auto;"></ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-link waves-effect" data-dismiss="modal">Abbrechen</button>
                    <button type="submit" class="btn btn-danger waves-effect" data-kind="remove">Aus Gliederung entfernen</button>
                    <button type="submit" class="btn btn-danger waves-effect" data-kind="delete">Konto löschen</button>
                </div>
            </form>
        </div>
    </div>
</div>
