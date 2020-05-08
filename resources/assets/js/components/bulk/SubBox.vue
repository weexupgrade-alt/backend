<template>
  <div>
    <el-button type="primary" icon="el-icon-plus" @click="addBox">{{ $t('添加箱子') }}</el-button>
    <el-button type="danger" icon="el-icon-mini" @click="deleteBox">{{ $t('清空箱子') }}</el-button>
    <div style="margin-top: 10px"></div>
    <el-row :gutter="20">
      <el-col :span="4" v-for="(box, index) in boxes" :key="index">
        <el-card :body-style="{ padding: '0px' }">
          <div slot="header" class="clearfix">
            <span
              style="font-size: 12px"
            >{{ $t('箱子') }} {{ index + 1 }}，{{ $t('重量') }}：{{ box.weight }}</span>
            <div style="margin-top: 10px"></div>
            <div>
              <el-button type="primary" size="mini" :disabled="copying" @click="copyBox(index)">
                <i class="el-icon-plus"></i>
              </el-button>
              <el-button type="primary" size="mini" @click="editBox(index)">
                <i class="el-icon-edit"></i>
              </el-button>
              <el-button type="danger" size="mini" @click="removeBox(index)">
                <i class="el-icon-delete"></i>
              </el-button>
            </div>
          </div>
          <el-table :data="box.items">
            <el-table-column prop="SKU" label="SKU"></el-table-column>
            <el-table-column prop="count" :label="$t('数量')"></el-table-column>
          </el-table>
        </el-card>
      </el-col>
    </el-row>

    <el-dialog width="800px" v-drag :title="$t('添加箱子')" :visible.sync="editingBox">
      <box-form
        v-if="editingBox"
        :delivery-items="deliveryItems"
        :init-box="editingBox"
        :packing-materials="packingMaterials"
        @submit="handleBoxSubmit"
      ></box-form>
    </el-dialog>
  </div>
</template>

<script>
import BoxForm from "./box/BoxForm.vue";

function handleServerError(err) {
  if (err.status == 422) {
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
    packingMaterials: {
      type: Array
    },
    deliveryItems: {
      type: Array
    },
    initBoxes: {
      type: Array,
      default: function() {
        return [];
      }
    },
    updateUrl: String,
    saveUrl: String,
    deleteUrl: String
  },
  data: function() {
    return {
      boxes: this.initBoxes,
      editingBoxId: null,
      copying: false
    };
  },
  computed: {
    editingBox: {
      get: function() {
        if (this.editingBoxId === "add") {
          return {
            items: [],
            itemIds: [],
            weight: null,
            type: "box",
            packing_material_id: null
          };
        } else if (this.editingBoxId !== null) {
          return this.boxes[this.editingBoxId];
        } else {
          return null;
        }
      },
      set: function(newValue) {
        if (newValue === false) {
          this.editingBoxId = false;
        }
      }
    }
  },
  methods: {
    addBoxToServer(box) {
      this.$http
        .post(this.saveUrl, {
          box: box
        })
        .then(response => {
          response.json().then(box => {
            this.boxes.push(box);
            this.editingBoxId = null;
          });
        })
        .catch(err => {
          handleServerError.call(this, err);
        })
        .then(() => {
          this.copying = false;
        });
    },
    editBoxToServer(box) {
      const box_id = box.id;
      const url = decodeURIComponent(this.updateUrl).replace("$id", box_id);
      this.$http
        .patch(url, {
          box: box
        })
        .then(response => {
          this.editingBoxId = null;
        })
        .catch(err => {
          handleServerError.call(this, err);
        });
    },
    removeBoxToServer(id) {
      const box = this.boxes[id];
      const box_id = box.id;
      const url = decodeURIComponent(this.updateUrl).replace("$id", box_id);

      this.$http
        .delete(url)
        .then(response => {
          this.boxes = _.filter(this.boxes, function(box, index) {
            return index !== id;
          });
          this.$message({
            message: "删除成功",
            type: "success"
          });
        })
        .catch(err => {
          handleServerError.call(this, err);
        });
    },
    removeAllBoxToServer() {
      this.$http
        .delete(this.deleteUrl)
        .then(response => {
          this.boxes = _.filter(this.boxes, function(box, index) {
            return "";
          });
          this.$message({
            message: "删除成功",
            type: "success"
          });
        })
        .catch(err => {
          handleServerError.call(this, err);
        });
    },
    handleBoxSubmit(box) {
      if (this.editingBoxId == "add") {
        this.addBoxToServer(box);
      } else {
        this.editBoxToServer(box);
      }
    },

    addBox: function() {
      this.editingBoxId = "add";
    },
    editBox: function(id) {
      this.editingBoxId = id;
    },
    copyBox: function(id) {
      this.copying = true;
      const box = this.boxes[id];
      this.addBoxToServer(box);
    },
    removeBox: function(id) {
      this.removeBoxToServer(id);
    },
    deleteBox: function() {
      this.removeAllBoxToServer();
    }
  },
  components: {
    BoxForm
  }
};
</script>
