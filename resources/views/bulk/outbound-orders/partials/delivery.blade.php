@component('components.panel-sub', ['title' => __('基本信息')])
    @if(!starts_with(\Route::currentRouteName(), 'admin'))
    <button class="ivu-btn ivu-btn-primary ivu-btn-small pop-form" data-href="{{ route('bulk.outbound-order-delivery.address-edit', $delivery) }}">填写地址</button>
    @else
    <button class="ivu-btn ivu-btn-primary ivu-btn-small pop-form" data-href="{{ route('admin.bulk-outbound-order-deliveries.address-edit', $delivery) }}">填写地址</button>
    @endif
    <div style="margin-top: 10px;"></div>
    @include('components.attribute-table', [
        'resource' => $delivery,
        'class' => 'wrapline',
        'columns' => [
            [
                'title' => __('仓库编码'),
                'key' => 'warehouse_code'
            ],

            [
                'title' => __('仓库名称'),
                'render' => function($item) {
                    return $item->shipTo->company_name ?? null;
                }
            ],

            [
                'title' => __('收件州'),
                'render' => function($item) {
                    return $item->shipTo->state ?? null;
                }
            ],
            [
                'title' => __('收件城市'),
                'render' => function($item) {
                    return $item->shipTo->city ?? null;
                }
            ],
            [
                'title' => __('收件邮编'),
                'render' => function($item) {
                    return $item->shipTo->postal_code ?? null;
                }
            ],

            [
                'title' => __('收件地址') .'1',
                'render' => function($item) {
                    return $item->shipTo->street1 ?? null;
                }
            ],
            [
                'title' => __('收件地址') .'2',
                'render' => function($item) {
                    return $item->shipTo->street2 ?? null;
                }
            ],
            [
                'title' => __('渠道'),
                'key' => 'shipping_channel_key'
            ],
            [
                'title' => __('箱唛'),
                'render' => function($item) {
                    if ($item->packing_slip_url) {
                        return link_to($item->packing_slip_url, __('箱唛'), ['target' => '_blank']);
                    }
                }
            ],
            [
                'title' => __('提货单'),
                'render' => function($item) {
                    if ($item->bill_of_landing) {
                        return link_to($item->bill_of_landing, __('提货单'), ['target' => '_blank']);
                    }
                }
            ]
        ]
    ])
@endcomponent