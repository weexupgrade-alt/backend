@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => '授权'])
        @component('components.box')
            @if(\Auth::user()->erp_name == App\User::ERP_MABANG && \Auth::user()->erp_access_token)
                马帮企业ID：{{ \Auth::user()->erp_account_id }} (已授权)
            @else
                <form method="POST" action="{{ route('home.mabang.mabang-authorize') }}" enctype="multipart/form-data" class="form-horizontal">
                    {!! csrf_field() !!}

                    @include('components.form-item', [
                        'field' => '马帮企业ID',
                        'name' => 'erp_account_id',
                        'value' => \Auth::user()->erp_account_id
                    ])

                    @include('components.form-submit-button', ['text' => '授权'])
                </form>
            @endif

        @endcomponent
    @endcomponent
@endsection