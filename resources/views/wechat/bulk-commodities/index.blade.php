@extends('layouts.wechat-home')

@section('content')
    @component('components.content-page')
        @slot('title')
        @endslot

        @component('components.box')
            <form class="form-inline" style="margin-bottom: 10px;">

                <select class="form-control" name="categoryId" style="margin-bottom: 15px;">
                    <option value="">{{ __('commodities.all-category') }}</option>
                    @foreach(config('commodity_categories') as $category)
                        <option value="{{ $category['id'] }}" {{ $categoryId == $category['id'] ? "selected":"" }} >{{ $category['chinese_name'] }}({{ $category['english_name'] }})</option>
                    @endforeach
                </select>

                <div class="form-group" style="display: inline-block;  width: 83%;">
                    <input type="text" class="form-control" placeholder="{{ __('commodities.barcode') }}/SKU" name="barCode" value="{{ $barCode }}">
                </div>

                <input type="hidden" value="commit" name="commit"/>
                <button class="btn btn-primary">{{ __('actions.search') }}</button>
            </form>

            @include('wechat.bulk-commodities.table')

            @include('components.paginate', ['resource' => $commodities])

        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $('#check-all').change(function(e) {
                var checked = e.target.checked;
                if(checked) {
                    $('.commodity-checkbox').prop('checked', true);
                }else {
                    $('.commodity-checkbox').prop('checked', false);
                }
            });

            $("#export-button").click(function () {
                var url = window.location.href;
                var newUrl = updateQueryStringParameter(url, 'exportExcel', 'true');
                var ids = $.map($('.commodity-checkbox:checked'), function(checkbox){
                    return $(checkbox).data('commodity-id');
                });
                newUrl = updateQueryStringParameter(newUrl, 'ids', ids);
                window.open(newUrl);
            });
        })

    </script>
@endsection