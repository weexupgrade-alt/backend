@extends('layouts.home')

@section('content')
    <div class="nav-tabs-custom">
        <ul class="nav nav-tabs">
            <li role="presentation" class="active">
                <a href="#createCommodity" data-toggle="tab">{{trans('return-plan-entries.edit-return-plan-order')}}</a>
            </li>
        </ul>
        <div class="tab-content clearfix">
            <div class="tab-pane active" id="createCommodity">
                <return-plan-entry-form
                    :commodities="{{ $commodities }}"
                    :return-plan="{{ $returnPlan }}"
                    :can-use-check-repair='{{ \Auth::user()->can_use_check_repair ? 1 : 0 }}'
                    save-url="{{ $createUrl }}"
                    redirect-url="{{ $redirectUrl }}"
                    :form-trans='{!! json_encode(trans('return-plan-entries')) !!}'
                ></return-plan-entry-form>
            </div>
        </div>
    </div>
@endsection