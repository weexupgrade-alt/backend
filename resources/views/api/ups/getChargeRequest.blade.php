@extends('api.ups.requestLayout')

@section('header')
    {!! $headerXml !!}
@endsection

@section('body')
    <ship:ShipConfirmRequest xmlns:ship="http://www.ups.com/XMLSchema/XOLTWS/Ship/v1.0">
    {!! $bodyXml !!}
    </ship:ShipConfirmRequest>
@endsection
