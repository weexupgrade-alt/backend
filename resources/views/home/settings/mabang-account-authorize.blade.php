@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => '授权'])
        @component('components.box')

            @if(\Auth::user()->mabang_access_token)
                马帮企业ID：{{ \Auth::user()->mabang_account_id }} (已授权)
            @else
                <form method="POST" action="{{ route('home.mabang.mabang-authorize') }}" enctype="multipart/form-data" class="form-horizontal">
                    {!! csrf_field() !!}

                    @include('components.form-item', [
                        'field' => '马帮企业ID',
                        'name' => 'mabang_account_id',
                        'value' => \Auth::user()->mabang_account_id
                    ])

                    @include('components.form-submit-button', ['text' => '授权'])
                </form>
            @endif

        @endcomponent
    @endcomponent
@endsection