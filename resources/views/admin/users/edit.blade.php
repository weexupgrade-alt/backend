@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('breadcrumbs')
        {!! Breadcrumbs::render('admin.users.edit', $user) !!}
        @endslot

        @slot('title')
        修改用户
        @endslot

        @component('components.box')
        <div class="ant-card">
            <div class="ant-card-body">
                <form class="ant-form ant-form-horizontal ant-form-hide-required-mark" style="margin-top: 8px;" method="POST" action="{{ route('admin.users.update', $user)}}">
                    {!! method_field('PATCH') !!}
                    {!! csrf_field() !!}

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="title" class="ant-form-item-required" title="">
                                <span>用户名</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                                <span class="ant-form-item-children">
                                    <input placeholder="用户名" disabled type="text" id="username" class="ant-input" value="{{ $user->username }}">
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="id" class="ant-form-item-required" title="">
                                <span>客户ID</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                                <span class="ant-form-item-children">
                                    <input placeholder="客户ID" disabled type="text" id="id" class="ant-input" value="{{ $user->id }}">
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="balance" class="ant-form-item-required" title="">
                                <span>余额</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                                <span class="ant-form-item-children">
                                    <input placeholder="余额" disabled type="text" id="balance" class="ant-input" value="{{ $user->balance }}">
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="phone" class="ant-form-item-required" title="">
                                <span>手机</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                                <span class="ant-form-item-children">
                                    <input placeholder="手机" disabled type="text" id="phone" class="ant-input" value="{{ $user->phone }}">
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="email" class="ant-form-item-required" title="">
                                <span>Email</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                                <span class="ant-form-item-children">
                                    <input placeholder="Email" disabled type="text" id="email" class="ant-input" value="{{ $user->email }}">
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="name" class="ant-form-item-required" title="">
                                <span>名称</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                                <span class="ant-form-item-children">
                                    <input placeholder="名称" disabled type="text" id="name" class="ant-input" value="{{ $user->name }}">
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="certificate_no" class="ant-form-item-required" title="">
                                <span>证件号码</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                                <span class="ant-form-item-children">
                                    <input placeholder="证件号码" disabled type="text" id="certificate_no" class="ant-input" value="{{ $user->certificate_no }}">
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="user_type" class="ant-form-item-required" title="">
                                <span>性质</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                                <span class="ant-form-item-children">
                                    <input placeholder="性质" disabled type="text" id="user_type" class="ant-input" value="@if($user->user_type == 'personal') 个人 @elseif($user->user_type == 'company') 公司 @else @endif">
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="certificate_image" class="ant-form-item-required" title="">
                                <span>证件照片</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                                <span class="ant-form-item-children">
                                    @if($user->certificate_image) {
                                        <a target="_blank" href="{{ Storage::disk('qiniu')->getDriver()->downloadUrl($user->certificate_image) }}">
                                            <img src="{{ Storage::disk('qiniu')->getDriver()->downloadUrl($user->certificate_image) . '?imageView2/2/w/200/h/200' }}" />
                                        </a>
                                    @else
                                        <p style="padding: 6px 12px; padding-left: 0;">未上传</p>
                                    @endif
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="state" class="ant-form-item-required" title="">
                                <span>状态</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                                <span class="ant-form-item-children">
                                    <select class="ant-input" name="state" @if($user->state == 'unsubmit') disabled @endif>
                                        @if($user->state == 'unsubmit')
                                        <option value="unsubmit"  selected>未提交</option>
                                        @else
                                        <option value="unreviewd" @if($user->state == 'unreviewd') selected @endif>未审核</option>
                                        <option value="reviewed" @if($user->state == 'reviewed') selected @endif>已审核</option>
                                        @endif
                                    </select>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="state" class="ant-form-item-required" title="">
                                <span>使用ERP</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                                <span class="ant-form-item-children">
                                    <select class="ant-input" name="erp_name">
                                        <option>无</option>
                                        <option value="mabang" @if($user->erp_name == 'mabang') selected @endif>马帮</option>
                                        <option value="dianxiaomi" @if($user->erp_name == 'dianxiaomi') selected @endif>店小秘</option>
                                    </select>
                                </span>
                            </div>
                        </div>
                    </div>

                    @if(App\AdminUser::isSpecialAdmin())
                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="credit" class="ant-form-item-required" title="">
                                <span>信用额度</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control @if ($errors->has('credit')) has-error @endif">
                                <span class="ant-form-item-children">
                                    <input placeholder="信用额度" required name="credit" type="text" id="credit" class="ant-input" value="{{ $user->credit }}">
                                </span>
                                @if ($errors->has('credit'))
                                    <div class="ant-form-explain">{{ $errors->first('credit') }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif

                    @include('components.form-item', [
                        'name' => 'can_use_bulk_service',
                        'field' => '开通大宗业务',
                        'value' => $user->can_use_bulk_service,
                        'collections' => [
                            [false, '否'], [true, '是']
                        ]
                    ])

                    @include('components.form-item', [
                        'name' => 'can_use_direct_order',
                        'field' => '开通虚拟仓业务',
                        'value' => $user->can_use_direct_order,
                        'collections' => [
                            [false, '否'], [true, '是']
                        ]
                    ])

                    @include('components.form-item', [
                        'name' => 'can_use_return_plan',
                        'field' => '开通退货计划',
                        'value' => $user->can_use_return_plan,
                        'collections' => [
                            [false, '否'], [true, '是']
                        ]
                    ])

                    @include('components.form-item', [
                        'name' => 'can_use_check_repair',
                        'field' => '开通维修检测',
                        'value' => $user->can_use_check_repair,
                        'collections' => [
                            [false, '否'], [true, '是']
                        ]
                    ])

                    @include('components.form-item', [
                        'name' => 'can_claim',
                        'field' => '开通退件认领功能',
                        'value' => $user->can_claim,
                        'collections' => [
                            [false, '否'], [true, '是']
                        ]
                    ])

                    @include('components.form-item', [
                        'name' => 'shipping_insurance',
                        'field' => '开通运费险',
                        'value' => $user->shipping_insurance,
                        'collections' => [
                            [false, '否'], [true, '是']
                        ]
                        ])

                    @include('components.form-item', [
                        'name' => 'support_tickets',
                        'field' => '开通工单',
                        'value' => $user->support_tickets,
                        'collections' => [
                            [false, '否'], [true, '是']
                        ]
                    ])

                    <div class="ant-row ant-form-item" style="margin-top: 32px;">
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-xs-offset-0 ant-col-sm-10 ant-col-sm-offset-7">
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
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection
