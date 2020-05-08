@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
            商品出入库记录
        @endslot

        @component('components.box', ['title' => '销毁记录'])
            @include('components.search-form', [
              'fields' => [
                [
                  'name' => '条码',
                  'key' => 'barCode',
                  'value' => $barCode
                ],
                [
                  'name' => '储位',
                  'key' => 'container',
                  'value' => $container
                ],
                [
                  'name' => 'tracking',
                  'key' => 'tracking',
                  'value' => $tracking
                ],
                [
                  'name' => '用户',
                  'key' => 'user_id',
                  'value' => $userId
                ]
              ]
            ])
            @component('partials.resource-list-table', [
                'resources' => $records,
                'columns' => [
                    [
                        'title' => 'ID',
                        'key' => 'entry_id'
                    ],
                    [
                        'title' => '用户',
                        'key' => 'user_id'
                    ],

                    [
                        'title' => '条码',
                        'key' => 'barCode'
                    ],
                    [
                        'title' => '储位',
                        'key' => 'container'
                    ],
                    [
                        'title' => 'tracking',
                        'key' => 'tracking'
                    ],
                    [
                        'title' => '数量',
                        'key' => 'number'
                    ],
                    [
                        'title' => '时间',
                        'key' => 'created_at'
                    ],
                ]
            ])
            @endcomponent
            @include('components.paginate', ['resource' => $records])
        @endcomponent
    @endcomponent
@endsection
