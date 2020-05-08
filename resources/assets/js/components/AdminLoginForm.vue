<template>
  <div>
    <vue-form :state="formstate" @submit.prevent="onSubmit">
      <validate auto-label class="form-group required-field">
        <label>用户名</label>
        <input v-model="model.name" required name="name" />

        <field-messages name="name" class="form-control-feedback">
          <div slot="required" class="form-control-feedback">请输入用户名</div>
        </field-messages>
      </validate>

      <validate
        auto-label
        class="form-group required-field"
        :class="fieldClassName(formstate.password)"
      >
        <label>密码</label>
        <input v-model="model.password" name="password" type="password" required />
        <field-messages name="password" class="form-control-feedback">
          <div slot="required">请输入密码</div>
        </field-messages>
      </validate>

      <button type="submit">登录</button>
    </vue-form>
    <pre>{{ formstate }}</pre>
  </div>
</template>

<script>
export default {
  onSubmit() {},
  data() {
    return {
      formstate: {},
      model: {
        name: "",
        password: ""
      }
    };
  },
  methods: {
    fieldClassName(field) {
      if (!field) {
        return "";
      }
      if ((field.$touched || field.$submitted) && field.$valid) {
        return "has-success";
      }
      if ((field.$touched || field.$submitted) && field.$invalid) {
        return "has-danger";
      }
    }
  }
};
</script>