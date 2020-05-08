<template>
  <div>
    <el-table
      ref="singleTable"
      :data="profitsData"
      highlight-current-row
      style="width: 100%"
    >
      <el-table-column property="created_at" label="结算日"> </el-table-column>
      <el-table-column property="cashed_month" label="有效业绩月">
      </el-table-column>
      <el-table-column property="admin_user_id" label="客户经理ID">
      </el-table-column>
      <el-table-column property="user_id" label="客户ID"> </el-table-column>
      <el-table-column property="in_amount" label="入账金额"> </el-table-column>
      <el-table-column property="out_amount" label="出账金额">
      </el-table-column>
      <el-table-column property="before_amount" label="交易前余额">
      </el-table-column>
      <el-table-column property="after_amount" label="交易后余额">
      </el-table-column>
      <el-table-column label="操作">
        <template slot-scope="scope">
          <el-button
            v-if="scope.row.user_id != '-'"
            @click="viewDetail(scope.row)"
            type="text"
            size="small"
            >查看明细
          </el-button>
          <el-button
            v-if="scope.row.user_id != '-'"
            @click="exportDetail(scope.row)"
            type="text"
            size="small"
            >导出明细
          </el-button>
        </template>
      </el-table-column>
    </el-table>
  </div>
</template>

<script>
import _ from "lodash";
import moment from "moment";

export default {
  props: ["profits"],
  data() {
    const profitsData = _.map(this.profits, item => {
      return {
        created_at: moment(item.created_at).format("YYYY-MM-DD"),
        cashed_month: moment(item.created_at)
          .subtract(1, "month")
          .format("YYYY-MM"),
        user_id: item.user_id == -1 ? "-" : item.user_id,
        admin_user_id: item.admin_user_id,
        in_amount: _.round(item.in_amount, 2),
        out_amount: _.round(item.out_amount, 2),
        before_amount: _.round(item.before_amount, 2),
        after_amount: _.round(item.after_amount, 2)
      };
    });

    return {
      profitsData: profitsData,
      currentRow: null
    };
  },
  methods: {
    exportDetail(row) {
      window.open(
        `/admin/statistics/profit-details?export=1&created_at=${row.created_at}&admin_user_id=${row.admin_user_id}&user_id=${row.user_id}`
      );
    },
    viewDetail(row) {
      window.open(
        `/admin/statistics/profit-details?created_at=${row.created_at}&admin_user_id=${row.admin_user_id}&user_id=${row.user_id}`
      );
    }
  },
  components: {}
};
</script>
