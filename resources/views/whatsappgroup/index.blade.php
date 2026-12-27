@extends('_layouts.application')

@section('content')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    WhatsApp-Gruppen
                    <small>Legt fest, wer in welche Gruppe darf. Der Abgleich zeigt, wer raus und wer rein muss, und ändert selbst nichts in WhatsApp.</small>
                </h2>
                <ul class="header-dropdown m-r--5">
                    <a href="{{ route('whatsappgroup.create') }}" class="btn btn-success waves-effect">
                        <i class="material-icons">playlist_add</i>
                        <span>Hinzufügen</span>
                    </a>
                </ul>
            </div>
            <div class="body table-responsive">
                <table class="table table-striped">
                    <thead>
                    <tr><th>Name</th><th>Wer darf rein</th><th>Letzter Abgleich</th><th>Aktion</th></tr>
                    </thead>
                    <tbody>
                    @forelse($groups as $group)
                        <tr>
                            <td>{{$group->name}}</td>
                            <td>@include('whatsappgroup._rule')</td>
                            <td>@include('whatsappgroup._last_check')</td>
                            <td>
                                <a href="{{ route('whatsappgroup.show', $group->id) }}" class="btn btn-info waves-effect" title="Abgleich und Personen">
                                    <i class="material-icons">compare_arrows</i>
                                </a>
                                <a href="{{ route('whatsappgroup.edit', $group->id) }}" class="btn btn-warning waves-effect" title="Bearbeiten">
                                    <i class="material-icons">mode_edit</i>
                                </a>
                                <form action="{{ route('whatsappgroup.destroy', $group->id) }}" method="post" style="display:inline-block"
                                      onsubmit="return confirm('Einstellungen dieser Gruppe im Tool löschen? Die Gruppe in WhatsApp bleibt bestehen.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger waves-effect" title="Löschen"><i class="material-icons">delete</i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4">Noch keine WhatsApp-Gruppen angelegt</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
