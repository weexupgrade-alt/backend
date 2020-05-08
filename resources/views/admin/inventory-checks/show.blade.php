@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('盘点单详情')])
        @component('components.box')
            @component('components.panel', ['title' => __('基础信息')])
                <table class="table table-bordered">
                    <thead>
                    <tr>
                        <th>{{ __('盘点单号') }}</th>
                        <th> {{ __('创建人') }}</th>
                        <th>{{ __('app.created-at') }}</th>
                        <th>{{ __('warehouse-entries.note') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr>
                        <td>{{ $check->check_id }}</td>
                        <td>{{ $check->adminUser->name }}</td>
                        <td>{{ $check->created_at }}</td>
                        <td>{{ $check->remark }}</td>
                    </tr>
                    </tbody>
                </table>
            @endcomponent

            @component('components.panel', ['title' => __('盘点信息')])
                <table class="table table-bordered">
                    <thead>
                    <tr>
                        <th>{{ __('commodities.barcode') }}</th>
                        <th>{{ __('commodities.chinese-name') }}</th>
                        <th>{{ __('commodities.english-name') }}</th>
                        <th>{{ __('盘点数量') }}</th>
                        <th>{{ __('warehouse-entries.note') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($check->items as $item)
                        <tr>
                            <?php
                                $commodity = \App\Commodity::find($item['commodity_id']);
                            ?>
                            <td>{{ $commodity->barCode }}</td>
                            <td>{{ $commodity->declareChineseName }}</td>
                            <td>{{ $commodity->declareEnglishName }}</td>
                            <td>{{ $item['check_count'] }}</td>
                            <td>{{ $item['remark'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endcomponent
        @endcomponent
    @endcomponent
@endsection