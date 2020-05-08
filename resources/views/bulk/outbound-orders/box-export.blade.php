{{-- wait to deleted --}}
<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>

@include('partials.resource-list-table', [
    'resources' => $data,
    'columns' => [
        [
            'title' => '箱号',
            'render' => function($item) {
                return $item['boxId'];
            }
        ],
        [
            'title' => '条码',
            'render' => function($item) {
                return $item['barCode'];
            }
        ],
        [
            'title' => 'SKU',
            'render' => function($item) {
                return $item['SKU'];
            }
        ],
        [
            'title' => '数量',
            'render' => function($item) {
                return $item['count'];
            }
        ],
        [
            'title' => '重量',
            'render' => function($item) {
                return $item['weight'];
            }
        ],
        [
            'title' => 'Tracking',
            'render' => function($item) {
                return $item['tracking'];
            }
        ],
        [
            'title' => '长',
            'render' => function($item) {
                return $item['length'];
            }
        ],
                [
            'title' => '宽',
            'render' => function($item) {
                return $item['width'];
            }
        ],
                [
            'title' => '高',
            'render' => function($item) {
                return $item['height'];
            }
        ],
    ]
])
