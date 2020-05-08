@component('partials.resource-list-table', [
    'resources' => $box->items,
    'columns' => [
       [
        'title' => 'SKU',
        'key' => 'sku',
        'width' => '130px'
       ],[
        'title' => __('commodities.barcode'),
        'render' => function($item) {
            return $item->commodity->barCode;
        }
       ],
       [
        'title' => __('app.total'),
        'key' => 'count'
       ]
    ]
])
@endcomponent