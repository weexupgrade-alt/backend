@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.bulk_outbound_order_index')])
        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'name' => __('outbound-orders.order-id'),
                        'key' => "search[like][orderId]",
                        'value' =>  $search['like']['orderId'] ?? null
                    ],
                    [
                        'name' => __('attributes.user_id'),
                        'key' => "search[equals][user_id]",
                        'value' =>  $search['equals']['user_id'] ?? null
                    ],
                    [
                        'name' => 'Tracking',
                        'key' => "search[relates][deliveries.boxes|tracking_no]",
                        'value' =>  $search['relates']['deliveries.boxes|tracking_no'] ?? null
                    ],
                    [
                        'name' => __('订单类型'),
                        'type' => 'select',
                        'key' => "search[equals][type]",
                        'value' => $search['equals']['type'] ?? null,
                        'collections' => collect(App\BulkOutboundOrder::types())->map(function($type) {
                            return [$type['type'], $type['name']];
                        })
                    ],
                    [
                        'name' => __('状态'),
                        'type' => 'select',
                        'key' => "search[equals][state]",
                        'value' => $search['equals']['state'] ?? null,
                        'collections' => collect((new App\BulkOutboundOrder)->getStates())->map(function($state) {
                            return [$state, __('states.' . $state)];
                        })
                    ],

                ]
            ])
            @component('partials.resource-list-table', [
                'resources' => $orders,
                'columns' => [
                    [
                        'title' => __('outbound-orders.order-id'),
                        'key' => 'orderId',
                        'width' => '150px'
                    ],
                    [
                        'title' => __('attributes.user_id'),
                        'key' => 'user_id'
                    ],
                    [
                        'title' => __('订单类型'),
                        'key' => 'type',
                        'width' => '100px',
                    ],
                    [
                        'title' => 'Tracking',
                        'width' => '370px',
                        'fixed-width' => true,
                        'render' => function($item) {
                            return $item->trackings(true);
                        }
                    ],
                    [
                        'title' => 'SKU',
                        'width' => '370px',
                        'fixed-width' => true,
                        'render' => function($item) {
                            return $item->skus(true);
                        }
                    ],
                    [
                        'title' => __('状态'),
                        'render' => function($item) {
                            return __('states.' . $item->state);
                        }
                    ],
                    [
                        'title' => __('app.created-at'),
                        'key' => 'created_at'
                    ],
                    [
                        'title' => __('actions.actions'),
                        'html' => true,
                        'render' => function($item) {
                            return view('admin.bulk.outbound-orders.actions', [
                                'item' => $item
                            ]);
                        }
                    ]
                ]
            ])
            @endcomponent
            @include('components.paginate', ['resource' => $orders])
        @endcomponent
    @endcomponent
@endsection
