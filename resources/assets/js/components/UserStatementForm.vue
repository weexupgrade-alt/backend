<template>
  <div>
    <div class="ant-card" style="height: 100%;">
      <div class="ant-card-body" style="padding: 0px;">
        <Form
          :model="formItem"
          :label-width="80"
          :rules="formRules"
          ref="form"
          style="margin-top:20px;"
        >
          <Form-item :label="$t('outbound-orders.order-id')" prop="order_id">
            <Input v-model="formItem.order_id" :placeholder="$t('outbound-orders.order-id')"></Input>
          </Form-item>

          <Form-item :label="$t('attributes.user_id')" prop="user_id">
            <Input
              v-model="formItem.user_id"
              :placeholder="$t('attributes.user_id')"
              :disabled="!!formItem.order_id"
            ></Input>
          </Form-item>

          <Form-item :label="$t('变动金额')" prop="amount">
            <Input-number v-model="formItem.amount" :placeholder="$t('变动金额')"></Input-number>
            <span>{{ $t('正数表示增加，负数表示扣减') }}</span>
          </Form-item>

          <Form-item :label="$t('备注')" prop="remark">
            <Input v-model="formItem.remark" type="textarea" :placeholder="$t('备注')"></Input>
          </Form-item>

          <Form-item>
            <Button type="primary" @click="submit" :disabled="loading">{{ $t('提交') }}</Button>
          </Form-item>
        </Form>
      </div>
    </div>
  </div>
</template>

<style>
</style>

<script>
export default {
  data: function() {
    return {
      loading: false,
      formRules: {
        user_id: [{ required: true, message: "请填写客户ID" }],
        amount: [{ required: true, message: "请填写变动金额" }],
        remark: [{ required: true, message: "请填写备注信息" }]
      },
      formItem: {
        order_id: "",
        user_id: "",
        amount: 0,
        remark: ""
      }
    };
  },
  methods: {
    submit() {
      this.$refs.form.validate(valid => {
        if (valid) {
          this.save();
        } else {
        }
      });
    },
    save() {
      this.loading = true;
      const url = "/admin/user-statements";
      this.$http
        .post(url, this.formItem)
        .then(response => {
          this.$Modal.success({
            title: "提交成功",
            content: "提交成功",
            onOk: function() {
              window.location.reload();
            }
          });
        })
        .catch(err => {
          err.json().then(json => {
            this.$Modal.error({
              title: "错误",
              content: json.message
            });
          });
        })
        .then(() => {
          this.loading = false;
        });
    }
  },
  watch: {
    "formItem.order_id": function(newValue, oldValue) {
      if (newValue.length > 1) {
        const url = `/admin/user-statements/${newValue}/get-user-id-from-order-id`;
        this.$http
          .get(url)
          .then(response => {
            response.json().then(json => {
              this.formItem.user_id = json.data;
            });
          })
          .catch(err => {});
      }
    }
  }
};
</script>
