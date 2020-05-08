{{ csrf_field() }}
<div class="form-group">
    <label for="username" class="col-sm-2 control-label">{{ __('用户名') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="username" name="username" value="{{ $user->username ?? old('username') }}">
        @if ($errors->has('username'))
            <span class="help-block">
                <strong>{{ $errors->first('username') }}</strong>
            </span>
        @endif
    </div>
</div>

<div class="form-group">
    <label for="name" class="col-sm-2 control-label">{{ __('姓名') }}</label>
    <div class="col-sm-10">
        <input type="text" class="form-control" id="name" name="name" value="{{ $user->name ?? old('name') }}">
        @if ($errors->has('name'))
            <span class="help-block">
                <strong>{{ $errors->first('name') }}</strong>
            </span>
        @endif
    </div>
</div>


<div class="form-group">
    <label for="password" class="col-sm-2 control-label">{{ __('密码') }}</label>
    <div class="col-sm-10">
        <input type="password" class="form-control" id="password" name="password">
        @if ($errors->has('password'))
            <span class="help-block">
                <strong>{{ $errors->first('password') }}</strong>
            </span>
        @endif
    </div>
</div>

<div class="form-group">
    <label for="default_warehouse" class="col-sm-2 control-label">{{ __('默认仓库') }}</label>
    <div class="col-sm-10">
        <select class="form-control" name="default_warehouse">
            @foreach(\App\Warehouse::all() as $warehouse)
                <option value="{{ $warehouse->id }}" {{ $user->default_warehouse == $warehouse->id  ? "selected":"" }} >{{ $warehouse->code }}</option>
            @endforeach
        </select>

        @if ($errors->has('default_warehouse'))
            <span class="help-block">
                <strong>{{ $errors->first('default_warehouse') }}</strong>
            </span>
        @endif
    </div>
</div>

<div class="form-group">
    <label for="role_id" class="col-sm-2 control-label">{{ __('用户组') }}</label>
    <div class="col-sm-10">
        <select class="form-control" name="role_id">
            @foreach(\App\AdminRole::all() as $role)
                <option value="{{ $role->id }}" {{ $user->role_id == $role->id  ? "selected":"" }} >{{ $role->name }}</option>
            @endforeach
        </select>

        @if ($errors->has('role_id'))
            <span class="help-block">
                <strong>{{ $errors->first('role_id') }}</strong>
            </span>
        @endif
    </div>
</div>

<input type="hidden" name="redirect" value="{{ request('redirect') }}" />


<div class="form-group">
    <div class="col-sm-offset-2 col-sm-10">
        <button type="submit" class="ivu-btn ivu-btn-primary submit-button">{{ __('保存') }}</button>
    </div>
</div>

@section('js')
<script>
$(function() {

});
</script>
@endsection
