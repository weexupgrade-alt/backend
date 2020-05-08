@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => __('menu.amazon_account_settings')])
        @component('components.box')
            <a href="{{ route('home.settings.mws—accounts.create') }}" class="ant-btn ant-btn-primary">新建账号</a>
            <div style="margin-top:10px;">
                <table class="table table-striped table-bordered @if(isset($class)){{$class}}@endif" @if(isset($style)) style="{{ $style }}"@endif>
                    <thead>
                    <tr>
                        <td></td>
                        <td>名称</td>
                        <td>AWS_ACCESS_KEY_ID</td>
                        <td>AWS_SECRET_ACCESS_KEY</td>
                        <td>MERCHANT_ID</td>
                        <td>状态</td>
                        <td>操作</td>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($accounts as $account)
                        <tr>
                            <td>{{ $account['id'] }}</td>
                            <td>{{ $account['account_name'] }}</td>
                            <td>{{ $account['aws_access_key_id'] }}</td>
                            <td>{{ $account['aws_secret_access_key'] }}</td>
                            <td>{{ $account['merchant_id'] }}</td>
                            <td>
                                @if ($account['status'] == 1)
                                    <span class="label label-success">使用中</span>
                                @else
                                    <span class="label label-danger">停用</span>
                                @endif

                            <td>
                                <a href="{{ route("home.settings.mws—accounts.edit", $account) }}" >编辑</a>
                                <a href="{{ route("home.settings.mws—accounts.change-status", $account) }}" >
                                    @if ($account['status'] == 1)
                                        停用
                                    @else
                                        启用
                                    @endif
                                </a>
                            @if ($account['status'] == 0)
                                    <a href="{{ route("home.settings.mws—accounts.delete", $account) }}" data-method="delete" data-confirm="确认删除账号？">删除</a>
                                @endif
                            </td>

                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endcomponent
    @endcomponent
@endsection