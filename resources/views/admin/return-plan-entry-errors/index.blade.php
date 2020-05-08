@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => '异常货物处理'])
        @component('components.box')
            @include('components.search-form', [
                'lockWarehouses' => true,
                'fields' => [
                    [
                        'name' => trans('return-plan-entries.tracking-number'),
                        'key' => 'queryTrackingNo',
                        'value' => $queryTrackingNo
                    ],
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'queryUserId',
                        'value' => $queryUserId
                    ],
                ]
            ])

            @component('partials.resource-list-table', [
                'resources' => $errors,
                'columns' => [
                    [
                        'title' => '退仓单号',
                        'render' => function($item) {
                            return $item->tracking;
                        }
                    ],
                    [
                        'title' => '用户',
                        'key' => 'user_id'
                    ],
                    [
                        'title' => '条码',
                        'key' => 'barcode'
                    ],
                    [
                        'title' => '数量',
                        'key' => 'count'
                    ],
                    [
                        'title' => '状态',
                        'render' => function($item) {
                            return __($item->state);
                        }
                    ],
                    [
                        'title' => '操作',
                        'html' => true,
                        'render' => function($item) {
                            return view('admin.return-plan-entry-errors.actions', compact('item'));
                        }
                    ]
                ]
            ])
            @endcomponent

            @include('components.paginate', ['resource' => $errors])
        @endcomponent
    @endcomponent
@endsection
