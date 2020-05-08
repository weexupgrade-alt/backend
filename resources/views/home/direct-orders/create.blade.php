@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => '创建虚拟仓订单'])
        @component('components.box')
            <div class="ant-card">
                <?php
                $channels = [];
                foreach(\App\ShippingChannel::channelsByKeys(\App\DirectOrder::channelKeys()) as $channel){
                    if($channel->getAttribute('key') !== "ZIPTO_LTWT" && $channel->getAttribute('key') !== "ZIPTO_PS") {
                        $channels[] = [$channel->getAttribute('chinese_name'), $channel->getAttribute('key')];
                    }
                }
                ?>
                <outbound-order-form
                        order-type="direct_order"
                        :countries='{!! json_encode(config('countries')) !!}'
                        :channels='{!! json_encode($channels) !!}'
                        :warehouse-address='{!! json_encode(App\OrderAddress::warehouse(Auth::user())) !!}'
                        save-url='{{ route('home.outbound-orders.store') }}'
                ></outbound-order-form>
            </div>
        @endcomponent
    @endcomponent
@endsection
