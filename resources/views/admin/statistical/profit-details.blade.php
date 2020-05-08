@extends('layouts.admin')

@section('content')
@component('components.content-page', ['title' => '数据统计'])
        @component('components.box')
            @component('components.panel', ['title' => '提成详情'])
                @foreach($profits as $profit)
                @component('components.panel', ['title' => $profit->user_id])
                @php $admin = App\AdminUser::find($profit->admin_user_id); @endphp
                <table class="table table-bordered table-striped">
                    <thead>
                        <th>客户ID</th>
                        <th>客户经理</th>
                        <th>结算日</th>
                        <th>总提成</th>
                    <thead>
                    <tbody>
                        <td>{{ $profit->user_id }}</td>
                        <td>{{ $admin->name }}</td>
                        <td>{{ \Carbon\Carbon::parse($profit->planed_at)->format("Y-m-d") }}</td>
                        <td>${{ $profit->profit_amount }}</td>
                    </tbody>
                </table>
                <table class="table table-bordered table-striped">
                    <caption>小包发货</caption>
                    <thead>
                        <th>订单总数</th>
                        <th>处理费总额</th>
                        <th>处理费提成比例</th>
                        <th>订单总提成</th>
                    <thead>
                    <tbody>
                        <td>{{ $profit->detail_table->OutboundOrderCount }}</td>
                        <td>${{ $profit->detail_table->OutboundOrderHandlerCharge }}</td>
                        <td>{{ $profit->detail_table->OutboundOrderHandlerProfitPercent * 100 }}%</td>
                        <td>${{ $profit->detail_table->OutboundOrderProfitAmount }}</td>
                    </tbody>
                </table>
                <table class="table table-bordered table-striped">
                    <caption>大宗发货</caption>
                    <thead>
                        <th>订单总数</th>
                        <th>货物总数</th>
                        <th>运费总额</th>
                        <th>运费提成比例</th>
                        <th>处理费总额</th>
                        <th>处理费提成比例</th>
                        <th>自提费总额</th>
                        <th>自提费提成比例</th>
                        <th>换标费总额</th>
                        <th>换标费提成比例</th>
                        <th>包材费总额</th>
                        <th>包材费提成比例</th>
                        <th>订单总提成</th>
                    <thead>
                    <tbody>
                        <td>{{ $profit->detail_table->BulkOutboundOrderCount }}</td>
                        <td>{{ $profit->detail_table->BulkOutboundOrderCommodityCount }}</td>
                        <td>${{ $profit->detail_table->BulkOutboundOrderShippingCharge }}</td>
                        <td>{{ $profit->detail_table->BulkOutboundOrderShippingProfitPercent * 100 }}%</td>
                        <td>${{ $profit->detail_table->BulkOutboundOrderHandlerCharge }}</td>
                        <td>{{ $profit->detail_table->BulkOutboundOrderHandlerProfitPercent * 100 }}%</td>
                        <td>${{ $profit->detail_table->BulkOutboundOrderPickUpSelfCharge }}</td>
                        <td>{{ $profit->detail_table->BulkOutboundOrderPickUpSelfProfitPercent * 100 }}%</td>
                        <td>${{ $profit->detail_table->BulkOutboundOrderTagCharge }}</td>
                        <td>{{ $profit->detail_table->BulkOutboundOrderTagProfitPercent * 100 }}%</td>
                        <td>${{ $profit->detail_table->BulkOutboundOrderPackingCharge }}</td>
                        <td>{{ $profit->detail_table->BulkOutboundOrderPackingProfitPercent * 100 }}%</td>
                        <td>${{ $profit->detail_table->BulkOutboundOrderProfitAmount }}</td>
                    </tbody>
                </table>
                <table class="table table-bordered table-striped">
                    <caption>大宗储位</caption>
                    <thead>
                        <th>储位费总额</th>
                        <th>储位费提成比例</th>
                        <th>储位费总提成</th>
                    <thead>
                    <tbody>
                        <td>${{ $profit->detail_table->BulkWarehouseStorageCharge }}</td>
                        <td>{{ $profit->detail_table->BulkWarehouseStorageProfitPercent * 100 }}%</td>
                        <td>${{ $profit->detail_table->BulkWarehouseStorageProfitAmount }}</td>
                    </tbody>
                </table>
                @endcomponent
                @endforeach
            @endcomponent
        @endcomponent
    @endcomponent
@endsection