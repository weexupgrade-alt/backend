@extends('layouts.home')

@section('content')

        @component('components.content-page')
            @slot('title')
                入库详情
            @endslot

            @component('components.box')

                @component('partials.resource-list-table', [
                  'resources' => $items,
                  'columns' => [
                        [
                            'title' => 'SKU',
                            'key' => 'SKU'
                        ],
                        [
                            'title' => 'barCode',
                            'key' => 'barCode'
                        ],
                        [
                            'title' => '计划数量',
                            'key' => 'count'
                        ],
                        [
                            'title' => '实到数量',
                            'key' => 'real_count'
                        ]
                    ]
                 ])
                @endcomponent
            @endcomponent

        @endcomponent
@endsection
