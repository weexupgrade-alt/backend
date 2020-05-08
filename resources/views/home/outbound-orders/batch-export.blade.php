{{-- wait to deleted --}}
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />

@include('partials.resource-list-table', [
    'resources' => $orders,
    'columns' => [
        [
            'title' => '订单ID',
            'key' => 'orderId'
        ],
        [
            'title' => '参考号',
            'html' => true,
            'render' => function($item) {
                // 参考号如果是整数，导出Excel时过大会丢失尾部数字，此处加span强制其作为字符串处理
                return "<span>$item->ref_no</span>";
            }
        ],
        [
            'title' => '运输方式',
            'key' => 'shipping_channel_key'
        ],
        [
            'title' => '跟踪号',
            'key' => 'tracking_no'
        ],
        [
            'title' => '订单状态',
            'render' => function($item) {
                return $item->humanState();
            }
        ],
        [
            'title' => '收件国家',
            'render' => function($item) {
                return $item->shipTo->country;
            }
        ],
        [
            'title' => '收件州/省',
            'render' => function($item) {
                return $item->shipTo->state;
            }
        ],
        [
            'title' => '收件城市',
            'render' => function($item) {
                return $item->shipTo->city;
            }
        ],
        [
            'title' => '收件邮编',
            'render' => function($item) {
                return $item->shipTo->postal_code;
            }
        ],
        [
            'title' => '收件人',
            'render' => function($item) {
                return $item->shipTo->contact_name;
            }
        ],
        [
            'title' => '收件电话',
            'render' => function($item) {
                return $item->shipTo->phone;
            }
        ],
        [
            'title' => '订单商品',
            'render' => function($item) {
                return $item->items->filter(function($orderItem){
                    return $orderItem->commodity;
                })->map(function($orderItem) {
                    return "{$orderItem->commodity->SKU} * {$orderItem->count}";
                })->implode(', ');
            }
        ],
        [
            'title' => '订单创建时间',
            'key' => 'created_at'
        ],
                [
            'title' => '扫描出库时间',
            'key' => 'scan_order_at'

        ],
        [
            'title' => 'Arrived Shipping Partner Facility的时间',
            'render' => function($item) {
                if ($item->arrived_shipping_time) {
                    $arr = explode(" ", trim($item->arrived_shipping_time));
                      $months = ['january' => 1,
                                   'february'=> 2,
                                   'march'=> 3,
                                   'april'=> 4,
                                   'may'=> 5,
                                   'june'=> 6,
                                   'july'=> 7,
                                   'august'=> 8,
                                   'september'=> 9,
                                   'october'=> 10,
                                   'november'=> 11,
                                   'december'=> 12];
                    if (isset($arr[0]) && isset($arr[1])) {
                        return " " . $months[$arr[0]] . "/" . $arr[1];
                    }
                    return "";
                }
             }

        ],
        [
            'title' => 'Delivered的时间',
            'render' => function($item) {
                if ($item->delivered_time) {
                     $shippingChannel = \App\ShippingChannel::get($item->shipping_channel_key, true);
                     if ($shippingChannel->getAttribute('api') == 'osm' || $shippingChannel->getAttribute('api') == 'zipto_exp') {
                         $arr = explode(" ", trim(strtolower($item->delivered_time)));
                         $months = ['january' => 1,
                           'february'=> 2,
                           'march'=> 3,
                           'april'=> 4,
                           'may'=> 5,
                           'june'=> 6,
                           'july'=> 7,
                           'august'=> 8,
                           'september'=> 9,
                           'october'=> 10,
                           'november'=> 11,
                           'december'=> 12
                         ];

                         if (count($arr) == 2) {
                                if (isset($arr[0]) && isset($arr[1])) {
                                         if(!isset($months[$arr[0]]))  {
                                           return '';
                                         }
                                         return rtrim($months[$arr[0]] . " " . $arr[1], ",");
                                }
                                return "";
                         }
                     }

                    return $item->delivered_time;
                }

                 return '';
             }


        ],
    ]
])
