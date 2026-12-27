{{-- Personen suchen und hinzufügen ($showUrl, $addUrl, $candidates, $qualifications, $filter) --}}
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header"><h2>Personen hinzufügen</h2></div>
            <div class="body table-responsive">
                <form action="{{ $showUrl }}" method="get">
                    <div class="clearfix m-b-20">
                        <div class="col-sm-4 m-r-20">
                            <label for="search">Name</label>
                            <input type="text" id="search" name="search" class="form-control" maxlength="191" value="{{$filter['search']}}">
                        </div>
                        <div class="col-sm-4 m-r-20">
                            <label for="qualification_id">Qualifikation</label>
                            <select id="qualification_id" name="qualification_id" class="form-control show-tick">
                                <option value="">Alle</option>
                                @foreach($qualifications as $qualification)
                                    <option value="{{$qualification->id}}" @selected($filter['qualification_id'] == $qualification->id)>{{$qualification->name}}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-2">
                            <button type="submit" class="btn btn-default waves-effect m-t-25">Filtern</button>
                        </div>
                    </div>
                </form>
                <form action="{{ $addUrl }}" method="post">
                    @csrf
                    @include('groupmember._persons', ['persons' => $candidates, 'prefix' => 'candidate', 'empty' => 'Keine weiteren Personen gefunden'])
                    <button type="submit" class="btn btn-success waves-effect" @disabled($candidates->isEmpty())>Auswahl hinzufügen</button>
                </form>
            </div>
        </div>
    </div>
