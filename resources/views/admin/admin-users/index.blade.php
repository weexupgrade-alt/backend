@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.admin-management')])
        @component('components.box')
            <a href="{{ route('admin.admin-users.create') }}" class="ivu-btn ivu-btn-primary">{{ __('创建管理') }}</a>
            <div style="margin-top: 10px;"></div>
            @component('partials.resource-list-table', [
                'resources' => $users,
                'columns' => [
                    [
                        'title' => __('编号'),
                        'key' => 'id'
                    ],
                    [
                        'title' => __('用户名'),
                        'key' => 'username'
                    ],
                    [
                        'title' => __('姓名'),
                        'key' => 'name'
                    ],
                    [
                        'title' => __('默认仓库'),
                        'render' => function($item){
                            return \App\Warehouse::find($item->default_warehouse)->code;
                        }
                    ],
                    [
                        'title' => __('角色'),
                        'render' => function($item){
                            return $item->role->name;
                        }
                    ]
                ]
            ])
                @slot('actions')
                    <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route('admin.admin-users.edit', '$resourceId') }}"> {{ __('actions.edit') }}</a>
                    <a data-method="delete" data-confirm="确定删除？" class="ivu-btn ivu-btn-error ivu-btn-small" href="{{ route('admin.admin-users.destroy', '$resourceId') }}">{{ __('actions.delete') }}</a>
                @endslot
            @endcomponent
        @endcomponent
        @include('components.paginate', ['resource' => $users])
    @endcomponent
@endsection
