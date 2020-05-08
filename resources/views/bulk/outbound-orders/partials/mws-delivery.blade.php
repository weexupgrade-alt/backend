@component('components.panel', ['title' => __('基本信息')])
    @include('components.attribute-table', [
        'resource' => $delivery,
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
                'title' => __('亚马逊合作承运'),
                'render' => function($item) {
                    return $item->is_partnered == true ? "是" : "否";
                }
            ],
                        [
                'title' => __('货件类型') .'2',
                'render' => function($item) {
                    return $item->shipment_type ?? null;
                }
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