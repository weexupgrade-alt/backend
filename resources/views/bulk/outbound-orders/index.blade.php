@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => '大宗订单列表'])
        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'name' => __('outbound-orders.order-id'),
                        'key' => "search[like][orderId]",
                        'value' =>  $search['like']['orderId'] ?? null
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
                'style' => 'word-break:break-all',
                'columns' => [
                    [
                        'title' => '订单ID',
                        'key' => 'orderId',
                        'width' => '180px'
                    ],
                    [
                        'title' => '订单类型',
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
                        'title' => '状态',
                        'width' => '220px',
                        'render' => function($item) {
                            return __('states.' . $item->state);
                        }
                    ],
                    [
                        'title' => '创建时间',
                         'width' => '150px',
                        'key' => 'created_at'
                    ],
                    [
                        'title' => '操作',
                        'html' => true,
                        'render' => function($item) {
                            return view('bulk.outbound-orders.actions', [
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