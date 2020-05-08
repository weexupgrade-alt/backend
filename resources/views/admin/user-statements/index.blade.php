@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.user_statements_index')])
        @component('components.box')
            @include('components.search-form', [
              'fields' => [
                [
                  'name' => __('user-statements.transaction-number'),
                  'key' => 'queryStatementId',
                  'value' => $queryStatementId
                ],
                [
                  'name' => __('outbound-orders.order-id'),
                  'key' => 'queryOrderId',
                  'value' => $queryOrderId
                ],
                [
                   'name' => __('attributes.user_id'),
                   'key' => 'queryUserId',
                   'value' => $queryUserId
                ],
                [
                   'name' => __('outbound-orders.store-name'),
                   'key' => 'queryShopName',
                   'value' => $queryShopName
                ],
                [
                    'type' => 'date-range',
                    'name' => __('user-statements.date-range'),
                    'key' => 'queryDateRange',
                    'value' => $queryDateRange,
                ],
                [
                   'type' => 'select',
                   'name' => '类型',
                   'key' => 'queryCatgory',
                   'value' => $queryCatgory,
                   'collections' => [
                     ['out', '出账'],
                     ['in', '入账'],
                   ]
                ],
              ],
              'lockWarehouses' => true,
              'buttons' => [
                  [
                      'value' => __('inventory-logs.export-to-excel'),
                      'class' => 'export-excel',
                      'enable' => app('admin_permission_guard')->can(Route::currentRouteName().".export-excel", $warehouseId)
                  ]
              ],
            ])

            <user-statement-table
                :user-statements="{{json_encode($statements)}}"
            ></user-statement-table>
            @include('components.paginate', ['resource' => $statements])
        @endcomponent
    @endcomponent
@endsection

@section('js')
<script>
    $(function() {
        $(".export-excel").click(function () {
            var url = window.location.href;
            var newUrl = updateQueryStringParameter(url, 'exportExcel', 'true')
            window.location.href = newUrl;
        });

        $('input[data-type="daterange"]').daterangepicker({
            locale: {
                format: 'YYYY-MM-DD'
            },
            startDate: "{{ $startDate ? "{$startDate}" : '2017-01-01'}}",
            endDate: {!! $endDate ? "\"{$endDate}\"" : "moment().format('YYYY-MM-DD')" !!} ,
            ranges: {
                'Today': [moment(), moment()],
                'Yesterday': [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
                'Last 7 Days': [moment().subtract(6, 'days'), moment()],
                'Last 30 Days': [moment().subtract(29, 'days'), moment()],
                'This Month': [moment().startOf('month'), moment().endOf('month')],
                'Last Month': [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')]
            }
        });
    })
</script>
@endsection
