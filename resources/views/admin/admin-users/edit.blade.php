@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('修改管理员')])
        @component('components.box')
        <div class="ant-card">
            <div class="ant-card-body">
                <form action="{{ route('admin.admin-users.update', $user) }}" method="POST" class="form-horizontal">
                    {{ method_field('PATCH') }}
                    @include('admin.admin-users.form', ['user' => $user])
                </form>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection