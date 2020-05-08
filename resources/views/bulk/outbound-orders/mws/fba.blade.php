@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => '亚马逊用户创建FBA订单'])
        @component('components.box')
            <mws-vc-outbound-order-form
                    :commodities='{{ \Auth::user()->bulkCommodities }}'
                    type="fba"
            ></mws-vc-outbound-order-form>
        @endcomponent
    @endcomponent
@endsection