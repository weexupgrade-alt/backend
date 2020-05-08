@component('partials.resource-list-table', [
                'resources' => $resources,
               'columns' => [
                    [
                        'title' => 'ID',
                        'key' => 'statementId'
                    ],
                    [
                        'title' => trans('user-statements.deposit-amount'),
                        'key' => 'in'
                    ],
                    [
                        'title' => trans('user-statements.checkout-amount'),
                        'key' => 'out'
                    ],
                    [
                        'title' => trans('user-statements.basic-shipping-amount'),
                        'render' => function($item) {
                            // TODO 费用名称不标准，执行转换，如已存在订单全部统一费用名称，可删除本段代码
                            if($item->getDetailPrice('基础运费')) {
                                    return $item->getDetailPrice('基础运费') +  $item->getDetailPrice('服务费');
                                } else {
                                return $item->getDetailPrice('运费') +  $item->getDetailPrice('服务费');
                                }
                            }
                    ],
                    [
                        'title' => trans('user-statements.fuel-charge'),
                        'render' => function($item) {
                            return $item->getDetailPrice('燃油费');
                        }
                    ],
                    [
                        'title' => trans('user-statements.processing-charge'),
                        'render' => function($item) {
                            return $item->getDetailPrice('处理费');
                        }
                    ],
                    [
                        'title' => __('贴标费'),
                        'render' => function($item) {
                            return $item->getDetailPrice('贴标费');

                        }
                    ],
                    [
                        'title' => trans('user-statements.packing-charge'),
                        'render' => function($item) {
                            // TODO 费用名称不标准，执行转换，如已存在订单全部统一费用名称，可删除本段代码
                            if($item->getDetailPrice('包装费')) {
                                return $item->getDetailPrice('包装费');
                            } else {
                               return $item->getDetailPrice('包材费');
                            }
                        }
                    ],
                    [
                        'title' => 'Tracking Number',
                        'render' => function($item) {
                            return $item->order->tracking_no ?? null;
                        }
                    ],
                    [
                        'title' => '姓名',
                        'render' => function($item) {
                            return $item->order->shipTo->contact_name ?? null;
                        }
                    ],
                    [
                        'title' => 'State',
                        'render' => function($item) {
                            return $item->order->shipTo->state ?? null;
                        }
                    ],
                    [
                        'title' => '城市',
                        'render' => function($item) {
                            return $item->order->shipTo->city ?? null;
                        }
                    ],
                    [
                        'title' => '邮编',
                        'render' => function($item) {
                            return $item->order->shipTo->postal_code ?? null;
                        }
                    ],
                    [
                        'title' => '地址1',
                        'render' => function($item) {
                            return $item->order->shipTo->street1 ?? null;
                        }
                    ],
                     [
                        'title' => '地址2',
                        'render' => function($item) {
                            return $item->order->shipTo->street2 ?? null;
                        }
                    ],
                    [
                        'title' => '联系方式',
                        'render' => function($item) {
                            return $item->order->shipTo->phone ?? null;
                        }
                    ],
                    [
                        'title' => 'SKU',
                        'render' => function($item) {
                            return isset($item->order) ? $item->order->itemsToDescription('SKU') : null;
                        }
                    ],
                    [
                        'title' => trans('user-statements.balance-after-transaction'),
                        'key' => 'afterAmount'
                    ],
                    [
                        'title' => __('备注'),
                        'key' => 'remark'
                    ],
                    [
                        'title' => trans('user-statements.order-id'),
                        'key' => 'order_id'
                    ],
                    [
                        'title' => trans('user-statements.date-range'),
                        'key' => 'created_at'
                    ],
                ]
            ])

@endcomponent