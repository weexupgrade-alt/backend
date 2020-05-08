@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => '创建FBA订单'])
        @component('components.box')
            <vc-outbound-order-form
                    :commodities='{{ \Auth::user()->bulkCommodities()->withoutDisabled()->get() }}'
                    :amazon-addresses='{{ json_encode(config('amazon_warehouses')) }}'
                    type="fba"
            ></vc-outbound-order-form>
        @endcomponent
    @endcomponent
@endsection