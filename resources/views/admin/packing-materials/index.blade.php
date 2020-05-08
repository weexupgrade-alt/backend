@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.packing-material-setting')])
        @component('components.box')
            <a href="{{ route($routeNameSpace . '.create') }}" class="ivu-btn ivu-btn-primary">{{ __('创建包材') }}</a>
            <div style="margin-top: 10px;"></div>
            @component('partials.resource-list-table', [
                'resources' => $materials,
                'columns' => [
                    [
                        'title' => __('编号'),
                        'key' => 'id'
                    ],
                    [
                        'title' => __('名称'),
                        'key' => 'name'
                    ],
                    [
                        'title' => __('条码'),
                        'key' => 'full_barcode'
                    ],
                    [
                        'title' => __('收费金额'),
                        'key' => 'charge'
                    ],
                    [
                        'title' => __('长'),
                        'key' => 'length'
                    ],
                    [
                        'title' => __('宽'),
                        'key' => 'width'
                    ],
                    [
                        'title' => __('高'),
                        'key' => 'height'
                    ],
                                        [
                    'title' => __('重量'),
                        'key' => 'weight'
                    ],
                ]
            ])
                @slot('actions')
                    <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route($routeNameSpace . '.edit', '$resourceId') }}">{{ __('actions.edit') }}</a>
                    <a data-method="delete" data-confirm="确定删除？" class="ivu-btn ivu-btn-error ivu-btn-small" href="{{ route($routeNameSpace . '.destroy', '$resourceId') }}">{{ __('actions.delete') }}</a>
                @endslot
            @endcomponent
        @endcomponent
    @endcomponent
@endsection