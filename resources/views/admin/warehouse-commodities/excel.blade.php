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
        'title' => '库存数量',
        'render' => function($item) use($warehouseId) {
            return $item->totalCountByWarehouse($warehouseId);
        }
      ],
      [
        'title' => '库存位置',
        'render' => function($item) use($warehouseId) {
          return $item->storageByWarehouse($warehouseId) ? $item->storageByWarehouse($warehouseId)->container_id  : __('无');
        }
      ],
    ]
  ]
)
@endcomponent