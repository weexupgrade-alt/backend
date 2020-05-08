<style>
</style>

<template>
  <div>
    <div class="ant-card" style="height: 100%;">
      <div class="ant-card-body" style="padding:0;">
        <div class="input-area" style="margin-top:10px;">
          <Input
            ref="order-id-input"
            v-model="query"
            :placeholder="$t('订单号／追踪号')"
            @on-enter="searchOrder"
            @on-change="setEnterTimeout"
          >
            <span slot="prepend">{{$t('订单号／追踪号')}}：</span>
          </Input>
        </div>

        <div style="margin-top: 10px"></div>

        <div style="margin-top: 10px;">
          <Alert type="error" show-icon v-if="err">{{ err }}</Alert>
        </div>

        <div class="input-area">
          <transition name="fade">
            <Spin v-if="loading"></Spin>
          </transition>

          <template v-if="this.tableData.length > 0">
            <Input
              key="barcode-scan"
              ref="bar-code-input"
              v-model="scanCode"
              placeholder="扫描条码"
              :disabled="putAwayFinish"
              @on-change="setScanTimeout"
              @on-enter="checkItems"
            ></Input>
            <div style="margin-top: 10px"></div>

            <el-table
              v-if="this.tableData.length > 0"
              key="table"
              :data="tableData"
              style="width: 100%"
            >
              <el-table-column prop="commodity.barCode" label="商品条码" align="center"></el-table-column>

              <el-table-column prop="commodity.SKU" label="商品SKU" align="center"></el-table-column>

              <el-table-column prop="commodity.declareChineseName" label="商品中文名称" align="center"></el-table-column>

              <el-table-column prop="commodity.declareEnglishName" label="商品英文名称" align="center"></el-table-column>

              <el-table-column prop="commodity.rack_container_id" label="流通区储位" align="center"></el-table-column>

              <el-table-column label="扫码状态">
                <template slot-scope="scope">{{scope.row.checked}} / {{scope.row.count}}</template>
              </el-table-column>
            </el-table>
            <div style="margin-top: 10px"></div>

            <el-button
              type="primary"
              @click="finishCheck"
              :disabled="puttingAway"
              v-if="!putAwayFinish"
            >入库</el-button>
            <div style="margin-top: 10px"></div>

            <el-table v-if="putAwayFinish" key="table" :data="tableData" style="width: 100%">
              <el-table-column prop="commodity.barCode" label="商品条码" align="center"></el-table-column>
              <el-table-column label="流通区位置" sortable prop="result.rack.container_id"></el-table-column>
              <el-table-column label="流通区上架数" prop="result.rack.fitting_count"></el-table-column>
              <el-table-column label="密集区位置" sortable prop="result.stack.container_id"></el-table-column>
              <el-table-column label="密集区上架数" prop="result.stack.fitting_count"></el-table-column>
            </el-table>
          </template>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import _ from "lodash";
import { Loading } from "element-ui";

export default {
  props: {
    sourceFrom: String
  },
  data: function() {
    return {
      query: "",
      originalQuery: "",
      data: null,
      err: null,
      loading: false,
      enterTimeOut: null,
      scanTimeOut: null,
      tableData: [],
      scanCode: "",
      putAwayFinish: false,
      puttingAway: false
    };
  },
  mounted: function() {
    const el = $(this.$refs["order-id-input"].$el);
    $(el.children("input").get(0)).focus();
  },
  methods: {
    focusBarCodeInput() {
      const el = $(this.$refs["bar-code-input"].$el);
      $(el.children("input").get(0)).focus();
    },

    setEnterTimeout() {
      clearTimeout(this.enterTimeOut);
      this.enterTimeOut = setTimeout(this.searchOrder, 3000);
    },
    setScanTimeout() {
      clearTimeout(this.scanTimeOut);
      this.scanTimeOut = setTimeout(this.checkItems, 3000);
    },

    formatTracking() {
      this.query = this.query.toUpperCase();

      // DHL: PAGM开头
      if (this.query.match("^PAGM")) {
        return true;
      }

      // UPS: 1Z开头，18位
      if (this.query.indexOf("1Z") == 0 && this.query.length == 18) {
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

      // FedEx: 22位长截后15位
      if (this.query.length == 22) {
        this.query = this.query.substring(7);
        return true;
      }

      // 卡车公司: 纯数字，长度不定，多为10位以内
      if (/^\d+$/.test(this.query) && this.query.length <= 10) {
        return true;
      }

      return false;
    },
    searchOrder() {
      clearTimeout(this.enterTimeOut);

      this.originalQuery = this.query;

      this.formatTracking();

      this.loading = true;
      this.data = null;
      this.tableData = [];
      this.putAwayFinish = false;

      const queryUrl = "/admin/outbound-orders/search";
      const queryString = $.param({
        query1: this.originalQuery,
        query2: this.query,
        "skip-state-check": 1,
        "source-from": this.sourceFrom
      });

      this.$http
        .get(`${queryUrl}?${queryString}`.replace("%1D", ""))
        .then(response => {
          response
            .json()
            .then(res => {
              this.data = res;
              this.tableData = _.map(res.items, item => ({
                ...item,
                checked: 0
              }));
            })
            .then(() => {
              this.loading = false;
              this.err = null;
              this.focusBarCodeInput();
            });
        })
        .catch(err => {
          err.json().then(res => {
            this.err = res["message"];
          });
          this.loading = false;
        });
    },
    checkItems() {
      clearTimeout(this.scanTimeOut);

      const barCode = this.scanCode;

      const exists = _.filter(this.tableData, item => {
        return item.commodity.barCode == barCode;
      });

      if (exists.length === 0) {
        this.$Notice.error({
          title: `商品条码${barCode} 不属于本订单`
        });
        return;
      }

      for (let i = 0; i < this.tableData.length; i++) {
        const item = this.tableData[i];
        if (item.commodity.barCode === barCode) {
          const totalCount = item.count;
          const checked = item.checked;
          if (checked < totalCount) {
            item.checked += 1;
          } else {
            alert("此商品已达最大数量");
          }
        }
      }

      this.scanCode = "";
    },
    finishCheck() {
      this.puttingAway = true;
      const requestUrl = "/admin/return-orders/claim";
      this.$http
        .post(requestUrl, {
          id: this.data.id,
          commodities: _.map(this.tableData, item => {
            return {
              id: item.commodity_id,
              count: item.checked
            };
          })
        })
        .then(response => {
          response.json().then(json => {
            this.tableData = _.map(this.tableData, item => {
              return {
                ...item,
                result: json[item.commodity_id]
              };
            });
          });
        })
        .catch(err => {
          err.json().then(res => {
            this.err = res["message"];
          });
        })
        .then(response => {
          this.putAwayFinish = true;
          this.puttingAway = false;
        });
    }
  },
  created: function() {
    this.$Notice.config({
      top: 65,
      duration: 3
    });
  },
  computed: {},
  components: {}
};
</script>

<style lang="less" scoped>
.input-area {
  .input {
    text-align: center;
  }
  width: 80%;
  margin: 0 auto;
}

.content-area {
  width: 50%;
  margin: 0 auto;
  margin-top: 10px;
}

.tabs {
  display: flex;
  border-bottom: #d7dde4 solid 1px;
  .tab {
    display: inline-block;
    height: 100%;
    padding: 8px 16px;
    margin-right: 16px;
    box-sizing: border-box;
    cursor: pointer;
    text-decoration: none;
    transition: color 0.3s ease-in-out;
    &.active {
      color: #39f;
      border-bottom: #39f solid 1px;
    }
  }
}
</style>

<style>
.ivu-spin-dot {
  margin: 0 auto;
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.5s;
}

.fade-enter,
.fade-leave-active {
  opacity: 0;
}
</style>
