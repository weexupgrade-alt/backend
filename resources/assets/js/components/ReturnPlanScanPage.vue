<template>
  <div>
    <div class="ant-card" style="height: 100%;">
      <div class="ant-card-body" style="padding: 0px;">
        <div class="input-area" style="margin-top:10px;">
          <Input
            ref="order-id-input"
            v-model="query"
            placeholder="追踪号"
            @on-enter="searchOrder"
            @on-change="setEnterTimeout"
          >
            <span slot="prepend">追踪号：</span>
          </Input>
        </div>

        <div style="margin-top: 10px"></div>

        <div style="margin-top: 10px;">
          <Alert type="error" show-icon v-if="err">{{ err }}</Alert>
        </div>

        <div style="margin-bottom: 10px;" class="input-area" v-if="unExistsBarCode.length > 0">
          不存在的条码:
          <el-tag
            v-for="(barcode, index) in unExistsBarCode"
            v-bind:key="barcode.barcode"
            type="primary"
          >
            {{ barcode['barcode'] }} * {{ barcode['count'] }}&nbsp;&nbsp;
            <el-button
              type="danger"
              size="mini"
              @click="removeUnExistsBarcode(index, unExistsBarCode)"
            >x</el-button>
          </el-tag>
        </div>

        <div class="input-area">
          <transition name="fade">
            <Spin v-if="loading"></Spin>
          </transition>

          <transition name="fade">
            <template v-if="onFlow === 'plan-items-check' && !err">
              <Timeline>
                <Timeline-item>
                  <return-plan-items-check
                    :check-data="checkData"
                    :focus="onFlow == 'plan-items-check'"
                    :key="onFlowAt"
                    v-on:finish-item="handleScanItemCheckFinish"
                    v-on:cant-sold-scanned="handleCantSoldScanned"
                    v-on:un-exits-barcode-change="handleUnExistsBarcodeChange"
                    v-on:barcodes-change="handleBarcodesChange"
                    v-on:is-truck-change="handleIsTruckChange"
                    v-on:is-inbound-first-change="handleIsInboundFirstChange"
                  ></return-plan-items-check>
                </Timeline-item>
              </Timeline>
            </template>
          </transition>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import ReturnPlanItemsCheck from "./ReturnPlanItemsCheck.vue";
import _ from "lodash";
import { Loading } from "element-ui";

export default {
  props: {},
  data: function() {
    return {
      query: "",
      originalQuery: "",
      checkData: {},
      err: null,
      loading: false,
      onFlow: "plan-query",
      onFlowAt: "",
      enterTimeOut: null,
      finishTimeOut: null,
      unExistsBarCode: [],
      cantSoldCount: 0,
      isTruck: false,
      isInboundFirst: false,
      isCheckRepair: false
    };
  },
  mounted: function() {
    const el = $(this.$refs["order-id-input"].$el);
    $(el.children("input").get(0)).focus();
  },
  methods: {
    handleIsTruckChange(value) {
      this.isTruck = value;
    },
    handleIsInboundFirstChange(value) {
      this.isInboundFirst = value;
    },
    setEnterTimeout() {
      this.enterTimeOut = setTimeout(this.searchOrder, 3000);
    },
    formatTracking() {
      this.query = this.query.toUpperCase();

      // DHL: PAGM开头
      if (this.query.match("^PAGM")) {
        return true;
      }

      // AMAZON：TBA开头，15位
      if (this.query.match("^TBA") && this.query.length == 15) {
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
    handleCantSoldScanned() {
      this.cantSoldCount += 1;
    },
    handleUnExistsBarcodeChange(unExistsBarCode) {
      const index = _.findIndex(this.unExistsBarCode, {
        barcode: unExistsBarCode
      });
      if (index !== -1) {
        this.unExistsBarCode[index]["count"] += 1;
      } else {
        this.unExistsBarCode.push({
          barcode: unExistsBarCode,
          count: 1
        });
      }
    },
    removeUnExistsBarcode: function(id, unExistsBarCode) {
      this.unExistsBarCode.splice(id, 1);
      //this.removeBoxToServer(id);
    },
    handleBarcodesChange(items) {
      this.checkData.items = items;
    },
    handleScanItemCheckFinish() {
      let flag = true;

      this.checkData.items.forEach(value => {
        if (value.return_scan == 0) {
          if (!value.height || isNaN(parseFloat(value.height))) {
            flag = false;
            this.$Notice.error({ title: "请输入正确的商品高度" });
            return;
          }
          if (!value.length || isNaN(value.length)) {
            flag = false;
            this.$Notice.error({ title: "请输入正确的商品长度" });
            return;
          }
          if (!value.width || isNaN(value.width)) {
            flag = false;
            this.$Notice.error({ title: "请输入正确的商品宽度" });
            return;
          }
          if (!value.weight || isNaN(value.weight)) {
            flag = false;
            this.$Notice.error({ title: "请输入正确的商品重量" });
            return;
          }
        }
      });

      if (!flag) {
        return flag;
      }

      const requestData = {
        isTruck: this.isTruck,
        isInboundFirst: this.isInboundFirst,
        tracking: this.query,
        barcodes: _.map(this.checkData.items, item => ({
          barcode: item.commodity.barCode,
          count: item.checked,
          height: item.height,
          length: item.length,
          width: item.width,
          weight: item.weight,
          return_scan: item.return_scan
        })),
        unExistBarcodes: this.unExistsBarCode
      };

      this.$http
        .patch("/admin/return-plan-entries/warehouse", requestData)
        .then(response => {
          response.json().then(json => {
            this.$Notice.success({
              title: "该箱货物上架到：" + json.container_id
            });
            window.open(
              "return-plan-entries/print-label/" + json.tracking + "/2"
            );
            window.location.reload();
          });
        })
        .catch(err => {
          this.checkData = {};
          err.json().then(res => {
            this.err = res["message"];
          });
        });

      this.err = null;
      this.query = "";
      this.originalQuery = "";
      this.unExistsBarCode = [];
      this.checkData.items = [];
      this.cantSoldCount = 0;
      this.isTruck = false;
    },
    searchOrder() {
      clearTimeout(this.enterTimeOut);

      // originalQuery要么为空，要么为截取前的tracking
      // 查询的query如果不是originalQuery的尾部则一定不是成对的截取前和截取后的tracking
      if (_.endsWith(this.originalQuery, this.query)) {
        return;
      }

      this.unExistsBarCode = [];
      this.cantSoldCount = 0;
      this.checkData = { items: [] };
      this.err = null;

      this.originalQuery = this.query;

      // 不符合规范的tracking，将数据置为空
      if (!this.formatTracking()) {
        this.checkData = {};
      }

      const queryUrl = "/admin/return-plan-entries/search";
      const queryString = $.param({
        query1: this.originalQuery,
        query2: this.query
      });

      this.$http
        .get(`${queryUrl}?${queryString}`.replace("%1D", ""))
        .then(response => {
          const data = response.body;
          this.isCheckRepair = data.entry ? data.entry.is_check_repair : false;

          if (this.isCheckRepair) {
            this.checkData = data;
          }

          this.onFlow = "plan-items-check";
          this.onFlowAt = new Date().valueOf();
        })
        .catch(err => {
          err.json().then(res => {
            this.err = res["message"];
          });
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
  components: {
    ReturnPlanItemsCheck
  }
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
