@component('components.panel', ['title' => '分箱结果'])
    @foreach($delivery->boxes as $index => $box)
        <div class="box box-success box-solid">
            <div class="box-header" style="padding: 15px 0 15px 0;">
                <strong>箱子 {{ $index + 1 }}</strong>
            </div>
            <div class="box-body">
                @include('components.attribute-table', [
                   'resource' => $box,
                   'columns' => [
                       [
                           'title' => '重量(g)',
                           'render' => function($item) {
                                return $item->calculateBoxTotalWeight();
                            }
                       ],
                       [
                           'title' => '运费',
                           'key' => 'base_shipping_charge'
                       ],
                       [
                           'title' => 'Tracking',
                           'key' => 'tracking_no'
                       ],
                       [
                            'title' => '类型',
                            'key' => 'type'
                       ],
                       [
                            'title' => '长(in)',
                            'render' => function($item) {
                                return $item->packingMaterial->length ?? null;
                            }
                       ],
                       [
                            'title' => '宽(in)',
                            'render' => function($item) {
                                return $item->packingMaterial->width ?? null;
                            }
                       ],
                       [
                            'title' => '高(in)',
                            'render' => function($item) {
                                return $item->packingMaterial->height ?? null;
                            }
                       ],
                       [
                            'title' => 'Label',
                            'render' => function($item) {
                                if ($item->label_image_url) {
                                    return link_to($item->label_image_url, 'Label', ['target' => '_blank']);
                                }
                            }
                       ]
                   ]
               ])
                <div style="margin-top: 10px;"></div>
                @include('partials.resource-list-table', [
                    'resources' => $box->items,
                    'columns' => [
                        [
                            'title' => 'SKU',
                            'key' => 'SKU'
                        ],
                        [
                            'title' => '数量',
                            'key' => 'count'
                        ]
                    ]
                ])
            </div>
        </div>
    @endforeach
@endcomponent