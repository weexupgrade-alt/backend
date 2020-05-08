{{-- wait to deleted --}}
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />

@include('partials.resource-list-table', [
    'resources' => $commodities,
    'columns' => [
        [
            'title' => '条码',
            'key' => 'barCode'
        ],
        [
            'title' => 'SKU',
            'key' => 'SKU'
        ],
        [
            'title' => '分类',
            'render' => function($item) {
                return $item->category_name;
            }
        ],
        [
            'title' => '产品中文名',
            'key' => 'declareChineseName'
        ],
        [
            'title' => '产品英文名',
            'key' => 'declareEnglishName'
        ],
        [
            'title' => '产品描述',
            'key' => 'description'
        ],
        [
            'title' => '申报价值',
            'key' => 'declareValue'
        ],
        [
            'title' => '重量（g）',
            'key' => 'weight'
        ],
        [
            'title' => '长*宽*高',
            'render' => function($item) {
                return "$item->length * $item->width * $item->height";
            }
        ],
        [
            'title' => '平台SKU',
            'key' => 'platformSKU'
        ],
        [
            'title' => '海关编码',
            'key' => 'hsCode'
        ],
        [
            'title' => '原产地',
            'key' => 'provenance'
        ],
        [
            'title' => '是否带电池',
            'render' => function($item) {
                return $item->hasBattery ? '是' : '否';
            }
        ],
        [
            'title' => '网络地址',
            'key' => 'url'
        ],
        [
            'title' => '状态	',
            'render' => function($item) {
                return ($item->state == 'enabled') ? '启用' : '停用';
            }
        ],
        [
            'title' => '库存',
            'render' => function($item) use($warehouseId) {
                if (get_class($item) == \App\Commodity::class) {
                    return $item->totalCountByWarehouse($warehouseId);
                } else {
                    return $item->storageCountByWarehouseId($warehouseId);
                }
            }
        ],
    ]
])
