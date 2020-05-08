<template>
  <div>
    <Modal v-model="showTransfer" width="860">
      <el-transfer
        v-model="targetKeys"
        :data="commoditiesForTransfer"
        :render-content="render"
        :filter-method="filterMethod"
        :titles="['可选列表', '已选列表']"
        filterable
      ></el-transfer>
    </Modal>
    <div class="items-container">
      <div class="row">
        <div class="col-sm-12">
          <h4 class="header">
            | {{ $t("return-orders.product-information") }}
            <button
              style="margin-left: 10px;margin-bottom:5px;"
              class="ivu-btn ivu-btn-primary ivu-btn-small"
              @click="showTransfer = true"
            >
              {{ $t("return-orders.add-product") }}
            </button>
          </h4>
        </div>
      </div>
      <ItemsTable
        :items.sync="items"
        @item-change="emitItemsChange"
        hasActions
        :editBarCode="editBarCode"
      >
        <template slot="actions" slot-scope="item">
          <i-button
            type="error"
            size="small"
            @click="deleteRow(item.props.id)"
            >{{ $t("return-orders.delete") }}</i-button
          >
        </template>
      </ItemsTable>
      <div class="row">
        <div class="col-sm-12 pull-right table-sum">
          {{ $t("return-orders.total-weight") }}：
          <span>{{ totalWeight }} g</span>
          {{ $t("return-orders.total-quantity") }}：
          <span>{{ totalCount }}</span>
          {{ $t("return-orders.total-declared-value") }}：
          <span>{{ totalDeclareValue }}</span>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import ItemsTable from "../WarehouseEntryBoxItemsTable";
import _ from "lodash";
export default {
  props: {
    commodities: {
      type: Array,
      required: true
    },
    initItems: {
      type: Array,
      required: false,
      default: function() {
        return [];
      }
    },
    editBarCode: {
      type: Boolean,
      required: false,
      default: function() {
        return false;
      }
    }
  },
  data: function() {
    return {
      showTransfer: false,
      listStyle: {
        width: "240px",
        height: "300px"
      },
      items: this.initItems,
      targetKeys: _.map(this.initItems, function(item) {
        return `${item.key}`;
      })
    };
  },
  created: function() {
    this.emitItemsChange();
  },
  methods: {
    render(h, commodity) {
      return (
        <span>
          {commodity.barCode} - {commodity.SKU} - {commodity.declareChineseName}{" "}
          - {commodity.declareEnglishName}
        </span>
      );
    },
    filterMethod(query, data) {
      return (
        _.includes(data.SKU, query) ||
        _.includes(data.barCode, query) ||
        _.includes(data.declareChineseName, query) ||
        _.includes(data.declareEnglishName, query)
      );
    },
    transferChange(newTargetKeys) {
      this.targetKeys = newTargetKeys;
    },
    fetchCommodity(key) {
      return _.find(this.commoditiesForTransfer, commodity => {
        return commodity.key == key;
      });
    },
    randomId() {
      return Math.random()
        .toString(36)
        .substr(2, 10);
    },
    editRow(id) {
      const newValue = parseInt(prompt("输入数量"));
      if (!isNaN(newValue) && newValue > 0) {
        const items = _.get(this, "items");
        if (items) {
          const newItems = _.map(items, item => {
            if (item.id == id) {
              item.count = newValue;
            }
            return item;
          });
          this.items = newItems;
        }
      }
    },
    deleteRow(id) {
      const items = _.get(this, "items");
      if (items) {
        const newItems = _.filter(items, item => {
          return item.id != id;
        });
        this.targetKeys = _.map(newItems, item => item.key);
      }
    },
    emitItemsChange() {
      this.$emit("itemsChange", this.items);
    }
  },
  computed: {
    commoditiesForTransfer() {
      return this.commodities.map(commodity => {
        return Object.assign({}, commodity, { key: `${commodity.id}` });
      });
    },
    totalWeight() {
      return (
        _.reduce(
          this.items,
          function(sum, item) {
            return sum + item.weight * 1000 * parseInt(item.count);
          },
          0
        ) / 1000
      );
    },
    totalCount() {
      return _.reduce(
        this.items,
        function(sum, item) {
          return sum + parseInt(item.count);
        },
        0
      );
    },
    totalDeclareValue() {
      return (
        _.reduce(
          this.items,
          function(sum, item) {
            return sum + item.declareValue * 100 * parseInt(item.count);
          },
          0
        ) / 100
      );
    }
  },
  watch: {
    targetKeys: function(newTargetKeys) {
      const items = _.get(this, "items");
      const existItemKeys = _.map(items, item => `${item.key}`);
      const showDeleteIds = _.difference(existItemKeys, newTargetKeys);
      const showCreateIds = _.difference(newTargetKeys, existItemKeys);
      const newCreateItems = _.map(showCreateIds, id => {
        const commodity = this.fetchCommodity(id);
        return Object.assign({}, commodity, { count: 1, id: this.randomId() });
      });

      const newItems = _.filter(items, item => {
        return !_.includes(showDeleteIds, item.key);
      }).concat(newCreateItems);

      this.items = newItems;
    },
    items: function(newItems) {
      this.$emit("itemsChange", newItems);
    }
  },
  components: {
    ItemsTable
  }
};
</script>

<style scoped lang="less">
.table-sum {
  text-align: right;
  span {
    margin-right: 15px;
    color: #ff6602;
    font-size: 15px;
  }
}

.el-transfer-panel {
  width: 350px;
}

.header {
  height: 33px;
  line-height: 33px;
  position: relative;
  color: #040404;
  font-size: 15px;
  font-weight: bold;
  margin-top: 10px;
  border-bottom: 1px solid #3c8dbc;
}
</style>
