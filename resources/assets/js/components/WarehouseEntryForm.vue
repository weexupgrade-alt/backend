<template>
  <div>
    <el-tabs v-model="activeName" type="border-card" :closable="false">
      <el-tab-pane label="创建入库单" name="create-entry">
        <template v-if="entryType == 'commodities'">
          <button class="ant-btn ant-btn-primary" @click="addEmptyBox" style="margin-left: 10px;">
            <Icon type="plus" />
            {{ $t('warehouse-entries.click-to-add-a-carton') }}
          </button>
          <Row class="box-container" style="margin-bottom:10px;">
            <Col span="4" v-for="(box, index) in boxes" :key="index" class="col">
              <div @click="showBoxContent(box, index)">
                <Box :items="box.items" :id="index" @removeBox="removeBox"></Box>
              </div>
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
              <el-select v-model="directOrdersForm.ids" filterable multiple placeholder="请选择虚拟仓订单">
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
          <AttributeForm :formData.sync="formData" @submit="submit"></AttributeForm>
        </div>
      </el-tab-pane>
      <el-tab-pane label="批量创建" name="batch-create-entry">
        <batch-uploader
          :upload-url="uploadUrl"
          template-url="/templates/入库单批量导入模板.xlsx"
          :success-redirect="redirectUrl"
        ></batch-uploader>
      </el-tab-pane>
    </el-tabs>
  </div>
</template>

<script>
import Box from "./WarehouseEntryBox";
import BoxContentModal from "./BoxContentModal";
import AttributeForm from "./WarehouseEntryAttributeForm";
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
    saveUrl: String,
    uploadUrl: String,
    redirectUrl: String,
    entryType: {
      type: String,
      default: "commodities"
    },
    directOrders: {
      type: Array,
      required: false
    }
  },
  data() {
    return {
      activeName: "create-entry",
      showBoxIndex: null,
      boxes: [
        {
          items: []
        }
      ],
      directOrdersForm: {
        ids: []
      },
      formData: {
        trackingNumber: "",
        delivery: "",
        selfDelivery: true,
        remark: "",
        sender: "",
        address: "",
        zipCode: "",
        contact: ""
      }
    };
  },
  methods: {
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

      const boxesData = _.map(boxesNotEmpty, (box, index) => {
        return {
          box_id: index + 1,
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

      const redirectUrl = this.redirectUrl;

      this.$http
        .post(this.saveUrl, { data })
        .then(response => {
          this.$Modal.success({
            title: "添加成功",
            content: "成功添加入库单",
            okText: "确认",
            onOk: () => {
              window.location.href = redirectUrl;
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
    },
    boxContentChange(newItems) {
      this.boxes[this.showBoxIndex].items = newItems;
    }
  },
  computed: {
    showBox() {
      if (this.showBoxIndex !== null) {
        return this.boxes[this.showBoxIndex];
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
