<template>
  <div>
    <Modal
      v-model="showModal"
      :title="title()"
      width="660"
      @on-cancel="cancel"
      @on-ok="ok"
    >
      <Transfer
        :data="commoditiesForTransfer"
        :target-keys="targetKeys"
        :render-format="render"
        :operations="[$t('actions.remove'), $t('actions.add')]"
        :filter-method="filterMethod"
        @on-change="transferChange"
        :list-style="listStyle"
        :titles="['可选列表', '已选列表']"
        filterable
      ></Transfer>
      <template v-if="box && box.items && box.items.length > 0">
        <BoxItemTable :items="box.items" hasActions>
          <template slot="actions" slot-scope="item">
            <i-button
              type="primary"
              size="small"
              @click="editRow(item.props.id)"
              >修改数量</i-button
            >
            <i-button
              type="error"
              size="small"
              @click="deleteRow(item.props.id)"
              >删除</i-button
            >
          </template>
        </BoxItemTable>
      </template>
    </Modal>
  </div>
</template>

<script>
import _ from "lodash";
import BoxItemTable from "./WarehouseEntryBoxItemsTable";

export default {
  props: ["box", "boxIndex", "commodities"],
  data: function() {
    return {
      self: this,
      showModal: null,
      targetKeys: [],
      editingRowIds: [],
      listStyle: {
        width: "250px",
        height: "300px"
      }
    };
  },
  methods: {
    render(commodity) {
      return `${commodity.barCode} - ${commodity.SKU} - ${commodity.declareChineseName} - ${commodity.declareEnglishName}`;
    },
    clear() {
      this.showModal = false;
      this.editingRowIds = [];
    },
    cancel() {
      this.$emit("cancel");
      this.showModal = false;
      this.clear();
    },
    ok() {
      this.$emit("ok");
      this.showModal = false;
      this.clear();
    },
    title() {
      return `箱子${this.boxIndex + 1}内容`;
    },
    filterMethod(data, query) {
      return (
        _.includes(data.SKU, query) ||
        _.includes(data.barCode, query) ||
        _.includes(data.declareChineseName, query) ||
        _.includes(data.declareEnglishName, query)
      );
    },
    editRow(id) {
      const newValue = prompt("输入数量");

      if (newValue != null) {
        const items = _.get(this.box, "items");
        if (items) {
          const newItems = _.map(items, item => {
            if (item.id == id) {
              item.count = newValue;
            }
            return item;
          });

          this.$emit("box-content-change", newItems);
        }
      }
    },
    deleteRow(id) {
      const items = _.get(this.box, "items");
      if (items) {
        const newItems = _.filter(items, item => {
          return item.id != id;
        });
        this.targetKeys = _.map(newItems, item => item.key);
        this.$emit("box-content-change", newItems);
      }
    },
    forceTargetKeysString(newTargetKeys) {
      return _.map(newTargetKeys, key => _.toString(key));
    },
    transferChange(newTargetKeys) {
      //   console.log(newTargetKeys);
      this.targetKeys = this.forceTargetKeysString(newTargetKeys);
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
    }
  },
  computed: {
    commoditiesForTransfer() {
      return this.commodities.map(commodity => {
        return Object.assign({}, commodity, { key: `${commodity.id}` });
      });
    }
  },
  watch: {
    box: function(newBox) {
      const oldShowModal = this.showModal;
      const newShowModal = !!newBox;

      if (!oldShowModal && newShowModal) {
        this.targetKeys = this.forceTargetKeysString(
          _.map(newBox.items, item => item.key)
        );
      }

      this.showModal = newShowModal;
    },

    targetKeys: function(newTargetKeys) {
      const items = _.get(this.box, "items");
      const newTargetKeysStr = this.forceTargetKeysString(newTargetKeys);
      const existItemKeys = _.map(items, item => `${item.key}`);
      const showDeleteIds = _.difference(existItemKeys, newTargetKeysStr);
      const showCreateIds = _.difference(newTargetKeysStr, existItemKeys);

      const newCreateItems = _.map(showCreateIds, id => {
        const commodity = this.fetchCommodity(id);
        return Object.assign({}, commodity, { count: 1, id: this.randomId() });
      });

      const newItems = _.filter(items, item => {
        return !_.includes(showDeleteIds, item.key);
      }).concat(newCreateItems);

      this.$emit("box-content-change", newItems);
    }
  },
  components: {
    BoxItemTable
  }
};
</script>

<style>
.ivu-modal-close {
  z-index: 999;
}
</style>
