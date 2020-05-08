<template>
  <el-table
    :data="tableData"
    style="width: 100%"
    ref="userStatementsTable"
    @row-click="handleRowClick"
    fit
    stripe
  >
    <el-table-column type="expand">
      <template slot-scope="props">
        <el-form inline class="table-expand">
          <el-form-item v-if="props.row.order_id != null" label="订单号">
            <span>{{ props.row.order_id }}</span>
          </el-form-item>
          <el-form-item v-if="props.row.remark != null" label="备注">
            <span>{{ props.row.remark }}</span>
          </el-form-item>
          <template v-if="props.row.meta != null">
            <el-form-item
              v-for="(chargeItem, index) in props.row.meta.items"
              :key="index"
              :label="chargeItem.name"
            >
              <span>{{ chargeItem.price }}</span>
            </el-form-item>
          </template>
        </el-form>
      </template>
    </el-table-column>
    <el-table-column :label="$t('user-statements.transaction-number')" prop="statementId"></el-table-column>
    <el-table-column :label="$t('app.user-id')" prop="user_id"></el-table-column>
    <el-table-column :label="$t('user-statements.deposit-amount')" prop="in"></el-table-column>
    <el-table-column :label="$t('user-statements.checkout-amount')" prop="out"></el-table-column>
    <el-table-column :label="$t('user-statements.balance-before-transaction')" prop="beforeAmount"></el-table-column>
    <el-table-column :label="$t('user-statements.balance-after-transaction')" prop="afterAmount"></el-table-column>
    <el-table-column :label="$t('user-statements.date-range')" prop="created_at"></el-table-column>
  </el-table>
</template>

<style>
.table-expand {
  font-size: 0;
}
.table-expand label {
  width: 90px;
  color: #99a9bf;
}
.table-expand .el-form-item {
  margin-right: 0;
  margin-bottom: 0;
}
</style>

<script>
import _ from "lodash";

export default {
  props: {
    userStatements: {
      type: Object,
      default: function() {
        return {};
      }
    }
  },
  data: function() {
    return {
      tableData: _.get(this.userStatements, "data", [])
    };
  },
  methods: {
    handleRowClick(row, column, event) {
      this.$refs.userStatementsTable.toggleRowExpansion(row);
    }
  }
};
</script>