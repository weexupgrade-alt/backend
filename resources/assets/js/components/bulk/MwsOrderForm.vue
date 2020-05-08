<template>
  <el-form label-position="right" label-width="120px">
    <template v-if="type != 've'">
      <el-form-item label="仓库名称">
        <el-input v-model="formData.consigneeAddress.company_name" placeholder="仓库名称"></el-input>
      </el-form-item>

      <el-form-item label="仓库编码">
        <el-input v-model="formData.warehouse_code" placeholder="仓库编码"></el-input>
      </el-form-item>

      <el-form-item label="订单号">
        <el-input v-model="formData.third_part_order_id" placeholder="订单号"></el-input>
      </el-form-item>
      <el-form-item label="亚马逊合作承运">
        <el-switch active-text="是" inactive-text="否" v-model="formData.is_partnered"></el-switch>
      </el-form-item>

      <el-form-item label="货件的类型">
        <el-select v-model="formData.shipment_type" :placeholder="$t('选择类型')">
          <el-option value="SP" :label="$t('SP')"></el-option>
          <el-option value="LTL" :label="$t('LTL')"></el-option>
        </el-select>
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

      <el-form-item label="references 1#">
        <el-input v-model="formData.reference_1" placeholder="references 1#"></el-input>
      </el-form-item>

      <!--<el-form-item label="物流渠道">-->
      <!--<el-select v-model="formData.shipping_channel_key" placeholder="请选择物流渠道">-->
      <!--<el-option label="UPS" value="ups"></el-option>-->
      <!--<el-option label="自定义渠道" value="void_carrier"></el-option>-->
      <!--</el-select>-->
      <!--</el-form-item>-->
    </template>
    <template v-else>
      <el-form-item label="箱唛">
        <file-uploader
          @file-change="handlePackingSlipUpload"
          :init-file-url="formData.packing_slip_url"
        ></file-uploader>
      </el-form-item>

      <el-form-item label="Tracking Number">
        <el-input v-model="formData.tracking_no" placeholder="Tracking Number"></el-input>
      </el-form-item>

      <el-form-item label="Label">
        <file-uploader @file-change="handleLabelUpload" :init-file-url="formData.label_url"></file-uploader>
      </el-form-item>
    </template>
  </el-form>
</template>

<script>
import FileUploader from "./FileUploader.vue";
export default {
  props: ["initData", "type"],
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
        is_partnered: _.get(this.initData, "is_partnered"),
        shipment_type: _.get(this.initData, "shipment_type"),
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
    handleLabelUpload(url) {
      this.formData.label_url = url;
    },

    handlePackingSlipUpload(url) {
      this.formData.packing_slip_url = url;
    }
  },
  components: {
    FileUploader
  }
};
</script>