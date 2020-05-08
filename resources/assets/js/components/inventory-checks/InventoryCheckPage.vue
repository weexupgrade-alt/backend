<template>
  <div>
    <button @click="openAddModal" class="btn btn-primary">添加盘点商品</button>

    <div style="margin-top: 10px" v-if="inventoryCommodities.length > 0">
      <Table :columns="inventoryCommodityColumns" :data="inventoryCommodities"></Table>
      <div style="margin-top: 10px"></div>
      <Input type="textarea" placeholder="备注" v-model="remark" />
      <div style="margin-top: 10px"></div>
      <Button type="primary" @click="submit">确认盘点</Button>
    </div>
    <Modal
      v-model="showAddModal"
      width="800"
      title="选择盘点货物"
      @on-ok="addInventory"
      @on-cancel="cancelQuery"
    >
      <el-row :gutter="20">
        <el-col :span="6">
          <Input placeholder="仓库ID" v-model="queryInventoryParams.warehouseId">
            <span slot="prepend">仓库ID</span>
          </Input>
        </el-col>
        <el-col :span="6">
          <Input placeholder="储位号" v-model="queryInventoryParams.containerId">
            <span slot="prepend">储位号</span>
          </Input>
        </el-col>
        <el-col :span="6">
          <Input placeholder="产品SKU" v-model="queryInventoryParams.SKU">
            <span slot="prepend">SKU</span>
          </Input>
        </el-col>
        <el-col :span="6">
          <Input placeholder="产品条码" v-model="queryInventoryParams.barCode">
            <span slot="prepend">条码</span>
          </Input>
        </el-col>
      </el-row>
      <el-row :gutter="20">
        <el-col :span="6">
          <Input placeholder="产品中文名" v-model="queryInventoryParams.chineseName">
            <span slot="prepend">中文名</span>
          </Input>
        </el-col>
        <el-col :span="6">
          <Input placeholder="产品英文名" v-model="queryInventoryParams.englishName">
            <span slot="prepend">英文名</span>
          </Input>
        </el-col>
        <el-col :span="6">
          <Button type="primary" @click="queryInventory" :loading="loadingInventoryCommodities">查询</Button>
        </el-col>
      </el-row>
      <el-row v-if="queryInventoryCommodities">
        <el-col span="24">
          <br />
          <Table
            :columns="queryInventoryColumns"
            :data="queryInventoryCommodities"
            @on-selection-change="queryInventoryCommoditiesSelectedChange"
          ></Table>
        </el-col>
      </el-row>
    </Modal>
  </div>
</template>
<script>
import _ from "lodash";

const sharedColumn = [
  {
    title: "商品条码",
    render(row, column, index) {
      return row.barCode;
    }
  },
  {
    title: "商品SKU",
    render(row, column, index) {
      return row.SKU;
    }
  },
  {
    title: "商品中文名称",
    render(row, column, index) {
      return row.declareChineseName;
    }
  },
  {
    title: "商品英文名称",
    render(row, column, index) {
      return row.declareEnglishName;
    }
  },
  {
    title: "流通区数量",
    render(row, column, index) {
      return _.get(row, "rack_count");
    }
  },
  {
    title: "流通区柜号",
    render(row, column, index) {
      return _.get(row, "rack_container_id");
    }
  },
  {
    title: "密集区数量",
    render(row, column, index) {
      return _.get(row, "stack_count");
    }
  },
  {
    title: "密集区箱号",
    render(row, column, index) {
      return _.get(row, "stack_container_id");
    }
  },
  {
    title: "总数量",
    render(row, column, index) {
      return row.total_count;
    }
  }
];

export default {
  data: function() {
    return {
      showAddModal: false,
      warehouseCommodities: null,
      inventoryCommodities: [],
      remark: null,

      inventoryCommodityColumns: _.concat(sharedColumn, [
        {
          title: "盘点数量",
          render(row, column, index) {
            return `<Input v-model="inventoryCommodities[${index}].check_count" />`;
          }
        },
        {
          title: "备注",
          render(row, column, index) {
            return `<Input v-model="inventoryCommodities[${index}].remark" />`;
          }
        },
        {
          title: "操作",
          render(row, column, index) {
            return `<i-button type="error" size="small" @click="removeInventory(${index})">删除</i-button>`;
          }
        }
      ]),

      loadingInventoryCommodities: false,
      queryInventoryCommoditiesSelected: null,
      queryInventoryParams: {
        SKU: null,
        barCode: null,
        chineseName: null,
        englishName: null,
        containerId: null,
        warehouseId: null
      },
      queryInventoryCommodities: null,
      queryInventoryColumns: _.concat(
        [
          {
            type: "selection",
            width: 60,
            align: "center"
          }
        ],
        sharedColumn
      )
    };
  },
  methods: {
    openAddModal: function() {
      this.showAddModal = true;
    },
    addInventory: function() {
      const existCommoditiyId = _.map(
        this.inventoryCommodities,
        commodity => commodity.id
      );

      const selectedCommodities = _.filter(
        this.queryInventoryCommoditiesSelected,
        commodity => {
          return _.indexOf(existCommoditiyId, commodity.id) == -1;
        }
      );

      this.inventoryCommodities = _.concat(
        this.inventoryCommodities,
        selectedCommodities
      );
    },
    cancelQuery: function() {},
    queryInventoryCommoditiesSelectedChange: function(selection) {
      this.queryInventoryCommoditiesSelected = selection;
    },
    submit: function() {
      const params = {
        items: this.inventoryCommodities,
        remark: this.remark,
        warehouseId: this.queryInventoryParams.warehouseId
      };

      this.$http
        .post("/admin/inventory-checks", params)
        .then(response => {
          response.json().then(json => {
            alert("保存成功");
            window.location.href = "/admin/inventory-checks";
          });
        })
        .catch(err => {});
    },
    removeInventory: function(index) {
      this.inventoryCommodities.splice(index, 1);
    },
    queryInventory: function() {
      const params = this.queryInventoryParams;
      const queryUrl = "/admin/warehouse-commodities";

      if (
        !params.SKU &&
        !params.barCode &&
        !params.containerId &&
        !params.englishName &&
        !params.chineseName
      ) {
        this.$Modal.error({
          title: "错误",
          content: "SKU、条码、储位号、中文名、英文名至少填写一个",
          okText: "确认"
        });
        return;
      }

      this.loadingInventoryCommodities = true;
      this.$http
        .get(queryUrl + "?" + jQuery.param(params))
        .then(response => {
          this.loadingInventoryCommodities = false;
          response.json().then(json => {
            this.queryInventoryCommodities = json;
          });
        })
        .catch(err => {
          this.loadingInventoryCommodities = false;
        });
    }
  }
};
</script>

<style>
.el-row {
  margin-bottom: 10px;
}
</style>
