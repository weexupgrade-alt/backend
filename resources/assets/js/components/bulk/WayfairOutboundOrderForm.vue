<template>
  <div>
    <el-tabs v-model="activeName" type="border-card" :closable="false">
      <el-tab-pane label="创建订单" name="create-order">
        <div>
          <div class="row">
            <div class="col-sm-12">
              <h4 class="header">
                | 订单信息
                <button
                  style="margin-left: 10px;"
                  class="ivu-btn ivu-btn-primary ivu-btn-small"
                  @click="addBox()"
                >增加跟踪号</button>
              </h4>
            </div>
          </div>
          <el-form label-position="top">
            <template>
              <div style="margin-top: 10px;"></div>
              <div class="row">
                <div class="col-sm-4" v-for="(box, index) in boxes" :key="box._id">
                  <Modal v-model="box.showTransfer" width="860">
                    <el-transfer
                      filterable
                      v-model="box.commoditiesKeys"
                      @change="handleTransferChange(box)"
                      :filter-method="filterMethod"
                      :render-content="render"
                      :titles="['可选列表', '已选列表']"
                      :data="commoditiesForTransfer"
                    ></el-transfer>
                  </Modal>
                  <el-card class="box-card" style="margin-bottom: 20px;">
                    <div slot="header" class="clearfix">
                      <span>箱子 {{ index + 1 }}</span>
                      <i-button
                        style="float: right; padding: 3px 5px"
                        v-if="boxes.length > 1"
                        type="error"
                        @click="deleteBox(box._id)"
                      >{{ $t("return-orders.delete") }}</i-button>
                      <i-button
                        style="float: right; padding: 3px 5px; margin-right: 5px;"
                        type="primary"
                        @click="box.showTransfer = true"
                      >增加产品货物</i-button>
                    </div>
                    <el-table :data="box.items" style="width: 100%">
                      <el-table-column prop="barCode" label="条码"></el-table-column>
                      <el-table-column prop="SKU" label="SKU"></el-table-column>
                      <el-table-column label="数量">
                        <template slot-scope="scope">
                          <InputNumber :min="1" v-model="scope.row.count" placeholder="数量"></InputNumber>
                        </template>
                      </el-table-column>
                      <el-table-column label="操作" width="80">
                        <template slot-scope="scope">
                          <el-button
                            size="mini"
                            type="danger"
                            @click="deleteItem(box, scope.row)"
                          >删除</el-button>
                        </template>
                      </el-table-column>
                    </el-table>

                    <el-form-item label="Tracking">
                      <el-input v-model="box.tracking_no" placeholder="Tracking Number"></el-input>
                    </el-form-item>

                    <el-form-item label="Label">
                      <file-uploader
                        @file-change="handleLabelUpload"
                        :init-file-url="box.label_image_url"
                        :resource-id="box._id"
                      ></file-uploader>
                    </el-form-item>
                  </el-card>
                </div>
              </div>
            </template>
          </el-form>
        </div>
      </el-tab-pane>
      <el-tab-pane label="批量创建" name="batch-create-order">
        <batch-uploader
          upload-url="/bulk-service/outbound-orders/batch-create"
          template-url="/templates/Wayfair大宗订单导入模板.xlsx"
          success-redirect="/bulk-service/outbound-orders"
        ></batch-uploader>
      </el-tab-pane>
    </el-tabs>
    <div style="margin-top: 10px;"></div>
    <el-button
      v-if="activeName == 'create-order'"
      :loading="submitting"
      data-test-target="submit-button"
      type="primary"
      @click="submit"
    >提交</el-button>
  </div>
</template>

<script>
import FileUploader from "./FileUploader.vue";
import _ from "lodash";

function handleServerError(err) {
  if (err.status === 422) {
    err.json().then(data => {
      const message = data.message;
      this.$message({
        showClose: true,
        message: message,
        type: "error"
      });
    });
  }
}

export default {
  props: {
    commodities: Array,
    initOrder: Object
  },
  data: function() {
    let boxes = [this.gBox()];

    if (this.initOrder) {
      boxes = _.map(this.initOrder.boxes, box => {
        const mappedBox = box;
        mappedBox["items"] = _.map(_.get(box, "items", []), item => {
          const commodity = this.commodities.filter(commodity => {
            return commodity.id === item.commodity_id;
          })[0];

          return Object.assign({}, commodity, {
            count: item.count
          });
        });

        mappedBox["commoditiesKeys"] = _.map(
          _.get(box, "itemIds", []),
          itemId => {
            return `${itemId}`;
          }
        );

        return {
          ...mappedBox,
          showTransfer: false,
          _id: this.guid()
        };
      });
    }

    return {
      submitting: false,
      boxes: boxes,
      type: "wayfair",
      activeName: "create-order"
    };
  },
  methods: {
    submit() {
      this.submitting = true;

      const data = {
        deliveries: null,
        boxes: this.boxes,
        type: this.type
      };

      let request = null;

      if (this.initOrder) {
        request = this.$http.patch(
          `/bulk-service/outbound-orders/${this.initOrder.id}`,
          data
        );
      } else {
        request = this.$http.post("/bulk-service/outbound-orders", data);
      }

      request
        .then(function(response) {
          this.$alert("提交成功", "成功提交订单", {
            confirmButtonText: "确定",
            callback: action => {
              window.location.href = "/bulk-service/outbound-orders";
            }
          });
        })
        .catch(function(err) {
          handleServerError.call(this, err);
        })
        .then(function() {
          this.submitting = false;
        });
    },
    handleLabelUpload(url, boxId) {
      _.forEach(this.boxes, box => {
        if (box._id == boxId) {
          box.label_image_url = url;
        }
      });
    },
    handleTransferChange(box) {
      box.items = _.map(box.commoditiesKeys, key => {
        const commodity = this.fetchCommodity(key);
        return Object.assign({}, commodity, {
          count: 1
        });
      });
    },
    render(h, commodity) {
      return (
        <span>
          {commodity.barCode} - {commodity.SKU} - {commodity.declareChineseName}{" "}
          - {commodity.declareEnglishName}
        </span>
      );
    },
    fetchCommodity(key) {
      return _.find(this.commoditiesForTransfer, commodity => {
        return commodity.key == key;
      });
    },
    filterMethod(query, data) {
      return (
        _.includes(data.SKU, query) ||
        _.includes(data.barCode, query) ||
        _.includes(data.declareChineseName, query) ||
        _.includes(data.declareEnglishName, query)
      );
    },
    gBox() {
      return {
        _id: this.guid(),
        showTransfer: false,
        items: [],
        commoditiesKeys: [],
        label_image_url: null,
        tracking_no: null
      };
    },
    guid() {
      function s4() {
        return Math.floor((1 + Math.random()) * 0x10000)
          .toString(16)
          .substring(1);
      }
      return `${s4()}${s4()}-${s4()}-${s4()}-${s4()}-${s4()}${s4()}${s4()}`;
    },
    randomId() {
      return Math.random()
        .toString(36)
        .substr(2, 10);
    },
    addBox() {
      this.boxes.push(this.gBox());
    },
    deleteBox(id) {
      this.boxes = _.filter(this.boxes, box => {
        return box._id != id;
      });
    },
    deleteItem(box, row) {
      box.items = _.filter(box.items, item => {
        return item.key != row.key;
      });
      box.commoditiesKeys = _.filter(box.commoditiesKeys, key => {
        return key != row.key;
      });
    }
  },
  computed: {
    commoditiesForTransfer() {
      return this.commodities.map(commodity => {
        return Object.assign({}, commodity, { key: `${commodity.id}` });
      });
    }
  },
  components: { FileUploader }
};
</script>

<style lang="less">
.el-form {
  max-width: initial !important;
}

.el-upload-dragger {
  width: 480px;
}

.el-form--label-top .el-form-item__label {
  padding: 0;
}

.el-transfer-panel {
  width: 350px;
}
</style>
