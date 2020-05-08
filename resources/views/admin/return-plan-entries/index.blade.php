@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
          退货入库清点
        @endslot

        @component('components.box')
          <return-plan-scan-page></return-plan-scan-page>
        @endcomponent
    @endcomponent
@endsection
