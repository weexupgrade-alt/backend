@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => '创建VE订单'])
        @component('components.box')
            <vc-outbound-order-form
                    :commodities='{{ \Auth::user()->bulkCommodities()->withoutDisabled()->get() }}'
                    type="ve"
            ></vc-outbound-order-form>
        @endcomponent
    @endcomponent
@endsection

@push('header-js')
<script>
    {{--window.Laravel.qiniuToken = '{!! \App\Helper::qiniuToken() !!}';--}}
</script>
@endpush
