@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{trans('user-statements.transaction-amount')}}
        @endslot

        @component('components.box')
            @component('components.panel', ['title' => trans('user-statements.account-information')])
                <p>{{trans('user-statements.current-balance')}}：{{ Auth::user()->balance }}</p>
                <p>{{trans('user-statements.current-credit')}}：{{ Auth::user()->credit }}</p>
            @endcomponent

            @include('components.search-form', [
                'fields' => [
                [
                    'name' => trans('outbound-orders.tracking-number'),
                    'key' => 'queryStatementId',
                    'value' => $queryStatementId
                ],
                [
                    'name' => trans('user-statements.order-id'),
                    'key' => 'queryOrderId',
                    'value' => $queryOrderId
                ],
                [
                    'name' => trans('user-statements.store-name'),
                    'key' => 'queryShopName',
                    'value' => $queryShopName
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
                [
                    'type' => 'date-range',
                    'name' => trans('user-statements.date-range'),
                    'key' => 'queryDateRange',
                    'value' => $queryDateRange,
                ]
                ],
                'lockWarehouses' => true,
                'buttons' => [
                    [
                        'value' => '导出Excel',
                        'class' => 'export-excel'
                    ]
                ]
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
                var newUrl = updateQueryStringParameter(url, 'exportExcel', 'true');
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