<template>
  <div>
    <Form :label-width="100">
      <Form-item :label="$t('return-plan-entries.has-cant-sold-barcode')" prop="formData.remark">
        <el-switch
          active-text
          inactive-text
          :value="hasCantSoldBarcodes"
          @change="hasCantSoldBarcodesChange"
        ></el-switch>
      </Form-item>

      <Form-item
        :label="$t('return-plan-entries.has-cant-sold-barcode-placeholder')"
        prop="formData.cant_sold_barcodes"
        v-if="hasCantSoldBarcodes"
      >
        <el-input
          type="textarea"
          :rows="10"
          placeholder="请输入内容"
          v-model="formData.cant_sold_barcodes"
        ></el-input>
        <p>* 包含不可售条码的退仓计划只能选择一种SKU</p>
      </Form-item>

      <Form-item :label="$t('return-plan-entries.truck-delivery')" prop="formData.is_truck">
        <Tooltip placement="top">
          <el-switch active-text inactive-text :value="formData.is_truck" @change="isTruckChange"></el-switch>
          <div slot="content" style="white-space: normal;">卡车发货只允许设置一箱货物。</div>
        </Tooltip>
      </Form-item>

      <Form-item
        :label="$t('return-plan-entries.check-repair')"
        prop="formData.is_check_repair"
        v-if="canUseCheckRepair === 1"
      >
        <Tooltip placement="top">
          <el-switch
            active-text
            inactive-text
            :value="formData.is_check_repair"
            @change="isCheckRepairChange"
          ></el-switch>
          <div slot="content" style="white-space: normal;">维修检测的每箱货物有且只能有一种SKU，且每种SKU必须包含图片。</div>
        </Tooltip>
      </Form-item>

      <Form-item
        :label="$t('warehouse-entries.boxes_count')"
        prop="formData.boxes_count"
        v-if="formData.is_truck"
      >
        <el-input-number
          size="small"
          v-model="formData.boxes_count"
          :min="1"
          :placeholder="$t('warehouse-entries.please-input') + $t('warehouse-entries.boxes_count')"
        ></el-input-number>
      </Form-item>

      <Form-item :label="$t('warehouse-entries.note')" prop="formData.remark">
        <Input
          v-model="formData.remark"
          type="textarea"
          :autosize="{minRows: 2,maxRows: 5}"
          :placeholder="$t('warehouse-entries.please-input') + $t('warehouse-entries.note')"
        />
      </Form-item>
      <Form-item :label="$t('warehouse-entries.sender')" prop="formData.sender">
        <Input
          v-model="formData.sender"
          :placeholder="$t('warehouse-entries.please-input') + $t('warehouse-entries.sender')"
        />
      </Form-item>

      <Form-item :label="$t('warehouse-entries.address')" prop="formData.address">
        <Input
          v-model="formData.address"
          :placeholder="$t('warehouse-entries.please-input') + $t('warehouse-entries.address')"
        />
      </Form-item>

      <Form-item :label="$t('warehouse-entries.postal-code')" prop="formData.zipCode">
        <Input
          v-model="formData.zipCode"
          :placeholder="$t('warehouse-entries.please-input') + $t('warehouse-entries.postal-code')"
        />
      </Form-item>

      <Form-item :label="$t('warehouse-entries.contact-info')" prop="formData.contact">
        <Input
          v-model="formData.contact"
          :placeholder="$t('warehouse-entries.please-input') + $t('warehouse-entries.contact-info')"
        />
      </Form-item>

      <Form-item v-if="formData.deleted_at == null">
        <Button type="primary" @click="submit" class="submit-button">
          <template v-if="editing">{{ $t('warehouse-entries.edit') }}</template>
          <template v-else>{{ $t('warehouse-entries.save') }}</template>
        </Button>
      </Form-item>
    </Form>
  </div>
</template>

<script>
export default {
  props: ["formData", "editing", "hasCantSoldBarcodes", "canUseCheckRepair"],
  methods: {
    submit() {
      this.$emit("submit");
    },
    isTruckChange(e) {
      this.$emit("is-truck-change", e);
    },
    hasCantSoldBarcodesChange(e) {
      this.$emit("has-cant-sold-barcodes-change", e);
    },
    isCheckRepairChange(e) {
      this.$emit("is-check-repair-change", e);
    }
  }
};
</script>
