@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => '账号信息'])
        @component('components.box')
            <div class="ant-card" style="height: 100%;">
                <div class="ant-card-body" style="padding: 20px;">
                @if ($account->id)
                    <form method="POST" action="{{ route('home.settings.mws—accounts.update', $account) }}"
                        enctype="multipart/form-data" class="form-horizontal">
                @else
                    <form method="POST" action="{{ route('home.settings.mws—accounts.store') }}"
                            enctype="multipart/form-data" class="form-horizontal">
                @endif
                        {!! csrf_field() !!}
                        @include('components.form-item', [
                            'field' => '名称',
                            'name' => 'account_name',
                            'value' => $account->account_name
                        ])
                        @include('components.form-item', [
                            'field' => 'AWS_ACCESS_KEY_ID',
                            'name' => 'aws_access_key_id',
                            'value' => $account->aws_access_key_id
                        ])
                        @include('components.form-item', [
                            'field' => 'AWS_SECRET_ACCESS_KEY',
                            'name' => 'aws_secret_access_key',
                                'value' => $account->aws_secret_access_key
                        ])

                        @include('components.form-item', [
                            'field' => 'MERCHANT_ID',
                            'name' => 'merchant_id',
                                'value' => $account->merchant_id
                        ])

                        @include('components.form-submit-button', ['position' => 'ant-col-sm-offset-7'])
                    </form>
                </div>
            </div>
        @endcomponent
    @endcomponent
@endsection