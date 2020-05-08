@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => 'OSM数据导入'])
        <div class="nav-tabs-custom" style="margin-top: 10px">
            <div class="tab-content clearfix">
                <?php $warehouses = App\Warehouse::all(); ?>

                <div class="tab-pane active" id="createCommodities">
                    <div class="row">
                        <div class="col-sm-offset-2 col-sm-4">
                            <import-task-creator
                                type="OSMImport"
                            >
                                <el-select slot-scope="props" v-model="props.params.warehouse_id" placeholder="请选择仓库">
                                    @foreach($warehouses as $warehouse)
                                        <el-option value="{{$warehouse->id}}" label="{{$warehouse->code}}"></el-option>
                                    @endforeach
                                </el-select>
                            </import-task-creator>
                        </div>
                    </div>
                    
                </div>
            </div>
        </div>
    @endcomponent
@endsection
