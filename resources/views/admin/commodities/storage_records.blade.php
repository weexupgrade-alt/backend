@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
            商品出入库记录
        @endslot

        @component('components.box', ['title' => '出入库记录'])
            @include('components.search-form', [
              'fields' => [
                [
                  'name' => '条码',
                  'key' => 'queryCommodityName',
                  'value' => $queryCommodityName
                ],
                [
                  'name' => '用户ID',
                  'key' => 'queryUserId',
                  'value' => $queryUserId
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
                        ['头程入库', '头程入库'],
                        ['fba', 'FBA'],
                        ['vc', 'VC'],
                        ['ve', 'VE'],
                        ['wayfair', 'Wayfair'],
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
                        'title' => '条码',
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
            @include('components.paginate', ['resource' => $logs])
        @endcomponent
    @endcomponent
@endsection
