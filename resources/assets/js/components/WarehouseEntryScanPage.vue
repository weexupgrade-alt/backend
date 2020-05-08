<template>
    <div>
      <div class="ant-card" style="height: 100%;">
        <div class="ant-card-body" style="padding: 0px;">
            <div class="input-area" style="margin-top:10px;">
                <Input
                    ref="order-id-input"
                    v-model="query"
                    placeholder="头程单号"
                    @on-enter="searchOrder"
                    @on-change="setEnterTimeout"
                >
                    <span slot="prepend">头程单号：</span>
                </Input>
            </div>
            <div style="margin-top: 10px"></div>
            <div style="margin-top: 10px;">
                <Alert type="error" show-icon v-if="err">{{ err }}</Alert>
            </div>
        </div>
        <div class="input-area">
            <transition name="fade">
                <Spin v-if="loading"></Spin>
            </transition>
            <template v-if="this.tableData.length > 0">
                <Input
                    key="barcode-scan"
                    ref="bar-code-input"
                    v-model="scanCode"
                    placeholder="扫描条码"
                    :disabled="putAwayFinish"
                    @on-change="setScanTimeout"
                    @on-enter="checkItems"
                ></Input>
                <div style="margin-top: 10px"></div>
                <el-table
                    v-if="this.tableData.length > 0"
                    key="table"
                    :data="tableData"
                    style="width: 100%"
                >
                    <el-table-column label="箱号" align="center" width="180">
                        <template slot-scope="scope">{{ scope.row.boxes.join(',') }}</template>
                    </el-table-column>
                    <el-table-column prop="commodity.barCode" label="商品条码" align="center"></el-table-column>
                    <el-table-column prop="commodity.SKU" label="商品SKU" align="center"></el-table-column>
                    <el-table-column label="扫码状态">
                        <template slot-scope="scope">
                            <input style="width: 50px;" v-model="scope.row.checked">
                            / {{scope.row.count}}
                        </template>
                    </el-table-column>
                    <el-table-column label="不合格库存">
                        <template slot-scope="scope">
                            <input style="width: 50px;" v-model="scope.row.unqualified"></Input>
                            <input type="hidden" style="width: 50px;" v-model="scope.row.box_id"></Input>
                        </template>
                    </el-table-column>
                </el-table>
                <div style="margin-top: 10px"></div>
                <el-button
                    type="primary"
                    @click="finishCheck"
                    :disabled="puttingAway"
                    v-if="!putAwayFinish"
                >完成入库</el-button>
                <div style="margin-top: 10px"></div>
                <el-table v-if="putAwayFinish" key="table" :data="tableData" style="width: 100%">
                    <el-table-column prop="commodity.barCode" label="商品条码" align="center"></el-table-column>
                    <el-table-column label="流通区位置" sortable prop="result.rack.container_id"></el-table-column>
                    <el-table-column label="流通区上架数" prop="result.rack.fitting_count"></el-table-column>
                    <el-table-column label="密集区位置" sortable prop="result.stack.container_id"></el-table-column>
                    <el-table-column label="密集区上架数" prop="result.stack.fitting_count"></el-table-column>
                </el-table>
            </template>
        </div>
      </div>
    </div>
</template>

<script>
import ReturnPlanItemsCheck from "./ReturnPlanItemsCheck.vue";
import _ from "lodash";
import { Loading } from "element-ui";

export default {
  props: ["entryId"],
  data: function() {
    return {
      query: this.entryId,
      data: null,
      err: null,
      loading: false,
      enterTimeOut: null,
      scanTimeOut: null,
      tableData: [],
      scanCode: "",
      putAwayFinish: false,
      puttingAway: false
    };
  },
  mounted: function() {
    const el = $(this.$refs["order-id-input"].$el);
    $(el.children("input").get(0)).focus();

    // 如果有默认数据
    if (this.entryId) {
      this.searchOrder();
    }
  },
  methods: {
    focusBarCodeInput() {
      const el = $(this.$refs["bar-code-input"].$el);
      $(el.children("input").get(0)).focus();
    },
    setEnterTimeout() {
      clearTimeout(this.enterTimeOut);
      this.enterTimeOut = setTimeout(this.searchOrder, 3000);
    },
    setScanTimeout() {
      clearTimeout(this.scanTimeOut);
      this.scanTimeOut = setTimeout(this.checkItems, 3000);
    },

    searchOrder() {
      clearTimeout(this.enterTimeOut);

      this.loading = true;
      this.data = null;
      this.tableData = [];
      this.putAwayFinish = false;

      const queryUrl = "/admin/warehouse-entries/search";

      const queryString = $.param({
        id: this.query
      });

      this.$http
        .get(`${queryUrl}?${queryString}`.replace("%1D", ""))
        .then(response => {
          response
            .json()
            .then(res => {
              this.data = res;
              this.tableData = _.map(
                _.groupBy(
                  _.flatMap(res.boxes, box => {
                    return _.map(box.items, item => {
                      return {
                        ...item,
                        checked: 0,
                        unqualified_count: item.unqualified_count,
                        box: {
                          id: box.boxId
                        }
                      };
                    });
                  }),
                  "commodity_id"
                ),
                itemGroup => {
                  const totalCount = _.reduce(
                    itemGroup,
                    (acc, item) => {
                      return acc + item.count;
                    },
                    0
                  );

                  const totalBoxes = _.reduce(
                    itemGroup,
                    (acc, item) => {
                      return _.concat(acc, item.box.id);
                    },
                    []
                  );

                  return {
                    ..._.first(itemGroup),
                    count: totalCount,
                    boxes: totalBoxes
                  };
                }
              );
            })
            .then(() => {
              this.loading = false;
              this.err = null;
              this.focusBarCodeInput();
            });
        })
        .catch(err => {
          err.json().then(res => {
            this.err = res["message"];
          });

          this.loading = false;
        });
    },
    checkItems() {
      clearTimeout(this.scanTimeOut);

      const barCode = this.scanCode;

      const exists = _.filter(this.tableData, item => {
        return item.commodity.barCode == barCode;
      });

      if (exists.length === 0) {
        this.$Notice.error({
          title: `商品条码${barCode} 不属于本头程单`
        });
        return;
      }

      for (let i = 0; i < this.tableData.length; i++) {
        const item = this.tableData[i];
        if (item.commodity.barCode === barCode) {
          item.checked += 1;
        }
      }

      this.scanCode = "";
    },
    finishCheck() {
      this.puttingAway = true;
      const requestUrl = "/admin/warehouse-entries/put-away";
      this.$http
        .post(requestUrl, {
          id: this.data.id,
          commodities: _.map(this.tableData, item => {
            return {
              id: item.commodity_id,
              count: item.checked,
              unqualified_count: item.unqualified > 0 ? item.unqualified : 0,
              boxid: item.box_id
            };
          })
        })
        .then(response => {
          response.json().then(json => {
            this.tableData = _.map(this.tableData, item => {
              return {
                ...item,
                result: json[item.commodity_id]
              };
            });
          });
        })
        .then(response => {
          this.putAwayFinish = true;
          this.puttingAway = false;
        });
    }
  },
  created: function() {
    this.$Notice.config({
      top: 65,
      duration: 3
    });
  },
  computed: {},
  components: {
    ReturnPlanItemsCheck
  }
};
</script>

<style lang="less" scoped>
.input-area {
  .input {
    text-align: center;
  }
  width: 80%;
  margin: 0 auto;
}

.content-area {
  width: 50%;
  margin: 0 auto;
  margin-top: 10px;
}

.tabs {
  display: flex;
  border-bottom: #d7dde4 solid 1px;
  .tab {
    display: inline-block;
    height: 100%;
    padding: 8px 16px;
    margin-right: 16px;
    box-sizing: border-box;
    cursor: pointer;
    text-decoration: none;
    transition: color 0.3s ease-in-out;
    &.active {
      color: #39f;
      border-bottom: #39f solid 1px;
    }
  }
}
</style>

<style>
.ivu-spin-dot {
  margin: 0 auto;
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.5s;
}

.fade-enter,
.fade-leave-active {
  opacity: 0;
}
</style>
