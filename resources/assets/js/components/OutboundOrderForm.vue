<template>
  <div>
    <el-tabs v-model="activeName" type="border-card" :closable="false">
      <el-tab-pane :label="(orderType == 'direct_order') ? '创建虚拟仓订单' : '创建出库单'" name="create-order">
        <SelectItems
          v-if="orderType == 'outbound_order'"
          :commodities="commodities"
          :init-items="items"
          @itemsChange="handleItemsChange"
        ></SelectItems>

        <Alert v-if="messages" type="error">{{ messages}}</Alert>

        <div class="from-container">
          <div class="row">
            <div class="col-sm-12">
              <h4 class="header">| 发件人信息</h4>
            </div>
          </div>

          <div class="row">
            <div class="col-sm-4" style="margin-top:10px;margin-left:40px;">
              <p>发件人：{{ warehouseAddress.contact_name }}</p>
              <p>联系电话：{{ warehouseAddress.phone }}</p>
              <p>地址：{{ warehouseAddress.street1 }}, {{ warehouseAddress.city }}, {{ warehouseAddress.state }}</p>
              <p>邮编：{{ warehouseAddress.postal_code }}</p>
            </div>
          </div>
        </div>

        <ShippingForm
          :default-form-data="formData"
          :submitting="submitting"
          :items="items"
          :countries="countries"
          @submit="handleSubmit"
          :order-type="orderType"
        ></ShippingForm>
      </el-tab-pane>
      <el-tab-pane label="批量创建" name="batch-create-order">
        <batch-uploader
          :upload-url="(orderType == 'direct_order') ? '/home/outbound-orders/batch-create?orderType=direct_order' : '/home/outbound-orders/batch-create'"
          :template-url="(orderType == 'direct_order') ? '/templates/虚拟仓订单批量导入模版.xlsx' : '/templates/出库单批量导入模板.xlsx'"
          success-redirect="/home/outbound-orders"
        ></batch-uploader>

        <div class="row">
          <div class="col-sm-offset-2 col-sm-4">
            <h4 style="margin-top: 20px;">渠道名称 代码对照表</h4>
            <table style="word-break:break-word;">
              <thead class="ant-table-thead">
                <tr>
                  <th>名称</th>
                  <th>代码</th>
                </tr>
              </thead>
              <tbody class="ant-table-tbody">
                <tr v-for="channel in channels" v-bind:key="channel[1]">
                  <td>{{ channel[0] }}</td>
                  <td>{{ channel[1] }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </el-tab-pane>
    </el-tabs>
  </div>
</template>

<style lang="less" scoped>
.table-sum {
  span {
    margin-right: 15px;
    color: #ff6602;
    font-size: 15px;
  }
}
.header {
  height: 33px;
  line-height: 33px;
  position: relative;
  color: #040404;
  font-size: 15px;
  font-weight: bold;
  margin-top: 10px;
  border-bottom: 1px solid #3c8dbc;
}
</style>
<script>
import ItemsTable from "./WarehouseEntryBoxItemsTable";
import SelectItems from "./orders/SelectItems";
import ShippingForm from "./orders/ShippingForm";

import _ from "lodash";

export default {
  props: {
    orderType: {
      type: String,
      required: false,
      default: "outbound_order"
    },
    warehouseAddress: {
      type: Object,
      required: true
    },
    commodities: {
      type: Array,
      required: false
    },
    saveUrl: {
      type: String,
      required: true
    },
    order: {
      type: Object,
      required: false
    },
    countries: {
      type: Object,
      required: true
    },
    channels: {
      type: Array,
      required: false
    }
  },
  data: function() {
    const defaultItems = _.map(_.get(this.order, "items", []), item => {
      const commodity = this.commodities.filter(commodity => {
        return commodity.id === item.commodity_id;
      })[0];

      return Object.assign({}, commodity, {
        count: item.count,
        key: `${commodity.id}`,
        id: this.randomId()
      });
    });

    return {
      submitting: false,
      activeName: "create-order",
      items: defaultItems,
      messages: null,
      formData: {
        package_type: _.get(this.order, "package_type", "package"),
        shipping_channel_key: _.get(this.order, "shipping_channel_key"),
        ref_no: _.get(this.order, "ref_no"),
        remark: _.get(this.order, "remark"),
        shop_name: _.get(this.order, "shop_name"),
        sku_info: _.get(this.order, "sku_info"),
        is_package: _.get(this.order, "is_package"),
        consigneeAddress: {
          contact_name: _.get(this.order, "ship_to.contact_name"),
          country: _.get(this.order, "ship_to.country"),
          phone: _.get(this.order, "ship_to.phone"),
          state: _.get(this.order, "ship_to.state"),
          city: _.get(this.order, "ship_to.city"),
          street1: _.get(this.order, "ship_to.street1"),
          street2: _.get(this.order, "ship_to.street2"),
          postal_code: _.get(this.order, "ship_to.postal_code")
        }
      }
    };
  },
  methods: {
    randomId() {
      return Math.random()
        .toString(36)
        .substr(2, 10);
    },
    handleItemsChange(newItems) {
      this.items = newItems;
    },
    handleSubmit(formData) {
      if (this.items.length === 0 && this.orderType !== "direct_order") {
        alert("请选择要出库的货物");
        return;
      }

      this.submitting = true;

      const data = formData;
      data["items"] = this.items;
      data["orderType"] = this.orderType;
      let request = null;

      if (this.order) {
        request = this.$http.patch(this.saveUrl, data);
      } else {
        request = this.$http.post(this.saveUrl, data);
      }

      request
        .then(() => {
          if (this.order) {
            alert("修改成功");
            window.location.href = "/home/outbound-orders";
          } else {
            alert("保存成功");
            window.location.href = "/home/outbound-orders";
          }
          this.submitting = false;
        })
        .catch(err => {
          this.submitting = false;
        });
    }
  },
  watch: {
    items: function() {
      let messages = "";

      _.each(this.items, function(item) {
        if (item.totalCount < 20) {
          messages += `商品${item.declareChineseName}库存数量不足20，请及时补充库存。`;
        }
      });

      this.messages = messages;
    }
  },
  components: {
    ItemsTable,
    SelectItems,
    ShippingForm
  }
};
</script>
