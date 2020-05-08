<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
{{-- wait to deleted --}}
@component('partials.resource-list-table', [
                'resources' => $statements,
                'columns' => [
                    [
                        'title' => '流水号',
                        'key' => 'statementId'
                    ],
                    [
                        'title' => '客户ID',
                        'key' => 'user_id'
                    ],
                    [
                        'title' => '入账金额',
                        'key' => 'in'
                    ],
                    [
                        'title' => '出账金额',
                        'key' => 'out'
                    ],
                    [
                        'title' => '服务费',
                        'render' => function($item) {
                            return $item->getDetailPrice('服务费');
                        }
                    ],
                    [
                        'title' => '处理费',
                        'render' => function($item) {
                            return $item->getDetailPrice('处理费');

                        }
                    ],
                    [
                        'title' => '包材费',
                        'render' => function($item) {
                            return $item->getDetailPrice('包材费');
                        }
                    ],
                    [
                        'title' => '燃油费',
                        'render' => function($item) {
                            return $item->getDetailPrice('燃油费');
                        }
                    ],
                    [
                        'title' => '运费',
                        'render' => function($item) {
                            return $item->getDetailPrice('运费');
                        }
                    ],
                    [
                        'title' => '交易前余额',
                        'key' => 'beforeAmount'
                    ],
                    [
                        'title' => '交易后余额',
                        'key' => 'afterAmount'
                    ],
                    [
                        'title' => '备注',
                        'key' => 'remark'
                    ],
                    [
                        'title' => '订单ID',
                        'key' => 'order_id'
                    ],
                    [
                        'title' => '交易时间',
                        'key' => 'created_at'
                    ],
                ]
            ])

@endcomponent