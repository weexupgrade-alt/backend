@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            商品出入库记录
        @endslot

        @component('components.box')
            @include('components.search-form', [
              'fields' => [
                [
                  'name' => 'barCode',
                  'key' => 'queryCommodityName',
                  'value' => $queryCommodityName
                ],
                [
                    'name' => '类型',
                    'type' => 'select',
                    'key' => "queryType",
                    'value' => $queryType ?? '',
                    'collections' => [
                        ['', '全部'],
                        ['大转小', '大转小'],
                        ['弃置', '弃置'],
                        ['退仓入库', '退仓入库'],
                        ['fba', 'fba'],
                        ['vc', 'vc'],
                        ['ve', 've'],
                    ]
                ],
              ]
            ])
            @component('partials.resource-list-table', [
                'resources' => $logs,
                'columns' => [
                    [
                        'title' => 'ID',
                        'key' => 'id'
                    ],
                    [
                        'title' => '商品',
                        'key' => 'name'
                    ],
                    [
                        'title' => 'barCode',
                        'key' => 'bar_code'
                    ],
                    [
                        'title' => '类型',
                        'key' => 'type'
                    ],
                                        [
                        'title' => '数量',
                        'key' => 'count'
                    ],
                    [
                        'title' => '时间',
                        'key' => 'created_at'
                    ],
                ]
            ])
            @endcomponent
        @endcomponent
@endsection
