<template>
  <div>
    <el-tabs v-model="activeName" type="border-card" :closable="false">
      <el-tab-pane label="创建退件订单" name="create-order">
        <SelectItems
          :commodities="commodities"
          :init-items="items"
          @itemsChange="handleItemsChange"
        ></SelectItems>

        <div class="from-container">
          <div class="row">
            <div class="col-sm-12">
              <h4 class="header">| {{ $t('return-orders.receiver-information') }}</h4>
            </div>
          </div>

          <div class="row">
            <div class="col-sm-4" style="margin-top:10px;margin-left:40px;">
              <p>{{ $t('return-orders.receiver-information') }}：{{ warehouseAddress.contact_name }}</p>
              <p>{{ $t('return-orders.contact-info') }}：{{ warehouseAddress.phone }}</p>
              <p>{{ $t('return-orders.address') }}：{{ warehouseAddress.street1 }}, {{ warehouseAddress.city }}, {{ warehouseAddress.state }}</p>
              <p>{{ $t('return-orders.postal-code') }}：{{ warehouseAddress.postal_code }}</p>
            </div>
          </div>
        </div>

        <ShippingForm
          :default-form-data="formData"
          :items="items"
          :submitting="submitting"
          :countries="countries"
          :is-return-form="true"
          @submit="handleSubmit"
        ></ShippingForm>
      </el-tab-pane>
      <el-tab-pane label="批量创建" name="batch-create-order">
        <batch-uploader
          upload-url="/home/return-orders/batch-create"
          template-url="/templates/退件订单批量导入模板.xlsx"
          success-redirect="/home/return-orders"
        ></batch-uploader>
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
import ItemsTable from "../WarehouseEntryBoxItemsTable";
import SelectItems from "../orders/SelectItems";
import ShippingForm from "../orders/ShippingForm";

import _ from "lodash";

export default {
  props: {
    warehouseAddress: {
      type: Object,
      required: true
    },
    commodities: {
      type: Array,
      required: true
    },
    countries: {
      type: Object,
      required: true
    },
    saveUrl: {
      type: String,
      required: true
    },
    order: {
      type: Object,
      required: false
    }
  },
  data: function() {
    const defaultItems = _.map(_.get(this.order, "items", []), item => {
      const commodity = this.commodities.filter(commodity => {
        return commodity.id == item.commodity_id;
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
      formData: {
        package_type: _.get(this.order, "package_type", "package"),
        shipping_channel_key: _.get(this.order, "shipping_channel_key"),
        ref_no: _.get(this.order, "ref_no"),
        remark: _.get(this.order, "remark"),
        consigneeAddress: {
          contact_name: _.get(this.order, "ship_from.contact_name"),
          country: _.get(this.order, "ship_from.country"),
          phone: _.get(this.order, "ship_from.phone"),
          state: _.get(this.order, "ship_from.state"),
          city: _.get(this.order, "ship_from.city"),
          street1: _.get(this.order, "ship_from.street1"),
          street2: _.get(this.order, "ship_from.street2"),
          postal_code: _.get(this.order, "ship_from.postal_code")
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
      if (this.items.length == 0) {
        alert("请选择要出库的货物");
        return;
      }

      this.submitting = true;

      const data = formData;
      data["items"] = this.items;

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
            window.location.reload();
          } else {
            alert("保存成功");
            window.location.href = "/home/return-orders";
          }
          this.submitting = false;
        })
        .catch(err => {
          this.submitting = false;
        });
    }
  },
  components: {
    ItemsTable,
    SelectItems,
    ShippingForm
  }
};
</script>
