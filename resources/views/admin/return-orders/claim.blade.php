@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => '退件认领'])
        @component('components.box')
            <order-claim-page
                source-from="return-order-claim"
            ></order-claim-page>
        @endcomponent
    @endcomponent
@endsection

