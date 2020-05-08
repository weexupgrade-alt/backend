@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('渠道设置')])
        @component('components.box')

            <form class="form-horizontal" action="{{ route('admin.shipping-channels.update', $key) }}" method="POST" enctype="multipart/form-data">
                {{ csrf_field() }}
                {{ method_field('PATCH') }}

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('渠道编号') }}：</label>
                    <div class="col-sm-6">
                        <input class="form-control" type="text" disabled value="{{ $key }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('渠道中文名称') }}：</label>
                    <div class="col-sm-6">
                        <input class="form-control" type="text" disabled value="{{ $channel->getAttribute('chinese_name') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('渠道英文名称') }}：</label>
                    <div class="col-sm-6">
                        <input class="form-control" type="text" disabled value="{{ $channel->getAttribute('english_name') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('禁用渠道') }}：</label>
                    <div class="col-sm-6">
                        禁用 <input name="disabled" type="radio" value="true" @if($channel->getAttribute('disabled') == 'true') checked @endif>
                        启用 <input name="disabled" type="radio" value="false" @if($channel->getAttribute('disabled') != 'true') checked @endif>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('重量限制') }}：</label>
                    <div class="col-sm-6">
                        <input class="form-control" name="weight_limit" type="text" value="{{ $channel->getAttribute('weight_limit') }}"/>
                    </div>
                </div>


                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('重量限制单位') }}：</label>
                    <div class="col-sm-6">
                        <input class="form-control" name="weight_limit_unit" type="text" value="{{ $channel->getAttribute('weight_limit_unit') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('长度限制') }}：</label>
                    <div class="col-sm-6">
                        <input class="form-control" name="length_limit" type="text" value="{{ $channel->getAttribute('length_limit') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('宽度限制') }}：</label>
                    <div class="col-sm-6">
                        <input class="form-control" name="width_limit" type="text" value="{{ $channel->getAttribute('width_limit') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('高度限制') }}：</label>
                    <div class="col-sm-6">
                        <input class="form-control" name="height_limit" type="text" value="{{ $channel->getAttribute('height_limit') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('尺寸方程') }}：</label>
                    <div class="col-sm-6">
                        <input class="form-control" name="dimension_equation" type="text" value="{{ $channel->getAttribute('dimension_equation') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('尺寸限制') }}：</label>
                    <div class="col-sm-6">
                        <input class="form-control" name="dimension_limit" type="text" value="{{ $channel->getAttribute('dimension_limit') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('尺寸限制单位') }}：</label>
                    <div class="col-sm-6">
                        <input class="form-control" name="dimension_limit_unit" type="text" value="{{ $channel->getAttribute('dimension_limit_unit') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('价格') }}：</label>
                    <div class="col-sm-6">
                        <input name="price" class="form-control" type="text"  value="{{ $channel->getAttribute('price') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('服务费比例') }}：</label>
                    <div class="col-sm-6">
                        <input name="service_charge_rate" class="form-control" type="text"  value="{{ $channel->getAttribute('service_charge_rate') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('燃油费比例') }}：</label>
                    <div class="col-sm-6">
                        <input name="fule_rate" class="form-control" type="text"  value="{{ $channel->getAttribute('fule_rate') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-2 control-label">{{ __('体积重参数') }}：</label>
                    <div class="col-sm-6">
                        <input name="vol_weight_parameter" class="form-control" type="text"  value="{{ $channel->getAttribute('vol_weight_parameter') }}"/>
                    </div>
                </div>

                <div class="form-group">
                    <label for="image" class="col-sm-2 control-label">{{ __('分区表') }}：</label>
                    <div class="col-sm-6">
                        <div class="row">
                            @if($channel->getAttribute('use_warehouse_zone'))
                                <div class="col-sm-8">
                                    <p>该渠道存在多个分区表，由仓库位置决定，无法修改</p>
                                </div>
                            @else
                                <div class="col-sm-8">
                                    <input type="file" accept=".csv" class="form-control" name="zone_table">
                                </div>

                                <div class="col-sm-4">
                                    @if($channel->getAttribute('zone_table'))
                                        <div class="zone-table-download" >
                                            <div class="ivu-btn ivu-btn-primary ivu-btn-small" data-zone-table='{!! json_encode($channel->getAttribute('zone_table')) !!}'>下载原分区表</div>
                                        </div>
                                    @else
                                        <p>该渠道未设置分区表</p>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                </div>


                <div class="form-group">
                    <label for="image" class="col-sm-2 control-label">{{ __('价格表') }}：</label>
                    <div class="col-sm-6">
                        <div class="row">
                            <div class="col-sm-8">
                                <input type="file" accept=".csv" class="form-control" name="price_table">
                            </div>

                            <div class="col-sm-4">
                                @if($channel->getAttribute('price_table'))
                                    <div class="price-table-download" >
                                        <div class="ivu-btn ivu-btn-primary ivu-btn-small" data-price-table='{!! json_encode($channel->getAttribute('price_table')) !!}'>下载原价格表</div>
                                    </div>
                                @else
                                    <p>该渠道未设置价格表</p>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <div class="col-sm-offset-2 col-sm-10">
                        <button type="submit" class="ivu-btn ivu-btn-primary submit-button">保存</button>
                    </div>
                </div>
            </form>
        @endcomponent
    @endcomponent

@endsection

@section('js')
<script>
    $(function () {
        $('.price-table-download .btn').click(function() {
            var json = $(this).data('price-table');
            var fields = Object.keys(json[0]);
            var replacer = function(key, value) { return value === null ? '' : value };
            var csv = json.map(function(row){
                return fields.map(function(fieldName){
                    return JSON.stringify(row[fieldName], replacer)
                }).join(',')
            });

            csv.unshift(fields.join(','));

            csv = csv.join('\r\n');

            var downloadLink = document.createElement("a");
            var blob = new Blob([csv], { type: 'text/csv' });
            var url = URL.createObjectURL(blob);
            downloadLink.href = url;
            downloadLink.download = "{{ $key }}-price-table.csv";

            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        });

        $('.zone-table-download .btn').click(function() {
            var json = $(this).data('zone-table');
            var fields = Object.keys(json[0]);
            var replacer = function(key, value) { return value === null ? '' : value };
            var csv = json.map(function(row){
                return fields.map(function(fieldName){
                    return JSON.stringify(row[fieldName], replacer)
                }).join(',')
            });

            csv.unshift(fields.join(','));

            csv = csv.join('\r\n');

            var downloadLink = document.createElement("a");
            var blob = new Blob([csv], { type: 'text/csv' });
            var url = URL.createObjectURL(blob);
            downloadLink.href = url;
            downloadLink.download = "{{ $key }}-zone-table.csv";

            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        });
    })
</script>
@endsection
