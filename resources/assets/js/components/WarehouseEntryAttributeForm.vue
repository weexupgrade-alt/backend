<template>
  <div>
    <Form :label-width="80">
      <Form-item
        :label="$t('warehouse-entries.shipping-order-number')"
        prop="formData.trackingNumber"
      >
        <Input
          :placeholder="$t('warehouse-entries.please-input') + $t('warehouse-entries.shipping-order-number')"
          v-model="formData.trackingNumber"
        ></Input>
      </Form-item>

      <Form-item :label="$t('warehouse-entries.boxes_count')" props="formData.boxes_count">
        <Input
          v-model="formData.boxes_count"
          :placeholder="$t('warehouse-entries.please-input') + $t('warehouse-entries.boxes_count')"
        ></Input>
      </Form-item>

      <Form-item :label="$t('warehouse-entries.note')" props="formData.remark">
        <Input
          v-model="formData.remark"
          type="textarea"
          :autosize="{minRows: 2,maxRows: 5}"
          :placeholder="$t('warehouse-entries.please-input') + $t('warehouse-entries.note')"
        ></Input>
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
  props: ["formData", "editing"],
  methods: {
    submit() {
      this.$emit("submit");
    }
  }
};
</script>
