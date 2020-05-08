@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('客户归属管理')])
        @component('components.box')
            {{-- <a href="/admin/admin-users/create?role=客户经理&redirect={{ request()->fullUrl() }}" class="btn btn-primary">{{ __('创建客户经理') }}</a> --}}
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
                    ]
                ]
            ])
                @slot('actions')
                    <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route('admin.admin-users.assign-user', '$resourceId') }}"> {{ __('分配客户') }}</a>
                    <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route('admin.admin-users.assigned-users', '$resourceId') }}"> {{ __('查看归属客户') }}</a>
                @endslot
            @endcomponent
        @endcomponent
        @include('components.paginate', ['resource' => $users])
    @endcomponent
@endsection
