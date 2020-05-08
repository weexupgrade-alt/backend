@extends('layouts.admin')

@section('content')
    <return-order-put-away-page></return-order-put-away-page>
@endsection

@section('js')
    <script type="text/x-template" id="return-order-put-away-page-template">
        @component('components.content-page', ['title' => __('menu.return orders put away')])
          @component('components.box')
          <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 10px;">
                <div class="input-area">
                    <Input ref="order-id-input" v-model="query" placeholder="订单号／追踪号" @on-enter="searchOrder" @on-change="setEnterTimeout">
                        <span slot="prepend">订单号／追踪号：</span>
                    </Input>
                </div>

                <div style="margin-top: 10px"></div>
                <div style="margin-top: 10px;">
                    <Alert type="error" show-icon v-if="errMessage">
                        @{{ errMessage }}
                    </Alert>
                </div>

                <el-table
                    :data="data"
                    style="width: 100%">
                    <el-table-column
                        prop="orderable.orderId"
                        label="{{__('return-orders.order-id')}}">
                    </el-table-column>
                    <el-table-column
                        prop="commodity.barCode"
                        label="{{__('commodities.barcode')}}">
                    </el-table-column>
                    <el-table-column
                        prop="commodity.SKU"
                        label="SKU">
                    </el-table-column>
                    <el-table-column
                        prop="commodity.declareChineseName"
                        label="{{__('commodities.chinese-name')}}">
                    </el-table-column>
                    <el-table-column
                        prop="commodity.declareEnglishName"
                        label="{{__('commodities.english-name')}}">
                    </el-table-column>
                    <el-table-column
                        prop="count"
                        label="数量">
                    </el-table-column>
                    <el-table-column
                        label="{{__('actions.actions')}}"
                        width="100">
                        <template slot-scope="scope">
                            <el-button v-if="!scope.row.meta || !scope.row.meta.mount_count" type="text" size="small" @click="putAwayItem(scope.row.id)">
                                {{__('actions.put-away')}}
                            </el-button>
                        </template>
                    </el-table-column>
                </el-table>
            </div>
          </div>
          @endcomponent
          <template v-if="showModal">
              <order-item-put-away :id="putAwayItemId" @close="close"></order-item-put-away>
          </template>
        @endcomponent
    </script>

    <script>
        Vue.component('return-order-put-away-page', {
            template: '#return-order-put-away-page-template',
            data: function() {
                return {
                    query: null,
                    data: null,
                    errMessage: null,
                    putAwayItemId: null,
                    enterTimeOut: null,
                }
            },
            methods: {
                close: function() {
                    this.closeShowWarehouseEntry();
                },
                formatTracking() {
                    this.query = this.query.toUpperCase();

                    // DHL: PAGM开头
                    if (this.query.match("^PAGM")) {
                        return true;
                    }

                    // UPS: 1Z开头，18位
                    if (this.query.indexOf('1Z') == 0 && this.query.length == 18) {
                        return true;
                    }

                    // USPS/类USPS: 420开头，30位，截取后22位
                    if (this.query.match("^420") && this.query.length == 30) {
                        this.query = this.query.substring(8);
                        return true;
                    }

                    // FedEx: 34位截后12位，
                    if (this.query.length == 34) {
                        this.query = this.query.substring(22);
                        return true;
                    }

                    // FedEx: 22位长截后16位
                    if (this.query.length == 22) {
                        this.query = this.query.substring(7);
                        return true;
                    }

                    return false;
                },
                setEnterTimeout() {
                    clearTimeout(this.enterTimeOut);
                    this.enterTimeOut = setTimeout(this.searchOrder, 3000)
                },
                searchOrder() {
                    clearTimeout(this.enterTimeOut);

                    const originalQuery = this.query;

                    this.formatTracking();
                    this.data = null;

                    const queryUrl = '/admin/return-orders/put-away';
                    const queryString = $.param({
                        queryOrderId1: originalQuery,
                        queryOrderId2: this.query,
                        commit: 'commit'
                    });

                    this.$http.get(`${queryUrl}?${queryString}`.replace("%1D", '')).then(response => {
                        response.json().then(res => {
                            this.data = res;
                        });
                        this.errMessage = null;
                    }).catch(err => {
                        err.json().then(res => {
                            this.errMessage = res['message'];
                        });
                    })
                },
                putAwayItem: function(id) {
                    this.putAwayItemId = id;
                },
                closeShowWarehouseEntry: function() {
                    this.putAwayItemId = null;
                },
            },
            computed: {
                showModal: function() {
                    return !!this.putAwayItemId;
                }
            }
        })
    </script>
@endsection
