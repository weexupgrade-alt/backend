@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => __('menu.settings')])
        @component('components.box')
        <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 20px;">
                <form method="POST" action="{{ route('home.settings.index') }}" enctype="multipart/form-data" class="form-horizontal">
                    {!! csrf_field() !!}

                    @include('components.form-item', [
                        'field' => '余额低于多少提醒',
                        'name' => 'balance_lower_than',
                        'value' => $user->balance_lower_than
                    ])

                    @include('components.form-submit-button', [
                        'position' => 'ant-col-sm-offset-7'
                    ])
                </form>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection