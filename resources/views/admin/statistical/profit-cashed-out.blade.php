@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => '操作提现'])
        @component('components.box')
            <form action="{{route('admin.statistical-data.profit-cashed-out')}}" method="POST" id="cashed-out-form" class="form form-horizontal">
                {{ csrf_field() }}

                @include('components.form-item', [
                    'name' => 'cashed_amount',
                    'id' => 'cashed_amount',
                    'field' => '提现金额'
                ])

                @include('components.form-item', [
                    'name' => 'admin_user_id',
                    'id' => 'admin_user_id',
                    'field' => '客户经理',
                    'collections' => App\AdminUser::where('role_id', 2)->get()->map(function ($item, $key) {
                        return [$item->id, $item->name];
                    })
                ])

                <div class="form-group">
                    <div class="col-sm-offset-2 col-sm-10">
                        <button type="button" id="cashed-out" class="btn btn-primary">
                            提交
                        </button>
                    </div>
                </div>
            </form>
        @endcomponent
    @endcomponent
@endsection

@section('js')
<script>
    $(function () {
        $('#cashed-out').click(function() {
            $('#cashed-out-form').submit();
        });
    })
</script>
@endsection