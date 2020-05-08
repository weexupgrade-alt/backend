@extends('layouts.wechat-home')

@section('content')
    <ul class="nav nav-pills nav-stacked">
        <li><a href="{{ route('weixin.warehouse.commodities') }}">小包库存</a></li>
        <li><a href="{{ route('weixin.bulk.commodities') }}">大宗库存</a></li>
        <li><a href="{{ route('weixin.warehouse-entries') }}">头程入库订单</a></li>
        <li><a href="{{ route('weixin.outbound-orders') }}">头程出库订单</a></li>
        <li><a href="{{ route('weixin.bulk-warehouse-entries') }}">大宗入库订单</a></li>
        <li><a href="{{ route('weixin.bulk-outbound-orders') }}">大宗出库订单</a></li>
        <li><a href="{{ route('weixin.return-plan') }}">退仓订单</a></li>
    </ul>
@endsection
