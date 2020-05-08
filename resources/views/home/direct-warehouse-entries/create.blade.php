@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => '创建虚拟仓头程'])
        @component('components.box')
        <div class="ant-card">
            <warehouse-entry-form
                    :direct-orders='{{ $directOrders->toJson() }}'
                    entry-type="direct_order"
                    save-url="{{ $createUrl }}"
                    upload-url="{{ $uploadUrl }}"
                    redirect-url="{{ $redirectUrl }}"
            ></warehouse-entry-form>
        </div>
        @endcomponent
    @endcomponent
@endsection