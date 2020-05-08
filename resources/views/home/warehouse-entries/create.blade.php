@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{ __('actions.create') . '' . __('models.warehouse_entry')}}
        @endslot

        @component('components.box')
            <div class="ant-card">
                <warehouse-entry-form
                    :commodities="{{ $commodities }}"
                    save-url="{{ $createUrl }}"
                    upload-url="{{ $uploadUrl }}"
                    redirect-url="{{ $redirectUrl }}"
                    :form-trans='{!! json_encode(trans('warehouse-entries')) !!}'
                ></warehouse-entry-form>
            </div>
        @endcomponent
    @endcomponent
@endsection