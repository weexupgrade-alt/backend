@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => trans('app.change-password')])
        @component('components.box')
        <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 20px;">
                <form action="{{ route('home.account.change-password') }}" method="POST" class="form-horizontal">
                    {{ method_field('PATCH') }}
                    {{ csrf_field() }}

                    <div class="form-group">
                        <label for="old-password" class="col-sm-2 control-label">{{trans('app.original-password')}}：</label>
                        <div class="col-sm-4">
                            <input type="password" class="form-control" id="old-password" name="oldPassword">
                            @if ($errors->has('oldPassword'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('oldPassword') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password" class="col-sm-2 control-label">{{trans('app.new-password')}}：</label>
                        <div class="col-sm-4">
                            <input type="password" class="form-control" id="password" name="password">
                            @if ($errors->has('password'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('password') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password-confirmation" class="col-sm-2 control-label">{{trans('app.confirm-new-password')}}：</label>
                        <div class="col-sm-4">
                            <input type="password" class="form-control" id="password-confirmation" name="password_confirmation">
                            @if ($errors->has('password_confirmation'))
                                <span class="help-block">
                                    <strong>{{ $errors->first('password_confirmation') }}</strong>
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="col-sm-10 col-sm-offset-2">
                            <button class="ant-btn ant-btn-primary">{{trans('app.confirm-change')}}</button>
                        </div>
                </form>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection