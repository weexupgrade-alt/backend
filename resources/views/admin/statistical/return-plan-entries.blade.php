@extends('layouts.admin')

@section('content')
@component('components.content-page', ['title' => '数据统计'])
        @component('components.box')
            @if($status && ($status["return-plan-entry"]["normal"] + $status["return-plan-entry"]["high"]) > 0)
            <p class="text-muted well well-sm no-shadow" style="margin-top: 10px;">
                数据同步中: 普通队列 {{ $status["return-plan-entry"]["normal"] }}, 优先队列 {{ $status["return-plan-entry"]["high"] }}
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

            @component('components.panel', ['title' => '退仓仓储'])
                @component('components.panel', ['title' => '仓储信息'])
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>客户ID</th>
                        <th>服务时长</th>
                        <th>储位总数</th>
                        <th>空置储位总数</th>
                        <th>占用储位总数</th>
                    <thead>
                    <tbody>
                    @if($returnPlanEntry)
                        @if ($userId)
                        <td>{{ $userId }}</td>
                        @else
                        <td> - </td>
                        @endif
                        <td>{{ $returnPlanEntry->ServicedDays }}天</td>
                        <td>{{ $warehouseStorage->ContainerCount }}个</td>
                        <td>{{ $warehouseStorage->ContainerEmptyCount }}个</td>
                        <td>{{ $warehouseStorage->ContainerHoldCount }}个</td>
                    @endif
                    </tbody>
                </table>
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>占用免费储位总数</th>
                        <th>占用收费储位总数</th>
                        <th>占用欠费储位总数</th>
                        <th>订单占用储位总数</th>
                    <thead>
                    <tbody>
                    @if($returnPlanEntry)
                        <td>{{ $returnPlanEntry->ContainerHoldFreeCount }}个</td>
                        <td>{{ $returnPlanEntry->ContainerHoldChargeCount }}个</td>
                        <td>{{ $returnPlanEntry->ContainerOweFeeCount }}个</td>
                        <td>{{ $warehouseStorage->ContainerValidOrderCount }}个</td>
                    @endif
                    </tbody>
                </table>

                <table class="table table-bordered table-striped">
                    <thead>
                        <th>全部储位平均占用时长</th>
                        <th>年内储位平均占用时长</th>
                    <thead>
                    <tbody>
                    @if($returnPlanEntry)
                        <td> {{ round($returnPlanEntry->ContainerHoldDaysAverage, 2) }}天 </td>
                        <td> {{ round($returnPlanEntry->ContainerHoldDaysAverageThisYear, 2) }}天 </td>
                    @endif
                    </tbody>
                </table>
                @endcomponent
            @endcomponent
        @endcomponent
    @endcomponent
@endsection