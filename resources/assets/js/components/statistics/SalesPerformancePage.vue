<template>
  <div>
    <el-radio-group v-model="type" size="small" @change="durationChanged">
      <el-radio-button label="day">近30日</el-radio-button>
      <el-radio-button label="week">近12周</el-radio-button>
      <el-radio-button label="month">近12月</el-radio-button>
      <el-radio-button label="year">近10年</el-radio-button>
    </el-radio-group>
    <div style="margin-left: 40px;margin-right:40px;">
      <ve-line
        :data="chartData"
        :mark-line="markLine"
        :toolbox="toolbox"
        :settings="chartSettings"
        :colors="colors"
        :loading="loading"
      >
        <div class="data-empty" v-if="this.salesPerformances.length == 0">
          没有数据
        </div>
      </ve-line>
    </div>
  </div>
</template>

<script>
import _ from "lodash";
import moment from "moment";
import VeLine from "v-charts/lib/line.common";
import "echarts/lib/component/markLine";
import "echarts/lib/component/toolbox";

export default {
  props: ["salesPerformances", "duration"],
  data() {
    this.colors = ["#c23531", "#2f4554"];
    this.chartSettings = {};
    this.toolbox = {
      feature: {
        magicType: { type: ["line", "bar"] }
      }
    };
    this.markLine = {};

    const rows = _.sortBy(
      _.map(this.salesPerformances, value => {
        let format = "YYYY-MM-DD";
        if (this.duration == "month") {
          format = "YYYY-MM";
        }
        if (this.duration == "year") {
          format = "YYYY";
        }

        return {
          日期: moment.parseZone(value.started_at).format(format),
          消费额: _.round(value.total_charge, 2),
          发货量: value.total_commodity_count
        };
      }),
      ["日期"]
    );

    return {
      type: this.duration,
      loading: false,
      chartData: {
        columns: ["日期", "消费额", "发货量"],
        rows: rows
      }
    };
  },
  methods: {
    durationChanged(e) {
      this.loading = true;
      window.location = `/admin/statistics/sales-performances?duration=${e}`;
    }
  },
  components: {
    VeLine
  }
};
</script>

<style>
.data-empty {
  position: absolute;
  left: 0;
  right: 0;
  top: 0;
  bottom: 0;
  display: flex;
  justify-content: center;
  align-items: center;
  background-color: rgba(255, 255, 255, 0.7);
  color: #888;
  font-size: 14px;
}
</style>
