@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => 'DHL Manifest手动提交'])
        <div class="nav-tabs-custom" style="margin-top: 10px">
            <div class="tab-content clearfix">
                <div class="tab-pane active" id="createCommodities">
                    <div class="row">
                        <div class="col-sm-offset-2 col-sm-4">
                            <form method="post" action="{{ route('admin.submit-dhl-manifest') }}" enctype="multipart/form-data">
                                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                <div class="form-group">
                                    <label>订单号</label>
                                    <textarea name="orderIds" class="form-control" rows="3" placeholder="如：O811901908300001，多个订单一行一个"></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary">提交</button>
                            </form>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    @endcomponent
@endsection
