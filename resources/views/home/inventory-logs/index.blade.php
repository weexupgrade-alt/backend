@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => trans('inventory-logs.order-history')])
        @slot('totalcount')
          {{ $logs->total() }}
        @endslot

        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'name' => 'SKU',
                        'key' => 'querySKU',
                        'value' => $querySKU,
                    ],
                    [
                        'name' => trans('inventory-logs.barcode'),
                        'key' => 'queryBarcode',
                        'value' => $queryBarcode,
                    ],
                    [
                        'type' => 'date-range',
                        'name' => trans('inventory-logs.change-time'),
                        'key' => 'queryDateRange',
                        'value' => $queryDateRange,
                    ],
                    [
                        'type' => 'select',
                        'name' => trans('inventory-logs.type'),
                        'key' => 'queryType',
                        'value' => $queryType,
                        'collections' => [
                            ['out', __('inventory-logs.outbound')],
                            ['in', __('inventory-logs.inbound')]
                        ]
                    ],
                ],
                'buttons' => [
                    [
                        'value' => trans('inventory-logs.export-to-excel'),
                        'class' => 'export-excel'
                    ],
                ]
            ])
            @component('partials.resource-list-table', [
                'resources' => $logs,
                'columns' => [
                    [
                        'title' => trans('inventory-logs.change-time'),
                        'key' => 'created_at'
                    ],
                    [
                        'title' => trans('inventory-logs.barcode'),
                        'render' => function($item) {
                            return $item->commodity->barCode;
                        }
                    ],
                    [
                        'title' => trans('inventory-logs.sku'),
                        'render' => function($item) {
                            return $item->commodity->SKU;
                        }
                    ],
                    [
                        'title' => trans('inventory-logs.increase'),
                        'key' => 'addQuantity'
                    ],
                    [
                        'title' => trans('inventory-logs.decrease'),
                        'key' => 'deduceQuantity'
                    ],
                    [
                        'title' => trans('inventory-logs.quantity-before-change'),
                        'key' => 'beforeQuantity'
                    ],
                    [
                        'title' => trans('inventory-logs.quantity-after-change'),
                        'key' => 'afterQuantity'
                    ],
                    [
                        'title' => trans('inventory-logs.total-quantity'),
                        'key' => 'total_quantity'
                    ],
                    [
                        'title' => trans('inventory-logs.change-mode'),
                        'render' => function($item) {
                            return $item->humanChangeMethod();
                        }
                    ],
                    [
                        'title' => trans('inventory-logs.note'),
                        'key' => 'remark'
                    ],
                ]
            ])
            @endcomponent
            @include('components.paginate', ['resource' => $logs])
        @endcomponent
    @endcomponent
@endsection


@section('js')
    <script>
        $(function() {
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

            $(".export-excel").click(function () {
                var url = window.location.href;
                var newUrl = updateQueryStringParameter(url, 'exportExcel', 'true');
                window.open(newUrl);
            });
        })
    </script>
@endsection
