@extends('layouts.print')

@section('styles')
<style>
table
{
    border-collapse: collapse;
    border-spacing: 0px;
    align-items: center;
    margin-top: 20px;
    min-width: 500px;
}
table, th, td
{
    padding: 5px;
    border: 1px solid black;
    text-align: center;
}

.header-item {
    display: flex;
}

.page {
    page-break-after:always;
}
</style>
@endsection

@section('content')
    @if($warehouse_entry->orders->count() > 0)
        <div class="page">
            <div>
                <div class="content">
                    <div class="gutter"></div>
                    <div>
                        <h3>提示信息：</h3>
                        <p>
                            1.请将含有仓库地址信息的箱唛贴在外包装上；<br>
                            2.装箱单放入箱内；箱内产品种类及数量必须与装箱单一致；<br>
                            3.箱内的每个产品上必须有产品条码标签，如果需要我们粘贴标签，请在建立<br>
                            入库单时申请增值服务。箱内各类产品请进行物理分割，便于我司收货；<br>
                            未按要求区分，将收取一定的处理费；<br>
                            4.如果货物从境外进口，您需要自行负责清关，包括支付关税。
                        </p>
                    </div>
                    <div class="gutter"></div>
                </div>
            </div>
            <div class="content">
                <div class="gutter"></div>
                <div class="box-header" style="margin-top: 20px;">
                    <div class="header-item">
                    </div>
                    <div class="header-item">
                        <h4>装箱单 Packing List</h4>
                    </div>
                    <div class="header-item" style="text-align: left; padding-left: 100px;">
                        <p>客户ID：{{ $warehouse_entry->user_id }}</p>
                        <p>时间：{{ \Carbon\Carbon::now() }}</p>
                    </div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>虚拟仓订单号 <br> Order Id</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($warehouse_entry->orders as $index => $order)
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <td>{{ $order->orderId }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @foreach ($warehouse_entry->boxes as $key => $box)
        <div class="page">
            <div>
                <div class="content">
                    <div class="gutter"></div>
                    <div>
                        <h3>提示信息：</h3>
                        <p>
                            1.请将含有仓库地址信息的箱唛贴在外包装上；<br>
                            2.装箱单放入箱内；箱内产品种类及数量必须与装箱单一致；<br>
                            3.箱内的每个产品上必须有产品条码标签，箱内各类产品请进行物理分割；<br>
                            4.请按照各国法规粘贴危险品标签；<br>
                            5.如果货物从境外进口，您需要自行负责清关，包括支付关税；<br>
                            6.任何侵权货物将会被即时扣留并移送执法机构。
                        </p>
                    </div>
                    <div class="gutter"></div>
                </div>
            </div>
            <div class="gutter"></div>
            <div class="content">
                <h3>*以下部分为箱唛，请贴在外包装上</h3>
                <div class="cktop">
                    <div class="gutter"></div>
                    <?php
                    $address = \App\OrderAddress::warehouseAddress(\Auth::user());
                    // TODO 20231213 临时处理，到20240101可删除
                    if ($address['code'] == 'NC1') {
                        $address['street1'] = '2011 Nevada Blvd';
                    }
                    ?>
                    <p style="font-size: 25px;line-height: 40px;">
                        收件人：{{ $address['contact_name'] }}<br>
                        收件电话：+1-{{ $address['phone'] }}<br>
                        仓库地址：{{ $address['street1'] }}, {{ $address['city'] }}, {{ $address['state'] }}<br>
                        收件邮编：{{ $address['postal_code'] }}
                    </p>
                    <div class="gutter"></div>
                </div>
                <div class="packtip packtip1">
                    @include('partials.barCode', ['barCode' => $warehouse_entry->entryId.".".$box->boxId])
                </div>
            </div>
            <div class="gutter"></div>
        </div>
        <div class="page">
                <div class="content">
                    <div class="gutter"></div>
                    <div class="box-header" style="margin-top: 20px;">
                        <div class="header-item">
                            <div>
                                <h4>装箱单 Packing List</h4>
                                <h5>箱子编号 {{ $box->boxId }}</h5>
                                @if(isset($is_bulk) && $is_bulk)
                                <h5>箱子序号 {{ $key + 1 }} / {{ count($warehouse_entry->boxes) }}</h5>
                                @endif
                            </div>

                            <div style="text-align: left; padding-left: 100px; padding-top: 10px;">
                                <p style="font-size: 18px;">客户ID：{{ $warehouse_entry->user_id }}</p>
                                <p>时间：{{ \Carbon\Carbon::now() }}</p>
                                @if(isset($is_bulk) && $is_bulk)
                                <h5>是否转运 {{ $warehouse_entry->is_transport ? '是' : '否' }}</h5>
                                @endif
                            </div>
                        </div>
                        @include('partials.barCode', ['barCode' => $warehouse_entry->entryId.".".$box->boxId])
                    </div>
                        <table>
                        <thead>
                        <tr>
                            <th>No.</th>
                            <th>产品图片 <br> Image</th>
                            <th>条形码 <br> Bar Code</th>
                            <th>产品名称 <br> SKU Name</th>
                            <th>数量 <br> Quantity</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($box->items as $index => $item)
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <?php
                                $imageUrl = \App\Services\ImageService::square($item->commodity->image);
                                ?>
                                <td>
                                    <?php
                                    if($imageUrl) {
                                    ?>
                                    <img src="{{ $imageUrl }}" width="80" style="margin-top: 1px; margin-bottom: 1px"/>
                                    <?php
                                    }
                                    ?>
                                </td>
                                <td>{{ $item->commodity->barCode }}</td>
                                <td>{{ $item->commodity->declareChineseName }} <br> (SKU:{{ $item->SKU }})</td>
                                <td>{{ $item->count }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                        <div class="gutter"></div>
                </div>
            </div>

    @endforeach
@endsection
