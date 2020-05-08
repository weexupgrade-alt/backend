@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{trans('user-statements.bills')}}
        @endslot

        @component('components.box', ['title' => trans('user-statements.bills')])
            @include('components.search-form', [
              'fields' => [
                [
                  'name' => '用户',
                  'key' => 'user_id',
                  'value' => $userId
                ]
              ],
              'lockWarehouses' => true,
            ])
            @component('partials.resource-list-table', [
                'resources' => $bills,
               'columns' => [
                    [
                        'title' => 'ID',
                        'key' => 'id'
                    ],
                    [
                        'title' => '用户',
                        'key' => 'user_id'
                    ],
                    [
                        'title' => '欠费账单金额',
                        'key' => 'amount'
                    ],
                    [
                        'title' => __('备注'),
                        'key' => 'remark'
                    ],
                    [
                        'title' => __('状态'),
                        'render' => function($item) {
                            if ($item->status == 1) {
                                return '已付';
                            } else {
                                return '未付';
                            }
                        }
                    ],
                    [
                        'title' => '欠费账单创建时间',
                        'key' => 'created_at'
                    ]
                ]
            ])

            @endcomponent
            @include('components.paginate', ['resource' => $bills])
        @endcomponent

    @endcomponent
@endsection
