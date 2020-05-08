@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => trans('outbound-orders.create-new-outbound-order')])
        @component('components.box')
            <div class="ant-card">
                <?php
                $channels = [];
                foreach(\App\ShippingChannel::all() as $channel){
                    $channels[] = [$channel->getAttribute('chinese_name'), $channel->getAttribute('key')];
                }
                ?>
                <outbound-order-form
                        :commodities="{{ $tuneCommodity }}"
                        :countries='{!! json_encode(config('countries')) !!}'
                        :channels='{!! json_encode($channels) !!}'
                        :warehouse-address='{!! json_encode(App\OrderAddress::warehouse(Auth::user())) !!}'
                        :form-trans='{!! json_encode(trans('outbound-orders')) !!}'
                        save-url='{{ route('home.outbound-orders.store') }}'
                ></outbound-order-form>
            </div>
        @endcomponent
    @endcomponent
@endsection
