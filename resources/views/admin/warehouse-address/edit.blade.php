@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.warehouse-address-setting')])
        @component('components.box')
        <div class="ant-card">
            <div class="ant-card-body">
                <form action="{{ route('admin.warehouse-address.update', $address) }}" method="POST" class="form-horizontal">
                    {{ csrf_field() }}
                    {{ method_field('PATCH') }}

                    <div class="form-group">
                        <label for="contact_name" class="col-sm-2 control-label">{{ __('仓库代码') }}</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="code" name="code" value="{{ $address['code'] ?? old('code') }}">
                            @if ($errors->has('code'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('code') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="contact_name" class="col-sm-2 control-label">{{ __('联系人') }}</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="contact_name" name="contact_name" value="{{ $address['contact_name'] ?? old('contact_name') }}">
                            @if ($errors->has('contact_name'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('contact_name') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="phone" class="col-sm-2 control-label">{{ __('联系电话') }}</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="phone" name="phone" value="{{ $address['phone'] ?? old('phone') }}">
                            @if ($errors->has('phone'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('phone') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="postal_code" class="col-sm-2 control-label">{{ __('邮编') }}</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="postal_code" name="postal_code" value="{{ $address['postal_code'] ?? old('postal_code') }}">
                            @if ($errors->has('postal_code'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('postal_code') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="state" class="col-sm-2 control-label">{{ __('州') }}</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="state" name="state" value="{{ $address['state'] ?? old('state') }}">
                            @if ($errors->has('state'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('state') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="city" class="col-sm-2 control-label">{{ __('城市') }}</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="city" name="city" value="{{ $address['city'] ?? old('city') }}">
                            @if ($errors->has('city'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('city') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="street1" class="col-sm-2 control-label">{{ __('地址') }}1</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="street1" name="street1" value="{{ $address['street1'] ?? old('street1') }}">
                            @if ($errors->has('street1'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('street1') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="street2" class="col-sm-2 control-label">{{ __('地址') }}2</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="street2" name="street2" value="{{ $address['street2'] ?? old('street2') }}">
                            @if ($errors->has('street2'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('street2') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="type" class="col-sm-2 control-label">{{ __('类型') }}</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" disabled value="{{ $address['type'] }}">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="gmt_offset" class="col-sm-2 control-label">{{ __('GMT时间偏移') }}</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="gmt_offset" name="gmt_offset" value="{{ $address['gmt_offset'] ?? old('gmt_offset') }}">
                            @if ($errors->has('gmt_offset'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('gmt_offset') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="col-sm-offset-2 col-sm-10">
                            <button type="submit" class="ivu-btn ivu-btn-primary submit-button">{{ __('保存') }}</button>
                        </div>
                    </div>

                </form>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection