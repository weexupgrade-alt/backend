@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => '创建其它平台订单'])
        @component('components.box')
            <vc-outbound-order-form
                    :commodities='{{ \Auth::user()->bulkCommodities()->withoutDisabled()->get() }}'
                    type="other"
            ></vc-outbound-order-form>
        @endcomponent
    @endcomponent
@endsection