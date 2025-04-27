@extends('layouts.print')

@section('styles')
    <style>
        table {
            border-collapse: collapse;
            border-spacing: 0px;
            align-items: center;
            margin-top: 20px;
        }

        table, th, td {
            padding: 5px;
            border: 1px solid black;
            text-align: center;
        }
    </style>
@endsection

@section('content')
    <div class="content">
        <table>
            <thead>
            <tr>
                <th width='400'>ASN编号</th>
                <th>客户ID</th>
            </tr>
            </thead>
            <tbody>
            <tr>
                <td>@include('partials.barCode', ['barCode' => $warehouseEntry->entryId])</td>
                <td>{{ $warehouseEntry->user_id }}</td>
            </tr>
            </tbody>
        </table>

        <table>
            <thead>
            <tr>
                <th>箱号</th>
                <th>No.</th>
                <th>产品图片 <br> Image</th>
                <th>条形码 <br> Bar Code</th>
                <th>产品名称 <br> SKU Name</th>
                <th>数量 <br> Quantity</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($warehouseEntry->boxes as $box)
                @foreach ($box->items as $index => $item)
                    <tr>
                        <td>箱子编号 {{ $box->boxId }}</td>
                        <td>{{ $index + 1 }}</td>
                            <?php
                            $imageUrl = \App\Services\Global\ImageService::square($item->commodity->image);
                            ?>
                        <td>
                                <?php
                            if ($imageUrl) {
                                ?>
                            <img src="{{ $imageUrl }}" width="80"/>
                                <?php
                            }
                                ?>
                        </td>
                        <td>{{ $item->commodity->barCode }}</td>
                        <td>{{ $item->commodity->declareChineseName }} <br> (SKU:{{ $item->SKU }})</td>
                        <td>{{ $item->count }}</td>
                    </tr>
                @endforeach
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
