@isset($user)
    <form id="change-form" class="form-horizontal" method="POST" action="{{ route('admin.users.change-state', $user) }}">
        {{ csrf_field() }}
        {{ method_field('PATCH') }}

        <div class="form-group">
            <label for="state" class="col-sm-2 control-label">{{__('状态')}}：</label>
            <div class="col-sm-10">
                <select name="state" id="state" class="form-control">
                    <option value="unsubmit" @if($user->state != 'disabled') selected @endif>启用</option>
                    <option value="disabled" @if($user->state == 'disabled') selected @endif>禁用</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label for="state_comment" class="col-sm-2 control-label">附言</label>
            <div class="col-sm-10">
                <input type="text" id="state_comment" name="state_comment" value="" class="form-control">
            </div>
        </div>
        <div class="form-group">
            <div class="col-sm-offset-2 col-sm-10">
                <button type="submit" class="btn btn-primary" id="confirm-submit">{{ __('alert.confirm') }}</button>
            </div>
        </div>
    </form>
@endisset

@section('js')
<script>
    $(function() {
       $('#confirm-submit').click(function() {
           $(this).attr('disabled', 'disabled');
           $(this).text('提交中...');
           $('#change-form').submit();
       });
    });
</script>
@endsection