@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => '退仓认领'])
        @component('components.box')
            <form class="form-horizontal">
                @include('components.form-item', [
                    'field' => 'Tracking',
                    'name' => 'tracking',
                    'value' => $tracking
                ])
                @if($success)
                <div style="margin:0 0 10px 280px; text-align: left">认领成功，扫入WS区的时间: {{$createdAt}}, WS区存放的时长:{{ $days }}天, 请至异常货物处理中继续操作</div>
                @endif
                @include('components.form-submit-button', ['text' => '查询'])
            </form>

        @endcomponent
    @endcomponent
@endsection

@section('js')
    @if($tracking && !$success)
        <script>
            alert('查无结果');
        </script>
    @endif

    @if($success)
        <script>
            alert('认领成功，扫入WS区的时间: {{$createdAt}}, WS区存放的时长:{{ $days }}天, 请至异常货物处理中继续操作');
        </script>
    @endif
@endsection