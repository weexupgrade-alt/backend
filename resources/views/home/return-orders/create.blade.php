@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => trans('return-orders.create-new-return-order')])
        @component('components.box')
            <div class="ant-card">
                <return-order-form
                        :commodities="{{ Auth::user()->commodities()->withoutDisabled()->get() }}"
                        :countries='{!! json_encode(config('countries')) !!}'
                        :warehouse-address='{!! json_encode(App\OrderAddress::warehouse(Auth::user())) !!}'
                        save-url='{{ route('home.return-orders.store') }}'
                ></return-order-form>
            </div>
        @endcomponent
    @endcomponent
@endsection