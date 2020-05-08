@component('components.panel', ['title' => __('订单信息')])
    @include('components.attribute-table', [
        'resource' => $order,
        'columns' => [
            [
                'title' => __('outbound-orders.order-id'),
                'key' => 'orderId'
            ],
            [
                'title' => __('attributes.user_id'),
                'key' => 'user_id'
            ],
            [
                'title' => __('类型'),
                'key' => 'type'
            ],
            [
                'title' => __('状态'),
                'render' => function($item) {
                    return __('states.' . $item->state);
                }
            ],
            [
                'title' => __('使用托盘数'),
                'render' => function($item) {
                    return $item->meta['tray_count'] ?? 0;
                }
            ],
            [
                'title' => __("app.created-at"),
                'key' => 'created_at'
            ]
        ]
    ])
@endcomponent