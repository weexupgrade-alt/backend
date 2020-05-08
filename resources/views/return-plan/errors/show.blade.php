@extends('layouts.return')

@push('css')
@endpush

@section('content')
    @component('components.content-page', ['title' => '查看图片'])
        @component('components.box')
            <table class="table table-bordered table-striped">
                <thead>
                <tr>
                    <th>退仓单号</th>
                    <th>扫瞄条码</th>
                    <th>数量</th>
                </tr>
                </thead>
                <tbody>
                @if ($error)
                    <tr>
                        <td>{{ $error->tracking }}</td>
                        <td>{{ $error->barcode }}</td>
                        <td>{{ $error->count }}</td>
                    </tr>
                @endif
                </tbody>
            </table>


            @if ($error && $error->hasImages())
                <div style="margin-top: 10px"></div>
                <table class="table table-bordered table-striped">
                    <thead>
                    <tr>
                        <th>序号</th>
                        <th>图片</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($error->images as $key => $image)
                        <tr>
                            <td>{{ $key+1 }}</td>
                            <td><img src="{{ $image}}" style="width: 50%; border: 1px #ccc solid"/></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        @endcomponent
    @endcomponent
@endsection

