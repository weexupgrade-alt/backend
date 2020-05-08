@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.inventory_logs_index')])
        @slot('totalcount')
          {{ $logs->total() }}
        @endslot
        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'queryUserId',
                        'value' => $queryUserId,
                    ],
                    [
                        'name' => 'SKU',
                        'key' => 'querySKU',
                        'value' => $querySKU,
                    ],
                    [
                        'name' => __('commodities.barcode'),
                        'key' => 'queryBarcode',
                        'value' => $queryBarcode,
                    ],
                    [
                        'type' => 'date-range',
                        'name' => __('user-statements.date-range'),
                        'key' => 'queryDateRange',
                        'value' => $queryDateRange,
                    ],
                    [
                        'type' => 'select',
                        'name' => __('inventory-logs.type'),
                        'key' => 'queryType',
                        'value' => $queryType,
                        'collections' => [
                            ['out', __('inventory-logs.outbound')],
                            ['in', __('inventory-logs.inbound')]
                        ]
                    ],
                ]
             ])

            @component('partials.resource-list-table', [
                'resources' => $logs,
                'columns' => [
                    [
                        'title' => __('app.created-at'),
                        'key' => 'created_at'
                    ],
                    [
                        'title' => __('commodities.barcode'),
                        'render' => function($item) {
                            return $item->commodity->barCode;
                        }
                    ],
                    [
                        'title' => __('存储区类型'),
                        'render' => function($item) {
                            return __($item->humanWarehouseArea());
                        }
                    ],
                    [
                        'title' => __('所在柜号'),
                        'key' => 'containerId'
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
        })
    </script>
@endsection
