<template>
    <div>
        <div v-if="order.shipping_channel_key != 'PAC_SS'">
            <div style="margin-top: 10px;"></div>
            <Table border="" :columns="columns" :data="priceTableItems"></Table>
            <p style="margin-top: 10px;">订单总金额：{{ this.showOrder.price_table.sum }}</p>
        </div>
        <div v-if="order.shipping_channel_key == 'PAC_SS'">
            <UserDefinedOrderChargeForm
                :price-table="order.price_table"
                @submit="userDefinedOrderCharge"
            ></UserDefinedOrderChargeForm>
        </div>
    </div>
</template>

<style>
</style>

<script>
import _ from "lodash";
import UserDefinedOrderChargeForm from "./UserDefinedOrderChargeForm.vue";

export default {
  props: {
    order: {
      required: true,
      type: Object
    },
    packingMaterials: {
      type: Array,
      required: true
    }
  },
  data: function() {
    return {
      selectMaterialId: null,
      showOrder: this.order,
      columns: [
        {
          title: "项目名称",
          key: "name"
        },
        {
          title: "Base Price",
          render(row, column, index) {
            return row.base;
          }
        },
        {
          title: "折扣",
          render(row, column, index) {
            if (_.get(row, "operation.discount.value")) {
              return `${row.operation.discount.operator}${
                row.operation.discount.value
              }`;
            } else {
              return "--";
            }
          }
        },
        {
          title: "费率",
          render(row) {
            if (_.get(row, "operation.rate.value")) {
              return `${row.operation.rate.operator}${
                row.operation.rate.value
              }`;
            } else {
              return "--";
            }
          }
        },
        {
          title: "金额",
          render(row) {
            return row.price;
          }
        }
      ]
    };
  },
  methods: {
    userDefinedOrderCharge: function(formData) {
      this.$http
        .patch(
          "/admin/shipping-orders/" + this.order.id + "?orderType=outbound",
          formData
        )
        .then(response => {
          response.json().then(json => {
            this.showOrder = json;
            alert("设置价格成功");
            this.$emit("order-change", json);
          });
        });
    },
    applyPackingMaterials: function() {
      this.$http
        .patch(
          "/admin/scan-order/" + this.order.id + "/apply-packing-material",
          {
            material_id: this.selectMaterialId
          }
        )
        .then(response => {
          response.json().then(json => {
            this.showOrder = json;
            alert("使用包材成功");
            this.$emit("order-change", json);
          });
        })
        .catch(err => {
          err.json().then(json => {
            this.$Modal.error({
              title: "错误",
              content: json.message
            });
          });
        });
    },

    submit: function() {
      this.$http
        .patch("/admin/scan-order/" + this.order.id + "/charge")
        .then(response => {
          this.$Modal.success({
            title: "扣费成功",
            content: "扣费成功"
          });
        })
        .catch(err => {
          err.json().then(json => {
            this.$Modal.error({
              title: "错误",
              content: json.message
            });
          });
        });
    }
  },
  computed: {
    priceTableItems() {
      const priceTableItems = this.showOrder.price_table.items;
      return _.map(priceTableItems, (value, index) => {
        return Object.assign({}, value, { key: index });
      });
    }
  },
  components: {
    UserDefinedOrderChargeForm
  }
};
</script>
