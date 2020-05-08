<template>
  <div>
    <Input
      v-if="order"
      ref="barcode-input"
      v-model="queryBarCode"
      placeholder="商品条码"
      @on-change="setEnterTimeout"
      @on-enter="checkBarCode"
      :disabled="progressPercent == 100"
    >
      <span slot="prepend">商品条码：</span>
    </Input>
    <div style="margin-top: 10px;"></div>
    <Table stripe border :columns="columns" :data="orderItems"></Table>
    <Progress :percent="progressPercent"></Progress>
  </div>
</template>

<script>
import _ from "lodash";

export default {
  props: {
    order: {
      required: true,
      type: Object
    },
    focus: {
      required: true,
      type: Boolean
    },
    packingMaterials: {
      type: Array
    }
  },

  data: function() {
    let orderItems = null;
    if (this.order) {
      orderItems = [
        ...this.order.items,
        {
          commodity: {
            barCode: "请最后扫描",
            declareChineseName: "订单包材",
            declareEnglishName: "Packing Material"
          },
          count: 1,
          checked: 0,
          isPackingMaterial: true
        }
      ];
    }

    return {
      queryBarCode: "",
      columns: [
        {
          title: "商品条码",
          key: "barCode",
          render(row, column, index) {
            return row.commodity.barCode;
          }
        },
        {
          title: "商品中文名称",
          key: "declareChineseName",
          render(row, column, index) {
            return row.commodity.declareChineseName;
          }
        },
        {
          title: "商品英文名称",
          key: "declareEnglishName",
          render(row, column, index) {
            return row.commodity.declareEnglishName;
          }
        },
        {
          title: "数量",
          key: "count",
          render(row, column, index) {
            return row.count;
          }
        },
        {
          title: "状态指示",
          key: "checked",
          render(row, column, index) {
            const total = row.count;
            const checked = row.checked;
            const need = total - checked;
            let html = "";

            for (let i = 0; i < checked; i++) {
              html +=
                '<Icon type="record" style="margin-left: 5px; color: #00cc66"></Icon>';
            }

            for (let i = 0; i < need; i++) {
              html +=
                '<Icon type="record" style="margin-left: 5px; color: #ff3300"></Icon>';
            }

            return html;
          }
        }
      ],
      orderItems: orderItems,
      enterTimeOut: null
    };
  },

  mounted: function() {
    if (this.focus) {
      const el = $(this.$refs["barcode-input"].$el);
      $(el.children("input").get(0)).focus();
    }
  },
  computed: {
    totalCount() {
      if (this.orderItems) {
        return _.reduce(
          this.orderItems,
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
      if (this.orderItems) {
        return _.reduce(
          this.orderItems,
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
      return _.round(this.totalChecked / this.totalCount, 2) * 100;
    }
  },
  watch: {
    progressPercent(newValue) {
      if (newValue == 100) {
        this.$Notice.success({
          title: "订单检测完成"
        });
        this.$emit("finish", this.orderItems);
      }
    },
    focus: function(newValue) {
      if (newValue) {
        const el = $(this.$refs["barcode-input"].$el);
        el.find("input").focus();
      }
    }
  },
  methods: {
    setEnterTimeout() {
      clearTimeout(this.enterTimeOut);
      this.enterTimeOut = setTimeout(this.checkBarCode, 3000);
    },

    checkBarCode() {
      clearTimeout(this.enterTimeOut);

      const barCode = this.queryBarCode;
      const onlyPackingLeft = this.totalCount - this.totalChecked === 1;

      // 还有未扫描的产品条码，并非只剩包材条码未扫
      if (!onlyPackingLeft) {
        const exists = _.filter(this.order.items, item => {
          return item.commodity.barCode == barCode;
        });

        if (exists.length == 0) {
          this.$Notice.error({
            title: `扫描条码${barCode} 不属于本订单`
          });
          return;
        }
      }

      for (let i = 0; i < this.orderItems.length; i++) {
        const item = this.orderItems[i];
        if (item.commodity.barCode === barCode) {
          if (item.checked < item.count) {
            item.checked += 1;
          } else {
            this.$Notice.error({
              title: `扫描条码${barCode} 已经满足订单内数量`
            });
            return;
          }
        } else if (onlyPackingLeft && item.isPackingMaterial) {
          const exists = _.filter(this.packingMaterials, item => {
            return item.full_barcode == barCode || barCode == "[PKG]";
          });
          if (exists.length == 0) {
            this.$Notice.error({
              title: `扫描条码${barCode} 非包材条码`
            });
            return;
          }

          this.orderItems[i].commodity.barCode = barCode;
          this.orderItems[i].checked = 1;
        }
      }

      this.queryBarCode = "";
    }
  }
};
</script>
