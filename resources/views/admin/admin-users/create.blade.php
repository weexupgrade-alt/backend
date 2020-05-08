@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => '创建管理员'])
        @component('components.box')
        <div class="ant-card">
            <div class="ant-card-body">
                <form action="{{ route('admin.admin-users.store') }}" method="POST" class="form-horizontal">
                    @include('admin.admin-users.form', ['user' => $user])
                </form>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection