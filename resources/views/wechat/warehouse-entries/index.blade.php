@extends('layouts.wechat-home')

@section('content')
    @component('components.content-page')
        @slot('title')
        @endslot

        @component('components.box')
            <form class="form-inline" style="margin-bottom: 10px;">

                <select class="form-control" name="state" style="margin-bottom: 15px;">
                    <option value="shipping" @if($state == 'shipping') selected @endif>未收货</option>
                    <option value="on_shelves" @if($state == 'on_shelves') selected @endif>已上架</option>
                    <option value="deleted" @if($state == 'deleted') selected @endif>已删除</option>
                </select>

                <div class="form-group" style="display: inline-block;  width: 83%;">
                    <input type="text" class="form-control" placeholder="{{ trans('warehouse-entries.asn-code') }}" name="entryId" value="{{ $entryId }}">
                </div>
                <input type="hidden" value="commit" name="commit"/>
                <button class="btn btn-primary">{{ __('actions.search') }}</button>

            </form>

            @include('wechat.warehouse-entries.table')

            @include('components.paginate', ['resource' => $resources])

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
