@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('折扣审核')])
        @component('components.box')
            @if ($user->discounts_review_state == 'in_review')
                <form action="{{ route('admin.users.reviewDiscounts', $user) }}" method="POST" class="ant-form ant-form-vertical ant-form-hide-required-mark">
                    {{ csrf_field() }}
                    {{ method_field('PATCH') }}

                    <div class="ant-card antd-pro-pages-form-advanced-form-style-card">
                        <div class="ant-card-head">
                            <div class="ant-card-head-wrapper"><div class="ant-card-head-title">小包发货</div></div>
                            <div class="ant-card-body">
                                <div class="ant-row" style="margin-left: -8px; margin-right: -8px;">
                                    <div class="ant-col ant-col-sm-24 ant-col-md-12 ant-col-lg-6" style="padding-left: 8px; padding-right: 8px;">
                                        <div class="ant-row ant-form-item" style="margin-bottom:0px;">
                                            <div class="ant-col ant-form-item-label">
                                                <label for="discounts[outbound_processing_charge_discount]" class="ant-form-item-required" title="{{ __('处理费折扣') }}">{{ __('处理费折扣') }}</label>
                                            </div>
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <input disabled placeholder="处理费折扣" type="text" name="discounts[outbound_processing_charge_discount]" id="discounts[outbound_processing_charge_discount]" class="ant-input" value="{{ $discount['outbound_processing_charge_discount'] ?? old('outbound_processing_charge_discount') }}">
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="ant-col ant-col-sm-24 ant-col-md-12 ant-col-lg-6" style="padding-left: 8px; padding-right: 8px;">
                                        <div class="ant-row ant-form-item" style="margin-bottom:0px;">
                                            <div class="ant-col ant-form-item-label">
                                                <label for="discounts[outbound_package_charge_discount]" class="ant-form-item-required" title="{{ __('包材费折扣') }}">{{ __('包材费折扣') }}</label>
                                            </div>
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <input disabled placeholder="包材费折扣" type="text" name="discounts[outbound_package_charge_discount]" id="discounts[outbound_package_charge_discount]" class="ant-input" value="{{ $discount['outbound_package_charge_discount'] ?? old('outbound_package_charge_discount') }}">
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ant-card antd-pro-pages-form-advanced-form-style-card">
                        <div class="ant-card-head">
                            <div class="ant-card-head-wrapper"><div class="ant-card-head-title">虚拟仓发货</div></div>
                            <div class="ant-card-body">
                                <div class="ant-row" style="margin-left: -8px; margin-right: -8px;">
                                    <div class="ant-col ant-col-sm-24 ant-col-md-12 ant-col-lg-6" style="padding-left: 8px; padding-right: 8px;">
                                        <div class="ant-row ant-form-item" style="margin-bottom:0px;">
                                            <div class="ant-col ant-form-item-label">
                                                <label for="discounts[virtual_processing_charge_discount]" class="ant-form-item-required" title="{{ __('处理费折扣') }}">{{ __('处理费折扣') }}</label>
                                            </div>
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <input disabled placeholder="处理费折扣" type="text" name="discounts[virtual_processing_charge_discount]" id="discounts[virtual_processing_charge_discount]" class="ant-input" value="{{ $discount['virtual_processing_charge_discount'] ?? old('virtual_processing_charge_discount') }}">
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="ant-col ant-col-sm-24 ant-col-md-12 ant-col-lg-6" style="padding-left: 8px; padding-right: 8px;">
                                        <div class="ant-row ant-form-item" style="margin-bottom:0px;">
                                            <div class="ant-col ant-form-item-label">
                                                <label for="discounts[virtual_package_charge_discount]" class="ant-form-item-required" title="{{ __('包材费折扣') }}">{{ __('包材费折扣') }}</label>
                                            </div>
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <input disabled placeholder="包材费折扣" type="text" name="discounts[virtual_package_charge_discount]" id="discounts[virtual_package_charge_discount]" class="ant-input" value="{{ $discount['virtual_package_charge_discount'] ?? old('virtual_package_charge_discount') }}">
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ant-card antd-pro-pages-form-advanced-form-style-card">
                        <div class="ant-card-head">
                            <div class="ant-card-head-wrapper"><div class="ant-card-head-title">大宗发货</div></div>
                            <div class="ant-card-body">
                                <div class="ant-row" style="margin-left: -8px; margin-right: -8px;">
                                    <div class="ant-col ant-col-sm-24 ant-col-md-12 ant-col-lg-6" style="padding-left: 8px; padding-right: 8px;">
                                        <div class="ant-row ant-form-item" style="margin-bottom:0px;">
                                            <div class="ant-col ant-form-item-label">
                                                <label for="discounts[bulkoutbound_processing_charge_discount]" class="ant-form-item-required" title="{{ __('处理费折扣') }}">{{ __('处理费折扣') }}</label>
                                            </div>
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <input disabled placeholder="处理费折扣" type="text" name="discounts[bulkoutbound_processing_charge_discount]" id="discounts[bulkoutbound_processing_charge_discount]" class="ant-input" value="{{ $discount['bulkoutbound_processing_charge_discount'] ?? old('bulkoutbound_processing_charge_discount') }}">
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="ant-col ant-col-sm-24 ant-col-md-12 ant-col-lg-6" style="padding-left: 8px; padding-right: 8px;">
                                        <div class="ant-row ant-form-item" style="margin-bottom:0px;">
                                            <div class="ant-col ant-form-item-label">
                                                <label for="discounts[bulkoutbound_package_charge_discount]" class="ant-form-item-required" title="{{ __('包材费折扣') }}">{{ __('包材费折扣') }}</label>
                                            </div>
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <input disabled placeholder="包材费折扣" type="text" name="discounts[bulkoutbound_package_charge_discount]" id="discounts[bulkoutbound_package_charge_discount]" class="ant-input" value="{{ $discount['bulkoutbound_package_charge_discount'] ?? old('bulkoutbound_package_charge_discount') }}">
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="ant-col ant-col-sm-24 ant-col-md-12 ant-col-lg-6" style="padding-left: 8px; padding-right: 8px;">
                                        <div class="ant-row ant-form-item" style="margin-bottom:0px;">
                                            <div class="ant-col ant-form-item-label">
                                                <label for="discounts[bulkoutbound_category_charge_discount]" class="ant-form-item-required" title="{{ __('品类费折扣') }}">{{ __('品类费折扣') }}</label>
                                            </div>
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <input disabled placeholder="品类费折扣" type="text" name="discounts[bulkoutbound_category_charge_discount]" id="discounts[bulkoutbound_category_charge_discount]" class="ant-input" value="{{ $discount['bulkoutbound_category_charge_discount'] ?? old('bulkoutbound_category_charge_discount') }}">
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ant-card antd-pro-pages-form-advanced-form-style-card">
                        <div class="ant-card-head">
                            <div class="ant-card-head-wrapper"><div class="ant-card-head-title">退仓入库</div></div>
                            <div class="ant-card-body">
                                <div class="ant-row" style="margin-left: -8px; margin-right: -8px;">
                                    <div class="ant-col ant-col-sm-24 ant-col-md-12 ant-col-lg-6" style="padding-left: 8px; padding-right: 8px;">
                                        <div class="ant-row ant-form-item" style="margin-bottom:0px;">
                                            <div class="ant-col ant-form-item-label">
                                                <label for="discounts[return_plan_entry_inbound_first_charge_discount]" class="ant-form-item-required" title="{{ __('优先入库费折扣') }}">{{ __('优先入库费折扣') }}</label>
                                            </div>
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <input disabled placeholder="优先入库费折扣" type="text" name="discounts[return_plan_entry_inbound_first_charge_discount]" id="discounts[return_plan_entry_inbound_first_charge_discount]" class="ant-input" value="{{ $discount['return_plan_entry_inbound_first_charge_discount'] ?? old('return_plan_entry_inbound_first_charge_discount') }}">
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ant-card antd-pro-pages-form-advanced-form-style-card">
                        <div class="ant-card-head">
                            <div class="ant-card-head-wrapper"><div class="ant-card-head-title">退仓储位</div></div>
                            <div class="ant-card-body">
                                <div class="ant-row" style="margin-left: -8px; margin-right: -8px;">
                                    <div class="ant-col ant-col-sm-24 ant-col-md-12 ant-col-lg-6" style="padding-left: 8px; padding-right: 8px;">
                                        <div class="ant-row ant-form-item" style="margin-bottom:0px;">
                                            <div class="ant-col ant-form-item-label">
                                                <label for="discounts[bulk_storage_charge_discount]" class="ant-form-item-required" title="{{ __('储位费折扣') }}">{{ __('储位费折扣') }}</label>
                                            </div>
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <input disabled placeholder="储位费折扣" type="text" name="discounts[bulk_storage_charge_discount]" id="discounts[bulk_storage_charge_discount]" class="ant-input" value="{{ $discount['bulk_storage_charge_discount'] ?? old('bulk_storage_charge_discount') }}">
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ant-card antd-pro-pages-form-advanced-form-style-card">
                        <div class="ant-card-head">
                            <div class="ant-card-head-wrapper"><div class="ant-card-head-title">退仓维修检测</div></div>
                            <div class="ant-card-body">
                                <div class="ant-row" style="margin-left: -8px; margin-right: -8px;">
                                    <div class="ant-col ant-col-sm-24 ant-col-md-12 ant-col-lg-6" style="padding-left: 8px; padding-right: 8px;">
                                        <div class="ant-row ant-form-item" style="margin-bottom:0px;">
                                            <div class="ant-col ant-form-item-label">
                                                <label for="discounts[return_check_repair_tag_charge_discount]" class="ant-form-item-required" title="{{ __('贴标费折扣') }}">{{ __('贴标费折扣') }}</label>
                                            </div>
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <input disabled placeholder="贴标费折扣" type="text" name="discounts[return_check_repair_tag_charge_discount]" id="discounts[return_check_repair_tag_charge_discount]" class="ant-input" value="{{ $discount['return_check_repair_tag_charge_discount'] ?? old('return_check_repair_tag_charge_discount') }}">
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ant-card antd-pro-pages-form-advanced-form-style-card">
                        <div class="ant-card-head">
                            <div class="ant-card-head-wrapper"><div class="ant-card-head-title">ZIPTO EXP重量区间折扣</div></div>
                            <div class="ant-card-body">
                                <div class="ant-row" style="margin-left: -8px; margin-right: -8px;">
                                    @foreach($weightZone AS $key => $val)
                                    <div class="ant-col ant-col-sm-24 ant-col-md-12 ant-col-lg-6" style="padding-left: 8px; padding-right: 8px;">
                                        <div class="ant-row ant-form-item" style="margin-bottom:0px;">
                                            <div class="ant-col ant-form-item-label">
                                                <label for="discounts[weight][{{$val['weight']}}]" class="ant-form-item-required" title="{{ $val['weight'] }} (g)">{{ $val['weight'] }} (g)</label>
                                            </div>
                                            <div class="ant-col ant-form-item-control-wrapper">
                                                <div class="ant-form-item-control">
                                                    <span class="ant-form-item-children">
                                                        <input disabled placeholder="运费折扣" type="text" name="discounts[weight][{{$val['weight']}}]" id="discounts[weight][{{$val['weight']}}]" class="ant-input" value="{{ $discount['weight'][$val['weight']] ?? '' }}">
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item" style="margin-bottom:0px;" style="margin-top: 32px;">
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-10">
                            <div class="ant-form-item-control">
                                <div class="ant-form-item-children">
                                    <button type="submit" class="ant-btn ant-btn-primary ant-btn-two-chinese-chars">
                                        <span>保存</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            @else
                未提交审核
                <a href="{{ route('admin.users.index') }}" class="ant-btn ant-btn-primary ant-btn-two-chinese-chars" style="margin-left:10px;">
                    <span>返回</span>
                </a>
            @endif
        @endcomponent
    @endcomponent
@endsection
