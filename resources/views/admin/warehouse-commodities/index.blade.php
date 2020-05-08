@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{trans('warehouse-commodities.inventory-list')}}
        @endslot
        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'name' => trans('warehouse-commodities.barcode') . '/SKU',
                        'key' => 'barCode',
                        'value' => $barCode
                    ],
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'userId',
                        'value' => $userId,
                    ],
                    [
                        'name' => __('attributes.warehouse-position'),
                        'key' => 'search[containerId]',
                        'value' => $search['containerId'] ?? null,
                    ]
                ],
                'buttons' => [
                    [
                        'value' => __('inventory-logs.export-to-excel'),
                        'class' => 'export-excel'
                    ]
                ]
            ])

            @component('partials.resource-list-table', [
              'resources' => $resources,
              'columns' => [
                  [
                    'title' => __('commodities.barcode'),
                    'render' => function($item) {
                      return $item->barCode;
                    }
                  ],
                  [
                    'title' => 'SKU',
                    'key' => 'SKU'
                  ],
                  [
                    'title' => __('attributes.user_id'),
                    'render' => function($item) {
                        return $item->user_id;
                    }
                  ],
                  [
                    'title' => __('commodities.chinese-name'),
                    'render' => function($item) {
                        return $item->declareChineseName;
                    }
                  ],
                  [
                    'title' => __('commodities.english-name'),
                    'render' => function($item) {
                        return $item->declareEnglishName;
                    }
                  ],
                  [
                    'title' => __('attributes.warehouse-total'),
                    'render' => function($item) use($warehouseId) {
                        $count = $item->totalCountByWarehouse($warehouseId);
                        return link_to(route('admin.inventory-logs.index', ['queryBarcode' => $item->barCode]), $count, ['_target' => 'blank']);
                    }
                  ],
                  [
                    'title' => __('attributes.shipping-count'),
                    'render' => function($item) use($warehouseId) {
                        $count = $item->shippingCount($warehouseId);
                        return $count;
                    }
                  ],
                  [
                    'title' => __('attributes.warehouse-sorting-count'),
                    'render' => function($item) use($warehouseId) {
                        return $item->sortingCountByWarehouse($warehouseId);
                    }
                  ],
                  [
                    'title' => __('attributes.warehouse-out-count'),
                    'render' => function($item) use($warehouseId) {
                        $remainCount = $item->totalCountByWarehouse($warehouseId) - $item->need_count;
                        if ($remainCount < 0) {
                            return -$remainCount;
                        }
                    }
                  ],
                  [
                    'title' => __('流通区数量'),
                    'render' => function($item) use($warehouseId) {
                        return $item->rackCountByWarehouse($warehouseId);
                    }
                  ],
                  [
                    'title' => __('流通区位置'),
                    'render' => function($item) use($warehouseId) {
                        return $item->rackContainerIdByWarehouse($warehouseId) ?? __('无');
                    }
                  ],
                  [
                    'title' => __('密集区数量'),
                    'render' => function($item) use($warehouseId) {
                        return $item->stackCountByWarehouse($warehouseId);
                    }
                  ],
                  [
                    'title' => __('密集区位置'),
                    'render' => function($item) use($warehouseId) {
                        return $item->stackContainerIdByWarehouse($warehouseId);
                    }
                  ],
                  [
                    'title' => __('actions.actions'),
                    'html' => true,
                    'render' => function($item) use($warehouseId) {
                        if ($item->rackContainerIdByWarehouse($warehouseId)) {
                            return ' <button class="ivu-btn ivu-btn-primary ivu-btn-small transfer-button" data-warehouse-id="'. $warehouseId . '" data-container-id="'. $item->rackContainerId().'">'. __('actions.transfer') .'</button>';
                        }
                    }
                  ]
               ]])
            @endcomponent
            @include('components.paginate', ['resource' => $resources])
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $(".export-excel").click(function () {
                var url = window.location.href;
                var newUrl = updateQueryStringParameter(url, 'exportExcel', 'true');
                window.open(newUrl);
            });


            $('.transfer-button').click(function() {
                var rackId = $(this).data('container-id');
                var warehouseId = $(this).data('warehouse-id');

                bootbox.prompt("请输入新库位", function(containerId) {
                    if (containerId === null) {
                        return;
                    }

                    $.ajax({
                        method: 'PATCH',
                        url: '{{ route('admin.warehouse-commodities.transfer', 'id') }}'.replace('id', rackId),
                        data: {
                            'containerId': containerId,
                            'warehouseId': warehouseId,
                        },
                        success: function(data) {
                            if (data.state === 'error') {
                                alert(data.message)
                            } else {
                                alert('转移成功');
                                window.location.reload();
                            }
                        },
                    });
                });
            });
        });
    </script>
@endsection
