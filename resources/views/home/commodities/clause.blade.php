@extends('layouts.home')

@section('content')
  @component('components.content-page')
    @slot('title')
      使用条款
    @endslot

    @component('components.box')
      <pre style="width: 100%; white-space: pre-wrap; word-wrap: break-word;">@include('home.commodities.clause-content')</pre>
      <div class="row">
        <div class="col-sm-1">
          <a class="btn btn-success" data-method="PATCH" href="{{ route( $routeNameSpace . '.confirm-caluse') }}" >同意条款</a>
        </div>

        <div class="col-sm-1">
          <a class="btn btn-danger" href="/home">拒绝条款</a>
        </div>
      </div>
    @endcomponent
  @endcomponent
@endsection
