@extends('layouts.admin')

@section('content')
@component('components.content-page', ['title' => '数据统计'])
        @component('components.box')
            @if($status && ($status["commodity"]["normal"] + $status["commodity"]["high"] + $status["outbound-order"]["normal"] + $status["outbound-order"]["high"] + $status["warehouse-entry"]["normal"] + $status["warehouse-entry"]["high"]) > 0)
            <p class="text-muted well well-sm no-shadow" style="margin-top: 10px;">
                数据同步中: 普通队列 {{ $status["commodity"]["normal"] + $status["outbound-order"]["normal"] + $status["warehouse-entry"]["normal"] }}, 优先队列 {{ $status["commodity"]["high"] + $status["outbound-order"]["high"] + $status["warehouse-entry"]["high"] }}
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

            @component('components.panel', ['title' => '小包发货'])
                @component('components.panel', ['title' => '产品信息'])
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>客户ID</th>
                        <th>服务时长</th>
                        <th>SKU总数</th>
                        <th>已激活SKU</th>
                        <th>已禁用SKU</th>
                        <th>库存总数</th>
                        <th>总体积</th>
                        <th>总重量</th>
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
                        <td>{{ round($commodity->VolumeSum, 2) }}m³</td>
                        <td>{{ round($commodity->WeightSum, 2) }}kg</td>
                    @endif
                    </tbody>
                </table>
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>30天内有发货</th>
                        <th>超过180天未发货</th>
                        <th>超过365天未发货</th>
                    <thead>
                    <tbody>
                    @if($commodity)
                        <td>{{ $commodity->LastShippedCountIn30Days }}个</td>
                        <td>{{ $commodity->LastShippedCountOut180Days }}个</td>
                        <td>{{ $commodity->LastShippedCountOut365Days }}个</td>
                    @endif
                    </tbody>
                </table>
                @endcomponent

                @component('components.panel', ['title' => '头程信息'])
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>头程总数</th>
                        <th>已上架总数</th>
                        <th>产品总数</th>
                        <th>平均SKU数/单</th>
                        <th>平均产品数/单</th>
                    <thead>
                    <tbody>
                    @if($warehouseEntry)
                        <td>{{ $warehouseEntry->EntryCount }}单</td>
                        <td>{{ $warehouseEntry->EntryOnShelvesCount }}单</td>
                        <td>{{ $warehouseEntry->CommodityCount }}个</td>
                        <td>{{ round($warehouseEntry->SKUAverage, 2) }}个</td>
                        <td>{{ round($warehouseEntry->CommodityAverage, 2) }}个</td>
                    </tbody>
                    @endif
                </table>
                @endcomponent

                @component('components.panel', ['title' => '订单信息(全部)'])
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>订单总数</th>
                        <th>总重量</th>
                        <th>包材使用数</th>
                        <th>小于1磅订单数</th>
                        <th>运费总额</th>
                        <th>包材费总额</th>
                        <th>处理费总额</th>
                        <th>全部费用总额</th>
                    <thead>
                    <tbody>
                    @if($outboundOrder)
                        <td>{{ $outboundOrder->OrderCount }}单</td>
                        <td>{{ round($outboundOrder->WeightSum, 2) }}kg</td>
                        <td>{{ $outboundOrder->PackingCount }}个</td>
                        <td>{{ $outboundOrder->OrderCountUnder1Pound }}个</td>
                        <td>${{ round($outboundOrder->ShippingChargeSum, 2) }}</td>
                        <td>${{ round($outboundOrder->PackingChargeSum, 2) }}</td>
                        <td>${{ round($outboundOrder->HandlerChargeSum, 2) }}</td>
                        <td>${{ round($outboundOrder->TotalChargeSum, 2) }}</td>
                    @endif
                    </tbody>
                </table>

                <table class="table table-bordered table-striped">
                    <thead>
                        <th>已服务天数</th>
                        <th>SKU总数</th>
                        <th>平均重量/单</th>
                        <th>平均订单数/天</th>
                        <th>平均SKU数/天</th>
                    <thead>
                    <tbody>
                    @if($outboundOrder)
                        <td>{{ $outboundOrder->OrderServicedDays }}天</td>
                        <td>{{ $outboundOrder->OrderSKUCount }}个</td>
                        <td>{{ round($outboundOrder->WeightAverage, 2) }}kg</td>
                        <td>{{ round($outboundOrder->OrderAverageEveryDay, 2) }}单</td>
                        <td>{{ round($outboundOrder->SKUAverageEveryDay, 2) }}个</td>
                    @endif
                    </tbody>
                </table>

                @if($outboundOrder)
                <!-- 所有出库单每一年每个月具体数 -->
                @php
                    $countMonths = $outboundOrder->OrderCountEveryYearMonth;
                @endphp

                <table class="table table-bordered table-striped">
                    <caption>历史订单数/年/月</caption>
                    <thead>
                        <th>年份</th>
                        <th>1月</th>
                        <th>2月</th>
                        <th>3月</th>
                        <th>4月</th>
                        <th>5月</th>
                        <th>6月</th>
                        <th>7月</th>
                        <th>8月</th>
                        <th>9月</th>
                        <th>10月</th>
                        <th>11月</th>
                        <th>12月</th>
                    <thead>
                    <tbody>
                    @foreach($countMonths as $year => $monthsCountPerYear)
                    <tr>
                        <td>{{$year}}</td>
                        @for($index=1;$index<=12; $index++)
                            @if(isset($monthsCountPerYear->{$index."月"}))
                            <td>{{ $monthsCountPerYear->{$index."月"} }}单</td>
                            @else
                            <td> - </td>
                            @endif
                        @endfor
                    </tr>
                    @endforeach
                    </tbody>
                </table>

                @endif

                <!-- 所有出库单每月平均单数 = 每月所有单数/年数 -->
                <table class="table table-bordered table-striped">
                    <caption>历史平均订单数/月</caption>
                    <thead>
                        <th>1月</th>
                        <th>2月</th>
                        <th>3月</th>
                        <th>4月</th>
                        <th>5月</th>
                        <th>6月</th>
                        <th>7月</th>
                        <th>8月</th>
                        <th>9月</th>
                        <th>10月</th>
                        <th>11月</th>
                        <th>12月</th>
                    <thead>
                    <tbody>
                    @if($outboundOrder)
                        @php
                            $index = 1;
                            $orderMonths = $outboundOrder->OrderCountEveryMonthAverage;
                        @endphp
                        @foreach($orderMonths as $count)
                            @if(isset($orderMonths->{$index."月"}))
                            <td>{{ round($orderMonths->{$index."月"}, 2) }}单</td>
                            @else
                            <td> - </td>
                            @endif
                            @php
                                $index++;
                            @endphp
                        @endforeach
                    @endif
                    </tbody>
                </table>

                @if($outboundOrder)
                <!-- 所有出库单每一年每个月发货重量 -->
                @php
                    $weightMonths = $outboundOrder->WeightEveryYearMonth;
                @endphp
                <table class="table table-bordered table-striped">
                    <caption>历史订单重量/年/月</caption>
                    <thead>
                        <th>年份</th>
                        <th>1月</th>
                        <th>2月</th>
                        <th>3月</th>
                        <th>4月</th>
                        <th>5月</th>
                        <th>6月</th>
                        <th>7月</th>
                        <th>8月</th>
                        <th>9月</th>
                        <th>10月</th>
                        <th>11月</th>
                        <th>12月</th>
                    <thead>
                    <tbody>
                    @foreach($weightMonths as $year => $monthsWeightPerYear)
                    <tr>
                        <td>{{$year}}</td>
                        @for($index = 1;$index<=12;$index++)
                            @if(isset($monthsWeightPerYear->{$index."月"}))
                            <td>{{ round($monthsWeightPerYear->{$index."月"}, 2) }}kg</td>
                            @else
                            <td> - </td>
                            @endif
                        @endfor
                    </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif

                <!-- 所有出库单每月平均重量 = 每月所有重量/年数 -->
                <table class="table table-bordered table-striped">
                    <caption>历史平均订单重量/月</caption>
                    <thead>
                        <th>1月</th>
                        <th>2月</th>
                        <th>3月</th>
                        <th>4月</th>
                        <th>5月</th>
                        <th>6月</th>
                        <th>7月</th>
                        <th>8月</th>
                        <th>9月</th>
                        <th>10月</th>
                        <th>11月</th>
                        <th>12月</th>
                    <thead>
                    <tbody>
                    @if($outboundOrder)
                        @php
                            $index = 1;
                            $weightMonths = $outboundOrder->WeightEveryMonthAverage;
                        @endphp
                        @foreach($weightMonths as $count)
                            @if(isset($weightMonths->{$index."月"}))
                            <td>{{ round($weightMonths->{$index."月"}, 2) }}kg</td>
                            @else
                            <td> - </td>
                            @endif
                            @php
                                $index++;
                            @endphp
                        @endforeach
                    @endif
                    </tbody>
                </table>
                @endcomponent

                @component('components.panel', ['title' => '订单信息(年内)'])
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>订单总数</th>
                        <th>总重量</th>
                        <th>包材使用数</th>
                        <th>小于1磅订单数</th>
                        <th>运费总额</th>
                        <th>包材费总额</th>
                        <th>处理费总额</th>
                        <th>全部费用总额</th>
                    <thead>
                    <tbody>
                    @if($outboundOrder)
                        <td>{{ $outboundOrder->OrderCountThisYear }}单</td>
                        <td>{{ round($outboundOrder->WeightSumThisYear, 2) }}kg</td>
                        <td>{{ $outboundOrder->PackingCountThisYear }}个</td>
                        <td>{{ $outboundOrder->OrderCountThisYearUnder1Pound }}单</td>
                        <td>${{ round($outboundOrder->ShippingChargeSumThisYear, 2) }}</td>
                        <td>${{ round($outboundOrder->PackingChargeSumThisYear, 2) }}</td>
                        <td>${{ round($outboundOrder->HandlerChargeSumThisYear, 2) }}</td>
                        <td>${{ round($outboundOrder->TotalChargeSumThisYear, 2) }}</td>
                    @endif
                    </tbody>
                </table>

                <table class="table table-bordered table-striped">
                    <caption>年内订单数/月</caption>
                    <thead>
                        <th>1月</th>
                        <th>2月</th>
                        <th>3月</th>
                        <th>4月</th>
                        <th>5月</th>
                        <th>6月</th>
                        <th>7月</th>
                        <th>8月</th>
                        <th>9月</th>
                        <th>10月</th>
                        <th>11月</th>
                        <th>12月</th>
                    <thead>
                    <tbody>
                    @if($outboundOrder)
                        @php
                            $index = 1;
                            $orderMonths = $outboundOrder->OrderCountThisYearEveryMonth;
                        @endphp
                        @foreach($orderMonths as $count)
                            @if(isset($orderMonths->{$index."月"}))
                            <td>{{ $orderMonths->{$index."月"} }}单</td>
                            @else
                            <td> - </td>
                            @endif
                            @php
                                $index++;
                            @endphp
                        @endforeach
                    @endif
                    </tbody>
                </table>

                <table class="table table-bordered table-striped">
                    <caption>年内订单重量/月</caption>
                    <thead>
                        <th>1月</th>
                        <th>2月</th>
                        <th>3月</th>
                        <th>4月</th>
                        <th>5月</th>
                        <th>6月</th>
                        <th>7月</th>
                        <th>8月</th>
                        <th>9月</th>
                        <th>10月</th>
                        <th>11月</th>
                        <th>12月</th>
                    <thead>
                    <tbody>
                    @if($outboundOrder)
                        @php
                            $index = 1;
                            $weightMonths = $outboundOrder->WeightThisYearEveryMonth;
                        @endphp
                        @foreach($weightMonths as $count)
                            @if(isset($weightMonths->{$index."月"}))
                            <td>{{ round($weightMonths->{$index."月"}, 2) }}kg</td>
                            @else
                            <td> - </td>
                            @endif
                            @php
                                $index++;
                            @endphp
                        @endforeach
                    @endif
                    </tbody>
                </table>
                @endcomponent
            @endcomponent
        @endcomponent
    @endcomponent
@endsection