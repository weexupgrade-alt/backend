@extends('layouts.admin')

@push('css')
    <style>
        td {
            vertical-align: middle !important;
        }
    </style>
@endpush

@section('content')
    @component('components.content-page', ['title' => 'End Of The Day'])
        @component('components.box')
            @component('partials.resource-list-table', [
                'resources' => $orders,
                'columns' => [
                    [
                        'title' => __('outbound-orders.order-id'),
                        'key' => 'orderId'
                    ],
                    [
                        'title' => 'Tracking',
                        'key' => 'tracking_no'
                    ],
                    [
                        'title' => __('货物信息'),
                        'html' => true,
                        'render' => function($order) {
                            return view('partials.resource-list-table', [
                                'resources' => $order->items,
                                'columns' => [
                                    [
                                        'title' => 'SKU',
                                        'render' => function($item) {
                                            return $item->commodity->SKU;
                                        }
                                    ],
                                    [
                                        'title' => __('commodities.barcode'),
                                        'render' => function($item) {
                                            return $item->commodity->barCode;
                                        }
                                    ],
                                    [
                                        'title' => __('需求数量'),
                                        'render' => function($item) {
                                            return $item->count;
                                        }
                                    ],
                                    [
                                        'title' => __('库位'),
                                        'render' => function($item) use($order) {
                                            if ($item->commodity->rackContainerIdByWarehouse($order->warehouse_id)) {
                                                return $item->commodity->rackContainerIdByWarehouse($order->warehouse_id);
                                            }

                                            return $item->commodity->stackContainerIdByWarehouse($order->warehouse_id);
                                        }
                                    ],
                                    [
                                        'title' => __('在库数量'),
                                        'render' => function($item) use ($order) {
                                            return $item->commodity->totalCountByWarehouse($order->warehouse_id);
                                        }
                                    ]
                                ]
                            ]);
                        }
                    ]
                ]
            ])
            @endcomponent
            <div style="margin-top: 10px"></div>
            <a data-disable-with="获取中" data-method="POST" href="{{ route('admin.manifests.store') }}" class="ivu-btn ivu-btn-primary">{{ __('生成当前Manifest') }}</a>
        @endcomponent
    @endcomponent
@endsection