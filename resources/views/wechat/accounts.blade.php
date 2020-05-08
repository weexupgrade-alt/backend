@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => __('menu.wechat_authorized_account_settings')])
        @component('components.box')
            <div class="table-responsive">
                <table class="table table-striped table-bordered @if(isset($class)){{$class}}@endif" @if(isset($style)) style="{{ $style }}"@endif>
                    <thead>
                    <tr>
                        <td></td>
                        <td>头像</td>
                        <td>昵称</td>
                        <td>操作</td>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($accounts as $account)
                        <tr>
                            <td>{{ $account['id'] }}</td>
                            <td><img src="{{ $account['avatar'] }}" width="25px" height="25px"></td>
                            <td>{{ $account['nickname'] }}</td>

                            <td>
                                <a href="{{ route("weixin.account.delete", $account) }}" >解除绑定</a>
                            </td>

                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endcomponent
    @endcomponent
@endsection