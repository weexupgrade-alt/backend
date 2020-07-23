<template>
  <div>
    <Input
      :disabled="disableBarcodeInput"
      ref="items-input"
      v-model="queryBarCode"
      placeholder="商品条码"
      @on-change="setEnterTimeout"
      @on-enter="checkItems"
    >
      <span slot="prepend">商品条码：</span>
    </Input>

    <div style="margin-top: 10px"></div>卡车发货：
    <el-switch style="margin-right:10px;" v-model="isTruck" v-on:change="handleIsTruckChange"></el-switch>优先入库：
    <el-switch
      style="margin-right:10px;"
      v-model="isInboundFirst"
      v-on:change="handleIsInboundFirstChange"
    ></el-switch>

    <div style="margin-top: 10px"></div>

    <el-table :data="data.items" border style="width: 100%">
      <el-table-column prop="commodity.user_id" label="客户ID" width="180"></el-table-column>
      <el-table-column prop="commodity.barCode" label="商品条码" width="180"></el-table-column>
      <el-table-column prop="commodity.declareChineseName" label="商品中文名称" width="180"></el-table-column>
      <el-table-column prop="commodity.declareEnglishName" label="商品英文名称" width="180"></el-table-column>
      <el-table-column label="扫描数量" width="125">
        <template slot-scope="scope">
          <el-input-number
            size="small"
            controls-position="right"
            v-model="scope.row.checked"
            :min="1"
            style="width: 100px;"
          ></el-input-number>
        </template>
      </el-table-column>
      <el-table-column label="长">
        <template slot-scope="scope">
          <input
            :disabled="scope.row.return_scan!=0"
            :style="disableSizeWeightInputCSS(scope.row.return_scan)"
            v-model="scope.row.length"
          />
        </template>
      </el-table-column>
      <el-table-column label="宽">
        <template slot-scope="scope">
          <input
            :disabled="scope.row.return_scan!=0"
            :style="disableSizeWeightInputCSS(scope.row.return_scan)"
            v-model="scope.row.width"
          />
        </template>
      </el-table-column>
      <el-table-column label="高">
        <template slot-scope="scope">
          <input
            :disabled="scope.row.return_scan!=0"
            :style="disableSizeWeightInputCSS(scope.row.return_scan)"
            v-model="scope.row.height"
          />
        </template>
      </el-table-column>
      <el-table-column label="重量">
        <template slot-scope="scope">
          <input
            :disabled="scope.row.return_scan!=0"
            :style="disableSizeWeightInputCSS(scope.row.return_scan)"
            v-model="scope.row.weight"
          />
        </template>
      </el-table-column>
      <el-table-column label="删除">
        <template slot-scope="scope">
          <div>
            <el-button type="danger" size="mini" @click="removeLocalItem(scope.row.commodity.id)">
              <i class="el-icon-delete"></i>
            </el-button>
          </div>
        </template>
      </el-table-column>
    </el-table>

    <div style="margin-top: 10px"></div>

    <el-button type="primary" v-if="data.items" @click="finishCheck">完成入库</el-button>
  </div>
</template>

<script>
import _ from "lodash";

export default {
  props: {
    focus: {
      required: true,
      type: Boolean
    },
    checkData: {
      required: true,
      type: Object
    }
  },
  data() {
    return {
      queryBarCode: "",
      data: this.checkData,
      enterTimeOut: null,
      isTruck: false,
      isInboundFirst: false
    };
  },
  mounted: function() {
    if (this.focus) {
      const el = $(this.$refs["items-input"].$el);
      $(el.children("input").get(0)).focus();
    }

    if (_.isEmpty(this.data)) {
      return;
    }

    _.map(this.data.items, o => {
      o.checked = this.data.total_items_amount;
      if (o.commodity) {
        return _.assign(o, o.commodity);
      } else {
        return 0;
      }
    });
  },
  computed: {
    totalCount() {
      if (this.data.items) {
        return _.reduce(
          this.data.items,
          (sum, item) => {
            return item.count + sum;
          },
          0
        );
      } else {
        return null;
      }
    },
    totalChecked() {
      if (this.data.items) {
        return _.reduce(
          this.data.items,
          (sum, item) => {
            return item.checked + sum;
          },
          0
        );
      } else {
        return null;
      }
    },
    progressPercent() {
      let percentNow = _.round(this.totalChecked / this.totalCount, 2) * 100;
      if (percentNow >= 100) {
        percentNow = 100;
      }
      return percentNow;
    },
    disableBarcodeInput() {
      return (
        (this.data.entry && this.data.entry.is_check_repair) || !this.data.items
      );
    }
  },
  watch: {
    focus: function(newValue) {
      if (newValue) {
        const el = $(this.$refs["items-input"].$el);
        el.find("input").focus();
      }
    }
  },
  methods: {
    handleIsTruckChange(value) {
      this.$emit("is-truck-change", value);
    },
    handleIsInboundFirstChange(value) {
      this.$emit("is-inbound-first-change", value);
    },
    setEnterTimeout() {
      this.queryBarCode = this.queryBarCode.toUpperCase();
      var flag = this.checkBarCode();
      if (flag) {
        clearTimeout(this.enterTimeOut);
        this.enterTimeOut = setTimeout(this.checkItems, 3000);
      } else {
        clearTimeout(this.enterTimeOut);
      }
    },
    checkBarCode() {
      var strIndex = this.queryBarCode.indexOf("X0");

      if (strIndex == 0) {
        if (this.queryBarCode.length != 10) {
          return false;
        }
      }

      var strIndex = this.queryBarCode.indexOf("B0");
      if (strIndex == 0) {
        if (this.queryBarCode.length != 10) {
          return false;
        }
      }

      var pattern = new RegExp(
        "[`~!@#$^&*()=|{}':;',\\[\\].<>/?~！@#￥……&*（）——|{}【】‘；：“”'。，、？ ]"
      );
      this.queryBarCode = this.queryBarCode.replace(pattern, "");
      this.queryBarCode = this.queryBarCode.replace(/(^\s*)|(\s*$)/g, "");

      if (this.queryBarCode.length == 0) {
        return false;
      }

      return true;
    },
    addLocalItems(item) {
      const items = this.data.items;
      const existItem = _.find(items, function(i) {
        return i.commodity.id === item.id;
      });

      if (existItem) {
        existItem.checked += 1;
      } else {
        const pushed = {
          checked: 1,
          return_scan: item.return_scan,
          width: item.width,
          height: item.height,
          length: item.length,
          weight: item.weight,
          commodity: item
        };
        if (item.return_scan == 0) {
          pushed.width = null;
          pushed.height = null;
          pushed.length = null;
          pushed.weight = null;
        }
        items.push(pushed);
      }

      this.$emit("barcodes-change", this.data.items);
    },
    removeLocalItem(id) {
      const items = this.data.items;
      _.find(items, function(i, index) {
        if (i.commodity && i.commodity.id === id) {
          items.splice(index, 1);
        }
      });

      this.$emit("barcodes-change", this.data.items);
    },
    checkDefault(barCode) {
      this.$http
        .get("/admin/bulk-commodities?q=barCode|" + barCode)
        .then(response => {
          const data = response.body;
          const item = _.first(data.data);

          if (item) {
            this.addLocalItems(item);
          } else {
            this.$emit("un-exits-barcode-change", barCode);
          }
        })
        .catch(err => {
          console.log(err);
        });
    },
    finishCheck() {
      this.$emit("finish-item");
    },
    checkItems() {
      var flag = this.checkBarCode();
      if (flag) {
        clearTimeout(this.enterTimeOut);
        const barCode = this.queryBarCode;
        this.checkDefault(barCode);
        this.queryBarCode = "";
      }
    },
    disableSizeWeightInputCSS(return_scan) {
      let css = "width: 50px;";
      if (return_scan != 0) {
        css =
          css + "background-color:#ddd;border-color:#ddd;border-style:solid;";
      }
      return css;
    }
  }
};
</script>
