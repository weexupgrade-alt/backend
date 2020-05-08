@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => '创建VC订单'])
        @component('components.box')
            <vc-outbound-order-form
                :commodities='{{ \Auth::user()->bulkCommodities()->withoutDisabled()->get() }}'
            ></vc-outbound-order-form>
        @endcomponent
    @endcomponent
@endsection