<template>
  <div>
    <el-tabs v-model="activeName" type="border-card" :closable="false">
      <el-tab-pane label="创建退仓计划" name="create-entry">
        <template v-if="entryType == 'commodities'">
          <button
            class="ivu-btn ivu-btn-primary"
            @click="addEmptyBox"
            style="margin-left: 10px;"
            v-if="boxesSupported"
          >
            <Icon type="plus" />
            {{ $t("return-plan-entries.click-to-add-a-carton") }}
          </button>
          <Row class="box-container">
            <Col
              span="4"
              v-for="(box, index) in boxes"
              :key="index"
              class="col"
            >
              <div
                @click="showBoxContent(box, index)"
                style="margin-bottom:10px;"
              >
                <Box
                  :items="box.items"
                  :id="index"
                  @removeBox="removeBox"
                ></Box>
              </div>
              <Form :label-width="100">
                <Form-item
                  :label="
                    $t('warehouse-entries.shipping-order-number') + (index + 1)
                  "
                  prop="box.trackingNumber"
                >
                  <Input
                    :placeholder="
                      $t('warehouse-entries.please-input') +
                        $t('warehouse-entries.shipping-order-number')
                    "
                    v-model="box.trackingNumber"
                  ></Input>
                </Form-item>
              </Form>
            </Col>
          </Row>
          <BoxContentModal
            :box="showBox"
            :boxIndex="showBoxIndex"
            :commodities="commodities"
            @cancel="boxConcentModalCancel"
            @ok="boxConcentModalCancel"
            @box-content-change="boxContentChange"
          ></BoxContentModal>
        </template>
        <template v-if="entryType == 'direct_order'">
          <Form :label-width="80">
            <Form-item label="虚拟仓订单">
              <el-select
                v-model="directOrdersForm.ids"
                multiple
                placeholder="请选择虚拟仓订单"
              >
                <el-option
                  v-for="item in directOrders"
                  :key="item.id"
                  :label="item.orderId"
                  :value="item.id"
                ></el-option>
              </el-select>
            </Form-item>
          </Form>
        </template>
        <div style="width: 500px;">
          <AttributeForm
            :formData.sync="formData"
            :has-cant-sold-barcodes="hasCantSoldBarcodes"
            :can-use-check-repair="canUseCheckRepair"
            v-on:is-truck-change="isTruckChange"
            v-on:is-check-repair-change="isCheckRepairChange"
            v-on:has-cant-sold-barcodes-change="HasCantSoldBarcodesChange"
            @submit="submit"
          ></AttributeForm>
        </div>
      </el-tab-pane>
      <el-tab-pane label="批量创建" name="batch-create-entry">
        <batch-uploader
          upload-url="/return-plan/return-plan-entries/batch-create"
          template-url="/templates/退仓计划批量导入模板.xlsx"
          success-redirect="/return-plan/return-plan-entries"
        ></batch-uploader>
      </el-tab-pane>
    </el-tabs>
  </div>
</template>

<script>
import Box from "./WarehouseEntryBox";
import BoxContentModal from "./BoxContentModal";
import AttributeForm from "./ReturnPlanEntryAttributeForm.vue";
import _ from "lodash";
import ElForm from "../../../../node_modules/element-ui/packages/form/src/form.vue";

export default {
  props: {
    commodities: {
      type: Array,
      default: function() {
        return [];
      }
    },
    returnPlan: {
      type: Object,
      default: function() {
        return {};
      }
    },
    saveUrl: String,
    redirectUrl: String,
    canUseCheckRepair: Number,
    entryType: {
      type: String,
      default: "commodities"
    },
    directOrders: {
      type: Array,
      required: false
    }
  },
  data: function() {
    let tempBoxes = _.get(this.returnPlan, "boxes");
    let boxesData = [{ items: [] }];
    if (tempBoxes) {
      boxesData = _.each(tempBoxes, function(box, key) {
        box.items = _.map(box.items, function(item, index) {
          return Object.assign(item, { key: item.commodity_id });
        });
      });
    }

    return {
      activeName: "create-entry",
      boxesSupported: true,
      showBoxIndex: null,
      boxes: boxesData,
      directOrdersForm: {
        ids: []
      },
      hasCantSoldBarcodes: !!_.get(
        this.returnPlan,
        "cant_sold_barcodes",
        false
      ),
      formData: {
        delivery: _.get(this.returnPlan, "delivery"),
        selfDelivery: _.get(this.returnPlan, "selfDelivery"),
        is_truck: _.get(this.returnPlan, "is_truck", false),
        is_check_repair: _.get(this.returnPlan, "is_check_repair", false),
        remark: _.get(this.returnPlan, "remark"),
        sender: _.get(this.returnPlan, "sender"),
        address: _.get(this.returnPlan, "address"),
        zipCode: _.get(this.returnPlan, "zipCode"),
        contact: _.get(this.returnPlan, "contact"),
        boxes_count: _.get(this.returnPlan, "boxes_count"),
        cant_sold_barcodes: _.get(this.returnPlan, "cant_sold_barcodes")
      },
      selectedCantSoldBarCode: false
    };
  },
  methods: {
    HasCantSoldBarcodesChange(hasCantSoldBarcodesState) {
      if (hasCantSoldBarcodesState && this.boxes.length > 1) {
        this.$Modal.warning({
          title: "错误",
          content: "包含不可售货物只允许设置一箱货物信息，请删除多余箱子重试"
        });
        return;
      }

      if (!hasCantSoldBarcodesState) {
        this.formData.cant_sold_barcodes = "";
      }

      this.selectedCantSoldBarCode = !!hasCantSoldBarcodesState;
      this.boxesSupported = !hasCantSoldBarcodesState;
      this.hasCantSoldBarcodes = !!hasCantSoldBarcodesState;
    },

    isTruckChange(isTruckState) {
      if (isTruckState && this.boxes.length > 1) {
        this.$Modal.warning({
          title: "错误",
          content: "卡车发货只允许设置一箱货物信息，请删除多余箱子重试"
        });
        this.formData.is_truck = false;
        return;
      }

      this.boxesSupported = !isTruckState;
      this.formData.is_truck = !!isTruckState;
    },

    isCheckRepairChange(isCheckRepairState) {
      if (isCheckRepairState) {
        const boxMaxProductTypes = _.maxBy(this.boxes, o => {
          return o.items.length;
        });
        if (boxMaxProductTypes.items.length > 1) {
          this.$Modal.warning({
            title: "错误",
            content: "维修检测的每箱货物有且只能有一种SKU，请检查修改后重试"
          });
          this.formData.is_check_repair = false;
          return;
        }

        const boxWithNoImage = _.find(this.boxes, o => {
          return _.find(o.items, item => {
            return (item.commodity && !item.commodity.image) || !item.image;
          });
        });
        if (boxWithNoImage) {
          this.$Modal.warning({
            title: "错误",
            content: "维修检测的每箱货物都必须包含图片，请检查修改后重试"
          });
          this.formData.is_check_repair = false;
          return;
        }
      }
      this.formData.is_check_repair = isCheckRepairState;
    },

    submit() {
      const boxesNotEmpty = _.filter(this.boxes, box => {
        return box.items.length > 0;
      });

      if (boxesNotEmpty.length === 0 && this.entryType !== "direct_order") {
        this.$Modal.warning({
          title: "错误",
          content: "请录入一个有效的箱子"
        });
        return;
      }

      const boxesHasTracking = _.filter(this.boxes, box => {
        return box.trackingNumber;
      });
      if (
        _.uniqBy(boxesHasTracking, "trackingNumber").length !==
        boxesHasTracking.length
      ) {
        this.$Modal.warning({
          title: "错误",
          content: "每个箱子必须有唯一的运单号"
        });
        return;
      }

      if (this.hasCantSoldBarcodes) {
        if (this.boxes.length !== 1) {
          this.$Modal.warning({
            title: "错误",
            content: "只允许输入一个箱子"
          });
          return;
        }

        if (_.first(this.boxes).items.length !== 1) {
          this.$Modal.warning({
            title: "错误",
            content: "只允许输入一个SKU"
          });
          return;
        }
      }

      const boxesData = _.map(boxesNotEmpty, (box, index) => {
        return {
          box_id: index + 1,
          trackingNumber: box.trackingNumber,
          items: _.map(box.items, item => {
            return {
              id: item.key,
              count: item.count
            };
          })
        };
      });

      const data = Object.assign({}, this.formData, {
        boxes: boxesData,
        type: this.entryType,
        directOrderIds: this.directOrdersForm.ids
      });

      if (_.endsWith(this.saveUrl, "return-plan-entries")) {
        this.createPlan(data);
      } else {
        this.updatePlan(data);
      }
    },

    createPlan(data) {
      this.$http
        .post(this.saveUrl, {
          data: data,
          selected_cant_sold_barcodes: this.selectedCantSoldBarCode
        })
        .then(response => {
          this.$Modal.success({
            title: "添加成功",
            content: "成功添加入库单",
            okText: "确认",
            onOk: () => {
              window.location.href = this.redirectUrl;
            }
          });
        })
        .catch(err => {
          let message = "未知错误";

          if (err.status == 422) {
            message = err.body.message;
          }

          alert(message);
        });
    },

    updatePlan(data) {
      this.$http
        .patch(this.saveUrl, {
          data: data,
          selected_cant_sold_barcodes: this.selectedCantSoldBarCode
        })
        .then(response => {
          this.$Modal.success({
            title: "修改成功",
            content: "成功修改入库单",
            okText: "确认",
            onOk: () => {
              window.location.href = this.redirectUrl;
            }
          });
        })
        .catch(err => {
          let message = "未知错误";

          if (err.status == 422) {
            message = err.body.message;
          }

          alert(message);
        });
    },

    addEmptyBox() {
      this.boxes.push(this.buildBox());
    },

    buildBox() {
      return {
        items: []
      };
    },

    removeBox(id) {
      this.boxes.splice(id, 1);
    },

    showBoxContent(box, id) {
      this.showBoxIndex = id;
    },

    boxConcentModalCancel() {
      this.showBoxIndex = null;
      if (this.formData.is_check_repair) {
        this.isCheckRepairChange(true);
      }
    },

    boxContentChange(newItems) {
      this.boxes[this.showBoxIndex].items = newItems;
    }
  },
  computed: {
    showBox() {
      if (this.showBoxIndex !== null) {
        return _.get(this.boxes, this.showBoxIndex);
      } else {
        return null;
      }
    }
  },
  components: {
    ElForm,
    Box,
    BoxContentModal,
    AttributeForm
  }
};
</script>

<style lang="less" scoped>
.col {
  padding-left: 8px;
  padding-right: 8px;
}

.box-container {
  padding-top: 10px;
  width: 100%;
}

.plus-box {
  cursor: pointer;
  text-align: center;
  .ivu-icon-plus {
    font-size: 50px;
    color: #ccc;
  }
}
</style>
