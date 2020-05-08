@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{ __('actions.create') . '' . __('models.return_plan_entry')}}
        @endslot

        @component('components.box')
        <div class="ant-card">
            <return-plan-entry-form
                :commodities="{{ $commodities }}"
                :can-use-check-repair='{{ \Auth::user()->can_use_check_repair ? 1 : 0 }}'
                save-url="{{ $createUrl }}"
                redirect-url="{{ $redirectUrl }}"
                :form-trans='{!! json_encode(trans('return-plan-entries')) !!}'
            ></return-plan-entry-form>
        </div>
        @endcomponent
    @endcomponent
@endsection