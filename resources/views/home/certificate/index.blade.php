@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{trans('certificate.authentication')}}
        @endslot

        @component('components.box')
        <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 20px;">
                <form method="POST" action="{{ route('home.certificate.index') }}" enctype="multipart/form-data" class="form-horizontal">
                    {!! method_field('PATCH') !!}
                    {!! csrf_field() !!}
                    <div class="form-group">
                        <label for="user_type" class="col-sm-2 control-label">{{trans('certificate.authentication-type')}}：</label>
                        <div class="col-sm-10">
                            <?php
                            $defaultType =  old('user_type') ? old('user_type') : $user->user_type;
                            ?>

                            <select class="form-control" name="user_type">
                                <option value="personal" @if($defaultType == 'personal') selected @endif>个人</option>
                                <option value="company" @if($defaultType == 'company') selected @endif>企业</option>
                            </select>

                            @if ($errors->has('user_type'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('user_type') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="name" class="col-sm-2 control-label">{{trans('certificate.authentication-name')}}：</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="name" name="name" value="{{ old('name') ? old('name') : $user->name }}">
                            @if ($errors->has('name'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('name') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="certificate_no" class="col-sm-2 control-label">{{trans('certificate.authentication-iD')}}：</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="certificate_no" name="certificate_no" value="{{ old('certificate_no') ? old('certificate_no') : $user->certificate_no }}">
                            @if ($errors->has('certificate_no'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('certificate_no') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="phone" class="col-sm-2 control-label">{{trans('app.mobile-phone')}}：</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control" id="phone" name="phone" value="{{ old('phone') ? old('phone') : $user->phone  }}">
                            @if ($errors->has('phone'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('phone') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="certificate_image" class="col-sm-2 control-label">{{trans('certificate.upload-creditials')}}：</label>
                        <div class="col-sm-10">
                            <div class="row">
                                <div class="col-sm-8">
                                    <input type="file" accept="image/x-png,image/gif,image/jpeg" class="form-control" id="certificate_image" name="certificate_image" value="{{ old('certificate_image') }}">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-4">
                                    <?php
                                    if($user->certificate_image) {
                                    ?>
                                    <img src="{{ Storage::disk('qiniu')->getDriver()->downloadUrl($user->certificate_image) . '?imageView2/2/w/200/h/200' }}" />
                                    <?php
                                    }
                                    ?>
                                </div>
                            </div>
                            @if ($errors->has('certificate_image'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('certificate_image') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="col-sm-offset-2 col-sm-10">
                            <button type="submit" class="ant-btn ant-btn-primary">{{trans('certificate.submit-authentication')}}</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection