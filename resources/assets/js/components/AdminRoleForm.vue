<template>
  <div>
    <el-tabs v-model="warehouseId" type="border-card" @tab-click="handleTabSwitch">
      <el-tab-pane v-for="(w,index) in warehouses" :key="index" :label="w.code" :name="w.code">
        <el-form ref="formData" :model="formData" label-width="140px">
          <el-form-item label="角色名称">
            <el-input v-model="formData.name"></el-input>
          </el-form-item>
          <el-form-item v-for="(p, i) in permissions" :key="i" :label="p.name">
            <el-checkbox-group v-model="formData.permissions[p.key]">
              <div style="display: block;">
                <el-checkbox
                  label="admin.checked.all"
                  @change="checked => {handleCheckAll(checked, p.key)}"
                >全选</el-checkbox>
              </div>
              <el-checkbox
                v-for="(c, ci) in p.children"
                :key="ci"
                :label="c.values.join()"
              >{{c.name}}</el-checkbox>
            </el-checkbox-group>
          </el-form-item>
          <el-form-item>
            <el-button type="primary" @click="handleSubmit">保存</el-button>
          </el-form-item>
        </el-form>
      </el-tab-pane>
    </el-tabs>
  </div>
</template>

<style>
label {
  font-weight: normal;
}
.el-form-item {
  margin-bottom: 10px;
}
.el-checkbox + .el-checkbox {
  margin-left: 0px;
}
.el-checkbox {
  margin-right: 30px;
}
</style>

<script>
import _ from "lodash";

export default {
  props: {
    warehouses: Array,
    permissions: Array,
    role: Object,
    saveUrl: String
  },
  data() {
    const warehouseId = "IL1";

    return {
      warehouseId: warehouseId,
      formData: this.loadData(warehouseId)
    };
  },

  methods: {
    loadData(warehouseId) {
      const roleData = { name: null, permissions: {} };
      let checkedPermissions = null;

      if (this.role) {
        checkedPermissions = this.role.permissions[warehouseId];
        roleData.name = this.role.name;
      }

      for (let index = 0; index < this.permissions.length; index++) {
        const element = this.permissions[index];
        let checkedCount = 0;

        if (checkedPermissions && checkedPermissions[element.key]) {
          checkedCount = checkedPermissions[element.key].length;
          roleData.permissions[element.key] = checkedPermissions[element.key];
        } else {
          roleData.permissions[element.key] = [];
        }
      }
      return roleData;
    },
    loadPermissions(key) {
      const list = _.filter(this.permissions, value => {
        return value.key == key;
      });
      return list[0];
    },
    handleCheckAll(checked, key) {
      if (!checked) {
        this.formData.permissions[key] = [];
        return;
      }

      const permissions = this.loadPermissions(key);
      _.forEach(permissions.children, child => {
        this.formData.permissions[key].push(child.values.join());
      });
      this.formData.permissions[key] = _.uniq(this.formData.permissions[key]);
    },
    handleTabSwitch(tab, event) {
      this.formData = this.loadData(tab.label);
    },
    handleSubmit() {
      let request = null;
      let permissions = {};
      let data = { name: this.formData.name };

      if (this.role && !_.isEmpty(this.role.permissions)) {
        permissions = this.role.permissions;
      }

      _.set(permissions, this.warehouseId, this.formData.permissions);
      _.set(data, "permissions", permissions);

      if (this.role) {
        request = this.$http.patch(this.saveUrl, data);
      } else {
        request = this.$http.post(this.saveUrl, data);
      }

      request
        .then(() => {
          if (this.role) {
            alert("修改成功");
            window.location.reload();
          } else {
            alert("保存成功");
            window.location.href = "/admin/admin-roles";
          }
        })
        .catch(err => {});
    }
  }
};
</script>