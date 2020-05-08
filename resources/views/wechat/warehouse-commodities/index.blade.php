@extends('layouts.wechat-home')

@section('content')
    @component('components.content-page')
        @slot('title')@endslot

        @component('components.box')
            <form class="form-inline" style="margin-bottom: 10px;">
                <select class="form-control" name="categoryId" style="margin-bottom: 15px;">
                    <option value="">{{ __('commodities.all-category') }}</option>
                    @foreach(config('commodity_categories') as $category)
                        <option value="{{ $category['id'] }}" {{ $categoryId == $category['id'] ? "selected":"" }} >{{ $category['chinese_name'] }}({{ $category['english_name'] }})</option>
                    @endforeach
                </select>
                <div class="form-group" style="display: inline-block;  width: 83%;">
                    <input type="text" class="form-control" placeholder="{{trans('warehouse-commodities.barcode')}}/SKU" name="barCode" value="{{ $barCode }}">
                </div>

                <input type="hidden" value="commit" name="commit"/>
                    <button class="btn btn-primary">{{trans('app.search')}}</button>
            </form>
            @include('wechat.warehouse-commodities.table')
        @endcomponent
    @endcomponent
@endsection


@section('js')
    <link rel="stylesheet" href="../plugins/dataTables.bootstrap.css">
    <script src="../plugins/jquery.dataTables.min.js"></script>
    <script src="../plugins/dataTables.bootstrap.min.js"></script>
    <script>
        $(function() {
            $(".export-excel").click(function () {
                var url = window.location.href;
                var newUrl = updateQueryStringParameter(url, 'exportExcel', 'true')
                window.location.href = newUrl;
            });
            $('.table').DataTable({
                "paging": true,
                "lengthChange": false,
                "searching": false,
                "ordering": true,
                "info": false,
                "autoWidth": true,
                "pageLength": 50,
                "language": {
                    "paginate": {
                        "next": "»",
                        "previous": "«"
                    }
                }
            });
        });
    </script>
@endsection