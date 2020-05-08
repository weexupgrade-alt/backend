@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.inventory-checking')])
        @component('components.box')
            <div>
                <a class="btn btn-primary" href="{{ route('admin.inventory-checks.create') }}">{{ __('actions.create-inventory-checking') }}</a>
            </div>

            <div style="margin-top: 10px"></div>
            @component('partials.resource-list-table', [
                'resources' => $checks,
                'columns' => [
                    [
                        'title' => __('盘点单号'),
                        'key' => 'check_id'
                    ],
                    [
                        'title' => __('创建人'),
                        'render' => function($item) {
                            return $item->adminUser->name;
                        }
                    ],
                    [
                        'title' => __('app.created-at'),
                        'key' => 'created_at'
                    ],
                    [
                        'title' => __('warehouse-entries.note'),
                        'key' => 'remark'
                    ]
                ]
            ])
                @slot('actions')
                    <a href="{{ route('admin.inventory-checks.show', '$resourceId') }}">{{ __('actions.show') }}</a>
                @endslot
            @endcomponent
            @include('components.paginate', ['resource' => $checks])
        @endcomponent
    @endcomponent
@endsection
