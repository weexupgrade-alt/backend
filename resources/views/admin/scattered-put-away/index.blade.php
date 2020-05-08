@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.scattered-put-away')])
        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'name' => __('commodities.barcode'),
                        'key' => 'barCode',
                        'value' => $barCode
                    ]
                ]
            ])

            @isset($commodity)
                @component('components.panel', ['title' => __('menu.scattered-put-away')])
                    <form id="change-form"  method="POST" class="form-horizontal" action="{{ route('admin.scattered-put-away.update', ['id' => $commodity->id]) }}">
                        {{ csrf_field() }}
                        {{ method_field('PATCH') }}

                        <div class="form-group">
                            <label for="change-method" class="col-sm-2 control-label">上/下架形式：</label>
                            <div class="col-sm-10">
                                <select class="form-control" id="change-method" name="change-method">
                                    <option value="add">上架</option>
                                    <option value="deduce">下架</option>
                                </select>
                            </div>
                        </div>

                        <input type="hidden" name="warehouseId" value="{{$warehouseId}}"/>

                        <div class="form-group">
                            <label for="quantity" class="col-sm-2 control-label">数量：</label>
                            <div class="col-sm-10">
                                <input class="form-control" name="quantity" id="quantity"/>
                            </div>
                        </div>

                        <div class="form-group">
                            <div class="col-sm-offset-2 col-sm-10">
                                <button type="submit" class="ivu-btn ivu-btn-primary submit-button">提交</button>
                            </div>
                        </div>
                    </form>
                @endcomponent

                @component('components.panel', ['title' => '仓储信息'])
                    <table class="table table-bordered">
                        <thead>
                        <tr>
                            <th>库位号</th>
                            <th>流通区数量</th>
                            <th>密集区数量</th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr>
                            <td>{{ $commodity->rackContainerIdByWarehouse($warehouseId) ?? '无' }}</td>
                            <td>{{ $commodity->rackCountByWarehouse($warehouseId) }}</td>
                            <td>{{ $commodity->stackCountByWarehouse($warehouseId) }}</td>
                        </tr>
                        </tbody>
                    </table>
                @endcomponent
                @component('components.panel', ['title' => '商品信息'])
                    @include('admin.commodities.commodity', ['commodity' => $commodity])
                @endcomponent
            @endisset
        @endcomponent
    @endcomponent
@endsection