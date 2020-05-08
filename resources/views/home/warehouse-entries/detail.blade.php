@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            入库单详情
        @endslot

        @component('components.box')


            @component('partials.resource-list-table', [
              'resources' => $data,
              'columns' => [
                    [
                        'title' =>  __('commodities.barcode'),
                        'render' => function($item) {
                          return $item['barCode'];
                        }
                    ],
                    [
                        'title' =>  'SKU',
                        'render' => function($item) {
                          return $item['SKU'];
                        }
                    ],
                    [
                        'title' => __('commodities.chinese-name'),
                        'render' => function($item) {
                          return $item['declareChineseName'];
                        }
                    ],
                    [
                        'title' => __('commodities.english-name'),
                        'render' => function($item) {
                          return $item['declareEnglishName'];
                        }
                     ],
                    [
                        'title' => '计划数量',
                        'render' => function($item) {
                          return $item['count'];
                        }
                    ],
                    [
                        'title' => '实到数量',
                        'render' => function($item) {
                          return $item['real_count'];
                        }
                    ],
                    [
                        'title' => '不合格数量',
                        'render' => function($item) {
                          return $item['unqualified_count'];
                        }
                    ]



                ]
             ])
            @endcomponent

        @endcomponent
    @endcomponent
@endsection

@section('js')

@endsection
