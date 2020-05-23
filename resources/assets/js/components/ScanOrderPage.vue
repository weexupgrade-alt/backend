<template>
  <div>
    <div class="ant-card" style="height: 100%;">
      <div class="ant-card-body" style="padding: 0px;">
        <div class="input-area" style="margin-top: 10px;">
          <Input
            ref="order-id-input"
            v-model="query"
            :placeholder="$t('订单号／追踪号')"
            @on-enter="searchOrder"
            @on-change="setEnterTimeout"
          >
            <span slot="prepend">{{ $t("订单号／追踪号") }}：</span>
          </Input>
        </div>
        <div style="margin-top: 10px;"></div>
        <div style="margin: 10px 10px 0 10px;">
          <Alert type="error" show-icon v-if="err">{{ err }}</Alert>
        </div>
        <div class="input-area">
          <transition name="fade">
            <Spin v-if="loading"></Spin>
          </transition>
          <transition name="fade">
            <template v-if="data">
              <Timeline>
                <Timeline-item v-if="needCheckOrder">
                  <order-scan-check
                    :order="data"
                    :packing-materials="this.packingMaterials"
                    :focus="onFlow == 'order-scan-check'"
                    v-on:finish="handleOrderScanCheckFinish"
                  ></order-scan-check>
                </Timeline-item>
                <Timeline-item>
                  <order-adjustment
                    :order="data"
                    :packing-materials="this.packingMaterials"
                    :checkVolume="needCheckVolume"
                    :focus="onFlow == 'order-adjustment'"
                    v-on:update-material="handleMaterialUpdated"
                    @order-change="handleOrderChange"
                  ></order-adjustment>
                </Timeline-item>
                <Timeline-item v-if="!needCheckOrder">
                  <a
                    target="_blank"
                    :href="`/images-to-pdf?image-urls[]=${data.label_image_url}`"
                    >Label</a
                  >
                </Timeline-item>
              </Timeline>
            </template>
          </transition>
        </div>
        <div class="checked-area">
          <template v-if="checkedOrders.length > 0">
            <Button
              type="primary"
              style="margin-left: 20px;"
              @click="buntchChargeOrder"
              :loading="charging"
              >{{ $t("批量扣费") }}</Button
            >
            <div style="margin-bottom: 10px;"></div>
            <div class="ant-card" style="height: 100%;">
              <div class="ant-card-body" style="padding: 20px;">
                <table class="table">
                  <thead>
                    <tr>
                      <th>Tracking</th>
                      <th>{{ $t("渠道") }}</th>
                      <th>{{ $t("出库重量") }}</th>
                      <th>{{ $t("订单总金额") }}</th>
                      <th>{{ $t("订单价格查看") }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="(order, index) in this.checkedOrders"
                      :key="index"
                    >
                      <td>{{ order.tracking_no }}</td>
                      <td>{{ order.shipping_channel_key }}</td>
                      <td>{{ order.weight }}</td>
                      <td>{{ order.price_table.sum }}</td>
                      <td>
                        <button
                          class="ivu-btn ivu-btn-primary ivu-btn-small"
                          type="primary"
                          size="small"
                          @click="openPriceModal(index)"
                        >
                          {{ $t("查看") }}
                        </button>
                        <button
                          class="ivu-btn ivu-btn-primary ivu-btn-small"
                          type="primary"
                          size="small"
                          @click="revertOrder(index)"
                        >
                          {{ $t("撤销") }}
                        </button>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
            <Modal v-model="showPriceModal" :title="$t('订单价格信息')">
              <template v-if="showPriceOrder">
                <order-charge
                  :order="showPriceOrder"
                  :packing-materials="this.packingMaterials"
                  @order-change="updateOrder"
                ></order-charge>
              </template>
            </Modal>
          </template>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import OrderScanCheck from "./outbound-orders/OrderScanCheck.vue";
import OrderAdjustment from "./outbound-orders/OrderAdjustment.vue";
import OrderCharge from "./outbound-orders/OrderCharge.vue";
import _ from "lodash";

export default {
  props: {
    packingMaterials: {
      type: Array,
      required: true,
    },
  },
  data: function () {
    return {
      query: "",
      originalQuery: "",
      data: null,
      err: null,
      loading: false,
      onFlow: "order-query",
      checkedOrders: [],
      showPriceModal: false,
      showPriceOrder: null,
      charging: false,
      enterTimeOut: null,
      needCheckOrder: true,
      needCheckVolume: false,
      selectMaterialId: "",
    };
  },
  created: function () {
    this.$Notice.config({
      top: 65,
      duration: 3,
    });
  },
  mounted: function () {
    const el = $(this.$refs["order-id-input"].$el);
    $(el.children("input").get(0)).focus();
  },
  methods: {
    changeMaterialId(e) {
      this.selectMaterialId = e.target.value;
    },

    revertOrder(index) {
      const order = this.checkedOrders[index];
      this.$http
        .patch(`/admin/scan-order/${order.id}/revert`)
        .then((response) => {
          this.checkedOrders.splice(index, 1);
          response.json().then((json) => {
            this.$Modal.success({
              title: "撤销成功",
              content: "撤销成功",
            });
          });
        })
        .catch((err) => {
          err.json().then((json) => {
            this.$Modal.error({
              title: "错误",
              content: json.message,
            });
          });
        });
    },

    setEnterTimeout() {
      clearTimeout(this.enterTimeOut);
      this.enterTimeOut = setTimeout(this.searchOrder, 3000);
    },

    //已检查完成的订单批量扣费
    buntchChargeOrder() {
      this.charging = true;
      const ids = this.checkedOrders.map((order) => order.id);
      this.$http
        .patch("/admin/scan-order/batch-charge", {
          ids: ids,
        })
        .then((response) => {
          this.charging = false;
          response.json().then((json) => {
            const message = `加入扣费队列：成功 ${json.success} 件订单，失败 ${json.fail} 件订单。`;
            alert(message);
            this.checkedOrders = [];
          });
        })
        .catch((err) => {
          this.charging = false;
        });
    },

    handleOrderScanCheckFinish(orderItems) {
      if (this.data) {
        this.data.items = orderItems;
      }
      this.onFlow = "order-adjustment";
    },

    handleMaterialUpdated(materialBarcode) {
      if (this.data) {
        _.forEach(this.data.items, function (item, key) {
          if (item.isPackingMaterial) {
            item.commodity.barCode = materialBarcode;
            Vue.set(this.data.items, key, item);
          }
        });
      }
    },

    openPriceModal(index) {
      this.showPriceModal = true;
      this.showPriceOrder = this.checkedOrders[index];
    },

    activeTab(key) {
      this.currentTab = key;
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

      return false;
    },

    //设置了包材 更新订单
    updateOrder(newOrder) {
      this.checkedOrders = this.checkedOrders.map((order) => {
        if (order.id == newOrder.id) {
          return newOrder;
        }

        return order;
      });
    },

    //订单称重完成 将订单放置到检测完成的订单 清空当前订单 返回第一个状态流
    handleOrderChange(order) {
      const existIndex = _.findIndex(this.checkedOrders, (checkedOrder) => {
        return checkedOrder.id == order.id;
      });

      if (existIndex != -1) {
        _.merge(this.checkedOrders[existIndex], order);
      } else {
        this.checkedOrders.unshift(order);
      }

      this.onFlow = "input-order-id";
      this.query = "";
      this.data = null;
    },

    searchOrder() {
      clearTimeout(this.enterTimeOut);

      this.originalQuery = this.query;

      this.formatTracking();

      this.loading = true;
      this.data = null;

      const queryUrl = "/admin/outbound-orders/search";
      const queryString = $.param({
        query1: this.originalQuery,
        query2: this.query,
      });

      this.$http
        .get(`${queryUrl}?${queryString}`.replace("%1D", ""))
        .then((response) => {
          response.json().then((res) => {
            let newRes = res;
            newRes.items = _.map(res.items, (item) => {
              return Object.assign({}, item, { checked: 0 });
            });

            newRes.weight = newRes.weight.toString();
            this.data = newRes;
            this.needCheckVolume = false;

            if (res.has_volume_weight) {
              this.needCheckVolume = true;
            }

            if (res.deleted_at) {
              this.$Notice.warning({
                title: "警告: 正在扫描已作废的订单"
              });
            }

            if (res.order_type === "direct_order") {
              this.needCheckOrder = false;
              this.onFlow = "order-adjustment";
            } else {
              this.needCheckOrder = true;
              this.onFlow = "order-scan-check";
            }
          });

          this.loading = false;
          this.err = null;
        })
        .catch((err) => {
          err.json().then((res) => {
            this.err = res["message"];
          });

          this.loading = false;
        });
    },
  },
  watch: {
    onFlow: function (newFlow) {
      if (newFlow == "input-order-id") {
        const el = $(this.$refs["order-id-input"].$el);
        $(el.children("input").get(0)).focus();
      }
    },
  },
  components: {
    OrderScanCheck,
    OrderAdjustment,
    OrderCharge,
  },
};
</script>

<style lang="less" scoped>
.input-area {
  .input {
    text-align: center;
  }
  width: 50%;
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
