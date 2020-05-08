@extends('layouts.wechat-bind')

@section('content')
    <div class="container">
        <div class="row">
            <div class="col-md-8 col-md-offset-2">
                <div class="panel panel-default">
                    <div class="panel-heading">账号验证码绑定</div>

                    <div class="panel-body">
                        <form class="form-horizontal" role="form" method="POST"
                              action="/weixin/check">
                            {{ csrf_field() }}

                            <input type="hidden" name="openid" value="{{ $openid }}">
                            <input type="hidden" name="nickname" value="{{ $nickname }}">
                            <input type="hidden" name="avatar" value="{{ $avatar }}">
                            <div class="form-group">
                                <label for="username"
                                       class="col-md-4 control-label">{{ __('attributes.username') }} </label>

                                <div class="col-md-6">
                                    <input id="username" type="text" class="form-control" name="username" required
                                           autofocus>

                                    @if ($errors->has('username'))
                                        <span class="help-block">
                                        <strong>{{ $errors->first('username') }}</strong>
                                    </span>
                                    @endif
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="password" class="col-md-4 control-label">Password</label>

                                <div class="col-md-6">
                                    <input id="password" type="password" class="form-control" name="password" required>
                                </div>
                            </div>
                            <div class="form-group">
                                <div class="col-md-6 col-md-offset-4">
                                    <button type="submit" class="btn btn-primary">
                                       验证绑定
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
