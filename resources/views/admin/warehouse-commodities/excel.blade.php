{{-- wait to deleted --}}
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
@component('partials.resource-list-table', [
  'resources' => $resources,
  'columns' => [
      [
        'title' => '条码',
        'render' => function($item) {
          return $item->barCode;
        }
      ],
      [
        'title' => '客户ID',
        'render' => function($item) {
            return $item->user_id;
        }
      ],
      [
        'title' => '申报中文名称',
        'render' => function($item) {
            return $item->declareChineseName;
        }
      ],
      [
        'title' => '申报英文名称',
        'render' => function($item) {
            return $item->declareEnglishName;
        }
      ],
      [
        'title' => '在库总数量',
        'render' => function($item) use($warehouseId) {
            return $item->totalCountByWarehouse($warehouseId);
        }
      ],
      [
        'title' => '分拣占用数量',
        'render' => function($item) use($warehouseId) {
            return $item->sortingCountByWarehouse($warehouseId);
        }
      ],
      [
        'title' => '缺货数量',
        'render' => function($item) use($warehouseId) {
            $remainCount = $item->totalCountByWarehouse($warehouseId) - $item->need_count;
            if ($remainCount < 0) {
                return -$remainCount;
            }
        }
      ],
      [
        'title' => '流通区数量',
        'render' => function($item) use($warehouseId) {
            return $item->rackCountByWarehouse($warehouseId);
        }
      ],
      [
        'title' => '流通区位置',
        'render' => function($item) use($warehouseId) {
            return $item->rackContainerIdByWarehouse($warehouseId) ?? '无';
        }
      ],
      [
        'title' => '密集区数量',
        'render' => function($item) use($warehouseId) {
            return $item->stackCountByWarehouse($warehouseId);
        }
      ],
      [
        'title' => '密集区位置',
        'render' => function($item) use($warehouseId) {
            return $item->stackContainerIdByWarehouse($warehouseId);
        }
      ],
    ]
  ]
)
@endcomponent