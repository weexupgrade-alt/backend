@extends('layouts.admin')

@section('content')
  @component('components.content-page')
    @slot('title')
      订单详情
    @endslot
    @component('components.box')
      <outbound-order
        :order='{!! $order->toJson() !!}'
      >
      </outbound-order>
    @endcomponent
  @endcomponent
@endsection
