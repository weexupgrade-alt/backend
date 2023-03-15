<div class="ant-col ant-col-xs-24 ant-col-sm-12 ant-col-md-12 ant-col-lg-8 ant-col-xl-8 ant-col-xxl-4" style="padding-left: 8px; padding-right: 8px;">
    <div class="ant-row ant-legacy-form-item">
        <div class="ant-col ant-legacy-form-item-label">
            <label for="warehouseId" class="" title="仓库">仓库</label>
        </div>
        <div class="ant-col ant-legacy-form-item-control-wrapper">
            <div class="ant-legacy-form-item-control">
                <span class="ant-legacy-form-item-children">
                    <select class="ant-input" name="warehouseId">
                        @php
                        $warehouses = \App\Warehouse::getActiveWarehouses()->toArray();
                        if(isset($noDefaultWarehouse) && $noDefaultWarehouse){
                            $warehouseId = $warehouseId ?? "";
                            $warehouses[] = ["id" => "", "code" => "全部仓库"];
                        } else {
                            $current = \Auth::guard('admin')->user() ?? \Auth::user();
                            $warehouseId = $warehouseId ?? $current->default_warehouse;
                        }
                        @endphp

                        @foreach($warehouses as $warehouse)
                            <option value="{{ $warehouse['id'] }}" {{ $warehouseId == $warehouse['id'] ? "selected":"" }} >{{ $warehouse['code'] }}</option>
                        @endforeach
                    </select>
                </span>
            </div>
        </div>
    </div>
</div>
