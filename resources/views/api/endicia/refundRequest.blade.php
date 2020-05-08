@extends('api.endicia.requestLayout')

@section('content')
    <GetRefund xmlns="www.envmgr.com/LabelService">
        {!! $refundRequestXml !!}
    </GetRefund>
@endsection
