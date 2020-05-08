@extends('layouts.admin')

@section('content')
<warehouse-put-away-page :entry="{{json_encode($warehouseEntry)}}" boxes-count="{{$warehouseEntry->boxes()->count()}}" save-url="{{ route('admin.bulk-warehouse-entries.put-away', $warehouseEntry->id) }}"></warehouse-put-away-page>
@endsection

@section('js')
<script type="text/x-template" id="warehouse-put-away-page-template">
    @component('components.content-page', ['title' =>'上架'])
        @component('components.box')
            <div class="table-responsive">
                <table class="table table-striped table-bordered">
                    <thead>
                        <tr>
                            <th>{{  __('warehouse-entries.asn-code') }}</th>
                            <th>{{  __('用户') }}</th>
                            <th>实到箱数／应到箱数</th>
                            <th>是否卡车批次</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>{{ $warehouseEntry->entryId }}</td>
                            <td>{{ $warehouseEntry->user_id }}</td>
                            <td>
                                <input type="text" name="arrive_box" v-model="arrivedCount" style='width:55px'>  /  {{ $warehouseEntry->boxes()->count() }}
                            </td>
                            <td>
                                <input type="checkbox" v-model="isTruck">
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="form-group">
                <button class="btn btn-primary" @click="saveArrivedCount">{{ __('actions.save') }}</button>
            </div>
        @endcomponent
    @endcomponent
</script>
<script>
    Vue.component('warehouse-put-away-page', {
        template: '#warehouse-put-away-page-template',
        props: ['entry', 'boxesCount', 'saveUrl'],
        data: function() {
            return {
                arrivedCount: 0,
                isTruck: false,
            }
        },
        methods: {
            doPost() {
                this.$http
                    .post(this.saveUrl, {
                        arrived_count: this.arrivedCount,
                        is_truck: this.isTruck
                    })
                    .then(response => {
                        this.$Modal.success({
                            title: "上架成功",
                            content: "成功上架入库单",
                            okText: "确认",
                            onOk: () => {
                                window.location.href = '/admin/bulk-warehouse-entries?state=on_shelves';
                            }
                        });
                    })
                    .catch(err => {
                        let message = "未知错误";
                        if (err.status == 422) {
                            message = err.body.message;
                        }
                        this.$Modal.error({
                            title: '上架失败',
                            content: message,
                        });
                    });
            },
            saveArrivedCount() {
                if (this.arrivedCount == 0 || !this.arrivedCount) {
                    this.$Modal.error({
                        title: '上架失败',
                        content: '实到箱数必填, 且不能为0',
                    });
                    return;
                }
                if (this.arrivedCount != this.boxesCount) {
                    this.$Modal.confirm({
                        title: '实到箱数与应到箱数不同，确认上架吗？',
                        content: `实到箱数: <b>${this.arrivedCount}</b>, 应到箱数: <b>${this.boxesCount}</b>`,
                        onCancel: () => {},
                        loading: true,
                        onOk: () => {
                            this.doPost();
                        }
                    });
                } else {
                    this.doPost();
                }
            }
        },
        computed: {}
    });
</script>
@endsection