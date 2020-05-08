@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => trans('app.change-password')])
        @component('components.box')
        <div class="ant-card">
            <div class="ant-card-body">
                <form action="{{ route('admin.account.change-password') }}" method="POST" class="ant-form ant-form-horizontal ant-form-hide-required-mark" style="margin-top: 8px;">
                    {{ method_field('PATCH') }}
                    {{ csrf_field() }}

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="old-password" class="ant-form-item-required" title="">
                                <span>{{trans('app.original-password')}}</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control @if ($errors->has('oldPassword')) has-error @endif">
                                <span class="ant-form-item-children">
                                    <input id="old-password" name="oldPassword" placeholder="{{trans('app.original-password')}}" type="password" class="ant-input">
                                </span>
                                @if ($errors->has('oldPassword'))
                                    <div class="ant-form-explain">{{ $errors->first('oldPassword') }}</div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="password" class="ant-form-item-required" title="">
                                <span>{{trans('app.new-password')}}</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control @if ($errors->has('password')) has-error @endif">
                                <span class="ant-form-item-children">
                                    <input name="password" id="password" placeholder="{{trans('app.new-password')}}" type="password" class="ant-input">
                                </span>
                                @if ($errors->has('password'))
                                    <div class="ant-form-explain">{{ $errors->first('password') }}</div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="password-confirmation" class="ant-form-item-required" title="">
                                <span>{{trans('app.confirm-new-password')}}</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control @if ($errors->has('password_confirmation')) has-error @endif">
                                <span class="ant-form-item-children">
                                    <input name="password_confirmation" id="password-confirmation" placeholder="{{trans('app.confirm-new-password')}}" type="password" class="ant-input">
                                </span>
                                @if ($errors->has('password_confirmation'))
                                    <div class="ant-form-explain">{{ $errors->first('password') }}</div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="ant-row ant-form-item" style="margin-top: 32px;">
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-xs-offset-0 ant-col-sm-10 ant-col-sm-offset-7">
                            <div class="ant-form-item-control">
                                <div class="ant-form-item-children">
                                    <button type="submit" class="ant-btn ant-btn-primary ant-btn-two-chinese-chars">
                                        <span>{{trans('app.confirm-change')}}</span>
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