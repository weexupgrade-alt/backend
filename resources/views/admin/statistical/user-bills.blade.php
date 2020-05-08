@extends('layouts.admin')

@section('content')
@component('components.content-page', ['title' => '数据统计'])
        @component('components.box')
            @if($status && ($status["user-bill"]["normal"] + $status["user-bill"]["high"]) > 0)
            <p class="text-muted well well-sm no-shadow" style="margin-top: 10px;">
                数据同步中: 普通队列 {{ $status["user-bill"]["normal"] }}, 优先队列 {{ $status["user-bill"]["high"] }}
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

            @component('components.panel', ['title' => '客户欠费账单'])
                @component('components.panel', ['title' => 'TOP欠费账单'])
                <div class="nav-tabs-custom">
                    <ul class="nav nav-tabs">
                        <li role="presentation" @if($type == 'count_top') class="active" @endif>
                            <a href="/admin/statistics/user-bills?type=count_top">欠费账单数TOP</a>
                        </li>
                        <li role="presentation"  @if($type == 'duration_top') class="active" @endif>
                            <a href="/admin/statistics/user-bills?type=duration_top">欠费账单时长TOP</a>
                        </li>
                        <!-- <li role="presentation"  @if($type == 'owe_over_30days') class="active" @endif>
                            <a href="/admin/statistics/user-bills?type=owe_over_30days">欠费30天以上</a>
                        </li> -->
                    </ul>
                </div>
                <table class="table table-bordered table-striped" style="margin-top: 10px;">
                    <thead>
                        <th>客户ID</th>
                        <th>欠费账单总数</th>
                        <th>欠费总额</th>
                        <th>欠费时长</th>
                        <th>占用储位总数(?)</th>
                    <thead>
                    <tbody>
                    @if($topBill)
                        @foreach($topBill as $bill)
                        <tr>
                            <td>{{ $bill->UserID }}</td>
                            <td>{{ $bill->BillCount }}个</td>
                            <td>${{ $bill->OweFeeSum }}</td>
                            <td>{{ $bill->OweFeeDaysMax }}天</td>
                            <td>{{ $bill->ContainerHoldCount }}个</td>
                        </tr>
                        @endforeach
                    @endif
                    </tbody>
                </table>
                @endcomponent
            @endcomponent
        @endcomponent
    @endcomponent
@endsection