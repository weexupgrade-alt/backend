@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{trans('warehouse-commodities.inventory-list')}}
        @endslot

        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'name' => __('warehouse-commodities.barcode') . '/SKU',
                        'key' => 'barCode',
                        'value' => $barCode
                    ]
                ],
                'buttons' => [
                    [
                        'value' => trans('warehouse-commodities.export-to-excel'),
                        'class' => 'export-excel'
                    ]
                ]
            ])
            @component('partials.resource-list-table', [
                'resources' => $resources,
                'columns' => [
                    [
                        'title' => trans('warehouse-commodities.barcode'),
                        'render' => function($item) {
                        return $item->barCode;
                        }
                    ],
                    [
                        'title' => 'SKU',
                        'render' => function($item) {
                        return $item->SKU;
                        }
                    ],
                    [
                        'title' => trans('warehouse-commodities.chinese-name'),
                        'render' => function($item) {
                            return $item->declareChineseName;
                        }
                    ],
                    [
                        'title' => trans('warehouse-commodities.english-name'),
                        'render' => function($item) {
                            return $item->declareEnglishName;
                        }
                    ],
                    [
                        'title' => trans('warehouse-commodities.weight'),
                        'render' => function($item) {
                            return $item->weight;
                        }
                    ],
                    [
                        'title' => trans('warehouse-commodities.in-stock-quantity'),
                        'render' => function($item) use($warehouseId) {
                            $count = $item->totalCountByWarehouse($warehouseId);
                            return link_to(route('home.inventory-logs.index', ['queryBarcode' => $item->barCode]), $count, ['_target' => 'blank']);
                        }
                    ],
                                        [
                        'title' => trans('warehouse-commodities.shipping-quantity'),
                        'render' => function($item) use($warehouseId) {
                            $count = $item->shippingCount($warehouseId);
                            return link_to(route('home.inventory-logs.index', ['queryBarcode' => $item->barCode]), $count, ['_target' => 'blank']);
                        }
                    ],
                    [
                        'title' => trans('warehouse-commodities.out-of-stock-quantity'),
                        'render' => function($item) use($warehouseId) {
                            $remainCount = $item->totalCountByWarehouse($warehouseId) - $item->need_count;
                            if ($remainCount < 0) {
                                return -$remainCount;
                            }
                        }
                    ]
                ]
            ])
            @endcomponent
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