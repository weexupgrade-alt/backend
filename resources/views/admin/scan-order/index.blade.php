@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.scan-order')])
        @component('components.box')
          <scan-order-page
            :packing-materials='{!! json_encode(\App\PackingMaterial::all()->toArray()) !!}'
          ></scan-order-page>
        @endcomponent
    @endcomponent
@endsection
