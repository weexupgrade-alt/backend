@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{trans('user-statements.bills')}}
        @endslot

        @component('components.box')
            @component('partials.resource-list-table', [
                'resources' => $bills,
                'columns' => [
                    [
                        'title' => 'ID',
                        'key' => 'id'
                    ],
                    [
                        'title' => __('user-statements.bill-amount'),
                        'key' => 'amount'
                    ],
                    [
                        'title' => __('user-statements.note'),
                        'key' => 'remark'
                    ],
                    [
                        'title' => __('user-statements.bill-state'),
                        'render' => function($item) {
                            if ($item->status == 1) {
                                return '已付';
                            } else {
                                return '未付';
                            }
                        }
                    ],
                    [
                        'title' => __('user-statements.bill-created'),
                        'key' => 'created_at'
                    ],
                ]
            ])

            @endcomponent
            @include('components.paginate', ['resource' => $bills])
        @endcomponent
    @endcomponent
@endsection
