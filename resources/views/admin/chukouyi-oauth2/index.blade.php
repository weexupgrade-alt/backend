@extends('layouts.admin')

@section('content')
    @if($fedexAccessToken)
        <p>FeDex 已授权，Access Token: {{ $fedexAccessToken }}</p>

        <a class="ivu-btn ivu-btn-primary" href="fedex-oauth2/start">刷新FeDex授权</a>
    @else
        <a class="ivu-btn ivu-btn-primary" href="fedex-oauth2/start">开始FeDex授权</a>
    @endif

    @if($uspsAccessToken)
        <p>USPS 已授权，Access Token: {{ $uspsAccessToken }}</p>

        <a class="ivu-btn ivu-btn-primary" href="usps-oauth2/start">刷新USPS授权</a>
    @else
        <a class="ivu-btn ivu-btn-primary" href="usps-oauth2/start">开始USPS授权</a>
    @endif
@endsection