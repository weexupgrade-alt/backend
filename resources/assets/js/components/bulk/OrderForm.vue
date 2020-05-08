<template>
  <el-form label-position="right" label-width="120px">
    <template v-if="type != 've' && type != 'wayfair'">
      <el-form-item label="仓库名称">
        <el-input v-model="formData.consigneeAddress.company_name" placeholder="仓库名称"></el-input>
      </el-form-item>

      <el-form-item label="仓库编码">
        <el-autocomplete
          v-if="type == 'fba'"
          class="inline-input"
          v-model="formData.warehouse_code"
          :fetch-suggestions="queryWarehouseCodeSearch"
          placeholder="仓库编码"
          @select="handleWarehouseCodeSelect"
        ></el-autocomplete>
        <el-input v-else v-model="formData.warehouse_code" placeholder="仓库编码"></el-input>
      </el-form-item>

      <el-form-item label="订单号">
        <el-input v-model="formData.third_part_order_id" placeholder="订单号"></el-input>
      </el-form-item>

      <el-form-item label="收货地址1">
        <el-input v-model="formData.consigneeAddress.street1" placeholder="收货地址1"></el-input>
      </el-form-item>

      <el-form-item label="收货地址2">
        <el-input v-model="formData.consigneeAddress.street2" placeholder="收货地址2"></el-input>
      </el-form-item>

      <el-form-item label="收货州">
        <el-input v-model="formData.consigneeAddress.state" placeholder="收货州"></el-input>
      </el-form-item>

      <el-form-item label="收货城市">
        <el-input v-model="formData.consigneeAddress.city" placeholder="收货城市"></el-input>
      </el-form-item>

      <el-form-item label="收货邮编">
        <el-input v-model="formData.consigneeAddress.postal_code" placeholder="收货邮编"></el-input>
      </el-form-item>

      <el-form-item label="混合sku分箱">
        <el-switch v-model="formData.sub_box_type" :value="1" :active-value="1"></el-switch>
      </el-form-item>

      <el-form-item label="references 1#">
        <el-input v-model="formData.reference_1" placeholder="references 1#"></el-input>
      </el-form-item>
    </template>
  </el-form>
</template>

<script>
import _ from "lodash";

export default {
  props: ["initData", "type", "amazonAddresses"],
  data: function() {
    return {
      formData: {
        packing_slip_url: _.get(this.initData, "packing_slip_url"),
        label_url: _.get(this.initData, "boxes[0].label_image_url"),
        tracking_no: _.get(this.initData, "boxes[0].tracking_no"),
        reference_1: _.get(this.initData, "reference_1"),
        third_part_order_id: _.get(this.initData, "third_part_order_id"),
        warehouse_code: _.get(this.initData, "warehouse_code"),
        shipping_channel_key: _.get(this.initData, "shipping_channel_key"),
        sub_box_type: _.get(this.initData, "sub_box_type"),
        consigneeAddress: {
          company_name: _.get(this.initData, "ship_to.company_name"),
          state: _.get(this.initData, "ship_to.state"),
          city: _.get(this.initData, "ship_to.city"),
          street1: _.get(this.initData, "ship_to.street1"),
          street2: _.get(this.initData, "ship_to.street2"),
          postal_code: _.get(this.initData, "ship_to.postal_code")
        }
      }
    };
  },
  created: function() {
    this.$emit("formChange", this.formData);
  },
  watch: {
    formData: {
      handler: function(newFormData) {
        this.$emit("formChange", newFormData);
      },
      deep: true
    }
  },
  methods: {
    guid() {
      function s4() {
        return Math.floor((1 + Math.random()) * 0x10000)
          .toString(16)
          .substring(1);
      }
      return `${s4()}${s4()}-${s4()}-${s4()}-${s4()}-${s4()}${s4()}${s4()}`;
    },
    handleLabelUpload(url) {
      this.formData.label_url = url;
    },
    handleWarehouseCodeSelect(selected) {
      const item = selected.item;
      this.formData.warehouse_code = item.warehouse_code;
      this.formData.consigneeAddress.company_name = item.name;
      this.formData.consigneeAddress.street1 = item.address1;
      this.formData.consigneeAddress.street2 = item.address2;
      this.formData.consigneeAddress.city = _.startCase(item.city);
      this.formData.consigneeAddress.state = item.state;
      this.formData.consigneeAddress.postal_code = item.zipcode;
    },
    queryWarehouseCodeSearch(queryString, cb) {
      var warehouses = this.amazonAddresses.map(res => {
        return { value: res.warehouse_code, item: res };
      });
      var results = queryString
        ? warehouses.filter(this.createFilter(queryString))
        : warehouses;
      cb(results);
    },
    createFilter(queryString) {
      return item => {
        return _.includes(item.value.toLowerCase(), queryString.toLowerCase());
      };
    }
  },
  components: {}
};
</script>

<style lang="less">
.el-form {
  max-width: 480px;
}
</style>
