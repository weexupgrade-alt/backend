@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => trans('app.change-password')])
        @component('components.box')
<form  class="form-horizontal" action="{{ route('admin.user-statements.bill-update', $id) }}" method="post">
    {{ csrf_field() }}

    @include('components.form-item', ['name' => 'remark', 'field' => '备注', 'value' => $bill->remark ?? 0])

    <div class="form-group">
        <div class="col-sm-offset-2 col-sm-10">
            <button type="submit" class="ivu-btn ivu-btn-primary submit-button" data-disable-with="请等待..." >保存</button>
        </div>
    </div>

</form>

        @endcomponent
    @endcomponent
@endsection
