@extends('statistic._layout')

@section('statistic_head')
    <link rel="stylesheet" href="/plugins/bootstrap-table/bootstrap-table.min.css">
@endsection

@section('statistic')
    @php $hasFormer = $helpers->contains('former', true); @endphp
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    {{$period['label']}}
                    <small>{{$period['running'] ? 'Stand ' . now()->format('d.m.Y') . '. ' : ''}}Zwei Plätze im gleichen Dienst zählen als ein Dienst, unter den Qualifikationen steht jeder Platz.</small>
                </h2>
            </div>
            <div class="body table-responsive">
                <table id="table_helpers" class="table table-striped table-hover" data-show-toggle="true" data-show-columns="true"
                       data-search="true" data-search-highlight="true" data-show-search-clear-button="true"
                       data-cookie="true" data-cookie-id-table="statisticHelpersView"
                       data-filter-control="true" data-sort-select-options="true" data-show-export="true"
                       @if(!Browser::isDesktop()) data-card-view="true" @endif
                >
                    <thead>
                    <tr>
                        <th data-sortable="true" data-field="Name" data-filter-control="input">Name</th>
                        <th data-sortable="true" data-field="Vorname" data-filter-control="input">Vorname</th>
                        @if($hasFormer)<th data-sortable="true" data-field="Mitglied">Mitglied</th>@endif
                        <th data-sortable="true" data-field="Summe">Dienste</th>
                        <th data-sortable="true" data-field="Stunden" data-sorter="germanNumberSorter">Stunden</th>
                        @foreach($qualifications as $qualification)
                            <th data-sortable="true" data-field="quali_{{$qualification->id}}">{{$qualification->short}}</th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($helpers as $helper)
                        <tr>
                            <td>{{$helper->name}}</td>
                            <td>{{$helper->first_name}}</td>
                            @if($hasFormer)<td>{{$helper->former ? 'ausgeschieden' : 'ja'}}</td>@endif
                            <td>{{$helper->services}}</td>
                            <td>{{str_replace('.', ',', round($helper->hours, 1))}}</td>
                            @foreach($qualifications as $qualification)
                                <td>{{$helper->positions[$qualification->id] ?? 0}}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@section('statistic_script')
    <script src="/plugins/bootstrap-table/bootstrap-table.min.js"></script>
    <script src="/plugins/bootstrap-table/extensions/filter-control/bootstrap-table-filter-control.min.js"></script>
    <script src="/plugins/bootstrap-table/extensions/cookie/bootstrap-table-cookie.min.js"></script>
    <script src="/plugins/jquery-tableexport/tableExport.min.js"></script>
    <script src="/plugins/bootstrap-table/extensions/export/bootstrap-table-export.js"></script>
    <script>
        function germanNumberSorter(a, b) {
            return parseFloat(String(a).replace(',', '.')) - parseFloat(String(b).replace(',', '.'));
        }
        $('#table_helpers').bootstrapTable();
    </script>
@endsection
