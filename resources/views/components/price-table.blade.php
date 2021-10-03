<?php
$component = 'components.panel';
$class = $class ?? '';
if (isset($sub)) {
    $component .= $sub;
}
?>
@component($component, ['title' => trans('app.charges-information')])
    @if(isset($priceTable['error']))
        <p>{{trans('app.no-charges-information')}} {{ $priceTable['error'] }}</p>
    @else
        <table style="word-break:break-word;width:100%;">
            <thead class="ant-table-thead {{$class}}">
                <tr>
                    <th>{{trans('app.item-name')}}</th>
                    @if(!isset($hideDiscount) || !$hideDiscount)
                    <th>{{trans('app.base-price')}}</th>
                    <th>{{trans('app.discount')}}</th>
                    @endif
                    <th>{{trans('app.sum-of-money')}}</th>
                </tr>
            </thead>
            <tbody class="ant-table-tbody {{$class}}">
            @php $totalAddtion = 0; @endphp
            @foreach ($priceTable['items'] as $key => $item)
                @php
                if(!empty($item['addtion'])){
                    $addtionPrice = collect($item['addtion'])->sum("price");
                    $totalAddtion += $addtionPrice;
                }
                @endphp
                <tr>
                    <td>{{ $item['name'] }}</td>
                    @if(!isset($hideDiscount) || !$hideDiscount)
                    <td>{{ $item['base'] ?? '--'}}</td>
                    <td>
                        @if(isset($item['operation']['discount']['value']))
                            {{ $item['operation']['discount']['operator'] . $item['operation']['discount']['value'] }}
                        @else
                            --
                        @endif
                    </td>
                    @endif
                    <td>
                        @if(!empty($item['addtion']))
                            {{ $item['price'] - $addtionPrice }}
                        @else
                            {{ $item['price'] }}
                        @endif
                    </td>
                </tr>
            @endforeach
            <tr>
                <!-- 附加费从各个费用中扣除，单独放一行显示 -->
                <td>{{trans('app.additional-charge')}}</td>
                @if(!isset($hideDiscount) || !$hideDiscount)
                <td>{{$totalAddtion}}</td>
                <td>--</td>
                @endif
                <td>{{$totalAddtion}}</td>
            </tr>
            </tbody>
        </table>
        <p style="margin-top:10px;">{{trans('app.total')}}：{{ $priceTable['sum'] }} </p>
    @endif
@endcomponent