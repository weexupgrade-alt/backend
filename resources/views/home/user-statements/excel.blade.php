{{-- wait to deleted --}}
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
{{--@include('home.user-statements._table', ['resources' => $statements])--}}
@component('partials.resource-list-table', [
                'resources' => $statements,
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
                        'key' => 'basic_shipping_amount'
                    ],
                    [
                        'title' => trans('user-statements.fuel-charge'),
                        'key' => 'fuel_charge'

                    ],
                    [
                        'title' => trans('user-statements.processing-charge'),
                        'key' => 'processing_charge'

                    ],
                    [
                        'title' => trans('user-statements.packing-charge'),
                        'key' => 'packing_charge'

                    ],
                    [
                        'title' => 'Tracking Number',
                        'key' => 'tracking_no',

                    ],
                    [
                        'title' => '姓名',
                        'key' => 'contact_name',
                    ],
                    [
                        'title' => 'State',
                        'key' => 'state',
                    ],
                    [
                        'title' => '城市',
                        'key' => 'city',

                    ],
                    [
                        'title' => '邮编',
                        'key' => 'postal_code',
                    ],
                    [
                        'title' => '地址1',
                        'key' => 'street1',
                    ],
                     [
                        'title' => '地址2',
                        'key' => 'street2',
                    ],
                    [
                        'title' => '联系方式',
                        'key' => 'phone',
                    ],
                    [
                        'title' => '重量',
                        'key' => 'weight'
                    ],
                    [
                        'title' => 'SKU',
                        'key' => 'SKU'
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