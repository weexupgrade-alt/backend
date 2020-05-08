@extends('layouts.admin')

@section('content')
@component('components.content-page', ['title' => '数据统计'])
        @component('components.box')
            @if($status && ($status["bulk-commodity"]["normal"] + $status["bulk-commodity"]["high"] + $status["bulk-outbound-order"]["normal"] + $status["bulk-outbound-order"]["high"]) > 0)
            <p class="text-muted well well-sm no-shadow" style="margin-top: 10px;">
                数据同步中: 普通队列 {{ $status["bulk-commodity"]["normal"] + $status["bulk-outbound-order"]["normal"] }}, 优先队列 {{ $status["bulk-commodity"]["high"] + $status["bulk-outbound-order"]["high"] }}
            </p>
            @endif

            @include('components.search-form', [
                'noDefaultWarehouse' => true,
                'fields' => [
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'userId',
                        'value' => $userId
                    ],
                ]
            ])

            @component('components.panel', ['title' => '大宗发货'])
                @component('components.panel', ['title' => '产品信息'])
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>客户ID</th>
                        <th>服务时长</th>
                        <th>SKU总数</th>
                        <th>已激活SKU</th>
                        <th>已禁用SKU</th>
                        <th>库存总数</th>
                        <th>客户平均库存数</th>
                    <thead>
                    <tbody>
                    @if($commodity)
                        @if ($userId)
                        <td>{{ $userId }}</td>
                        @else
                        <td> - </td>
                        @endif
                        <td>{{ $commodity->ServicedDays }}天</td>
                        <td>{{ $commodity->SKUCount }}个</td>
                        <td>{{ $commodity->EnabledSKUCount }}个</td>
                        <td>{{ $commodity->DisabledSKUCount }}个</td>
                        <td>{{ $commodity->StorageCount }}个</td>
                        <td>{{ round($commodity->StoragePerUserAvearge, 2) }}个</td>
                    @endif
                    </tbody>
                </table>
                @endcomponent

                @component('components.panel', ['title' => '订单信息(全部)'])
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>订单总数</th>
                        <th>自提渠道</th>
                        <th>快递渠道</th>
                        <th>卡车渠道</th>
                        <th>SKU总数</th>
                        <th>产品总数</th>
                        <th>平均SKU数/单</th>
                        <th>平均产品数/单</th>
                        <th>平均发货时常(?)</th>
                    <thead>
                    <tbody>
                    @if($outboundOrder)
                        <td>{{ $outboundOrder->OrderCount }}单</td>
                        <td>{{ $outboundOrder->PickedSelfCount }}单</td>
                        <td>{{ $outboundOrder->ExpressCount }}单</td>
                        <td>{{ $outboundOrder->TruckCount }}单</td>
                        <td>{{ $outboundOrder->SKUCount }}个</td>
                        <td>{{ $outboundOrder->CommodityCount }}个</td>
                        <td>{{ round($outboundOrder->SKUAverage, 2) }}个</td>
                        <td>{{ round($outboundOrder->CommodityAverage, 2) }}个</td>
                        <td> ? </td>
                    @endif
                    </tbody>
                </table>
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>托盘使用数</th>
                        <th>包材使用数</th>
                        <th>运费总额</th>
                        <th>包材费总额</th>
                        <th>处理费总额</th>
                        <th>贴标费总额</th>
                        <th>全部费用总额</th>
                        <th>平均总额/单</th>
                    <thead>
                    <tbody>
                    @if($outboundOrder)
                        <td>{{ $outboundOrder->TrayCount }}个</td>
                        <td>{{ $outboundOrder->PackingCount }}个</td>
                        <td>${{ round($outboundOrder->ShippingChargeSum, 2) }}</td>
                        <td>${{ round($outboundOrder->PackingChargeSum, 2) }}</td>
                        <td>${{ round($outboundOrder->HandlerChargeSum, 2) }}</td>
                        <td>${{ round($outboundOrder->TagChargeSum, 2) }}</td>
                        <td>${{ round($outboundOrder->TotalChargeSum, 2) }}</td>
                        <td>${{ round($outboundOrder->TotalChargeAverage, 2) }}</td>
                    @endif
                    </tbody>
                </table>
                @endcomponent

                @component('components.panel', ['title' => '订单信息(年内)'])
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>订单总数</th>
                        <th>自提渠道</th>
                        <th>快递渠道</th>
                        <th>卡车渠道</th>
                        <th>SKU总数</th>
                        <th>产品总数</th>
                        <th>平均SKU数/单</th>
                        <th>平均产品数/单</th>
                        <th>平均发货时常(?)</th>
                    <thead>
                    <tbody>
                    @if($outboundOrder)
                        <td>{{ $outboundOrder->OrderCountThisYear }}单</td>
                        <td>{{ $outboundOrder->PickedSelfCountThisYear }}单</td>
                        <td>{{ $outboundOrder->ExpressCountThisYear }}单</td>
                        <td>{{ $outboundOrder->TruckCountThisYear }}单</td>
                        <td>{{ $outboundOrder->SKUCountThisYear }}个</td>
                        <td>{{ $outboundOrder->CommodityCountThisYear }}个</td>
                        <td>{{ round($outboundOrder->SKUAverageThisYear, 2) }}个</td>
                        <td>{{ round($outboundOrder->CommodityAverageThisYear, 2) }}个</td>
                        <td> ? </td>
                    @endif
                    </tbody>
                </table>
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>托盘使用数</th>
                        <th>包材使用数</th>
                        <th>运费总额</th>
                        <th>包材费总额</th>
                        <th>处理费总额</th>
                        <th>贴标费总额</th>
                        <th>全部费用总额</th>
                        <th>平均总额/单</th>
                    <thead>
                    <tbody>
                    @if($outboundOrder)
                        <td>{{ $outboundOrder->TrayCountThisYear }}个</td>
                        <td>{{ $outboundOrder->PackingCountThisYear }}个</td>
                        <td>${{ round($outboundOrder->ShippingChargeSumThisYear, 2) }}</td>
                        <td>${{ round($outboundOrder->PackingChargeSumThisYear, 2) }}</td>
                        <td>${{ round($outboundOrder->HandlerChargeSumThisYear, 2) }}</td>
                        <td>${{ round($outboundOrder->TagChargeSumThisYear, 2) }}</td>
                        <td>${{ round($outboundOrder->TotalChargeSumThisYear, 2) }}</td>
                        <td>${{ round($outboundOrder->TotalChargeAverageThisYear, 2) }}</td>
                    @endif
                    </tbody>
                </table>
                @endcomponent
            @endcomponent
        @endcomponent
    @endcomponent
@endsection