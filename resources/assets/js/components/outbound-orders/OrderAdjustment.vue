<template>
  <div>
    <Select
      style="width:200px; margin-bottom:15px"
      placeholder="请选择包材"
      @on-change="handleMaterialChange"
      v-model="formItems.material_id"
    >
      <Option
        v-for="material in packingMaterials"
        :value="material.id"
        :key="material.id"
      >{{ material.name }}</Option>
    </Select>
    <Input
      v-if="!this.checkVolume"
      ref="actual-weight-input"
      v-model="formItems.actual_weight"
      :placeholder="this.order.weight"
      @on-change="setEnterTimeout"
      @on-enter="submit"
      :disabled="!focus"
    >
      <span slot="prepend">出库重量 克(g)</span>
    </Input>
    <div v-if="this.checkVolume">
      <Input
        ref="actual-weight-input"
        v-model="formItems.actual_weight"
        :placeholder="this.order.weight"
        @on-change="switchLengthTimeout"
        :disabled="!focus"
      >
        <span slot="prepend">出库重量 克(g)</span>
      </Input>
      <div style="margin-top: 10px;"></div>
      <Input
        ref="actual-length-input"
        v-model="formItems.actual_length"
        :placeholder="this.order.length"
        @on-change="switchWidthTimeout"
        :disabled="!focus"
      >
        <span slot="prepend">出库长度 厘米(cm)</span>
      </Input>
      <div style="margin-top: 10px;"></div>
      <Input
        ref="actual-width-input"
        v-model="formItems.actual_width"
        :placeholder="this.order.width"
        @on-change="switchHeightTimeout"
        :disabled="!focus"
      >
        <span slot="prepend">出库宽度 厘米(cm)</span>
      </Input>
      <div style="margin-top: 10px;"></div>
      <Input
        ref="actual-height-input"
        v-model="formItems.actual_height"
        :placeholder="this.order.height"
        @on-change="setEnterTimeout"
        @on-enter="submit"
        :disabled="!focus"
      >
        <span slot="prepend">出库高度 厘米(cm)</span>
      </Input>
    </div>
  </div>
</template>

<script>
import _ from "lodash";
import { Loading } from "element-ui";

export default {
  props: {
    order: {
      required: true,
      type: Object
    },
    checkVolume: {
      required: true,
      type: Boolean
    },
    focus: {
      required: true,
      type: Boolean
    },
    packingMaterials: {
      type: Array,
      required: true
    }
  },
  data: function() {
    return {
      formItems: {
        actual_weight: null,
        actual_width: null,
        actual_length: null,
        actual_height: null,
        packing_charge: this.order.packing_charge,
        material_id: ""
      },
      enterTimeOut: null,
      lengthTimeOut: null,
      widthTimeOut: null,
      heightTimeOut: null
    };
  },
  methods: {
    switchLengthTimeout() {
      clearTimeout(this.lengthTimeOut);
      this.lengthTimeOut = setTimeout(this.switchToLength, 3000);
    },

    switchToLength() {
      const el = $(this.$refs["actual-length-input"].$el);
      $(el.children("input").get(0)).focus();
    },

    switchWidthTimeout() {
      clearTimeout(this.widthTimeOut);
      this.widthTimeOut = setTimeout(this.switchToWidth, 3000);
    },

    switchToWidth() {
      const el = $(this.$refs["actual-width-input"].$el);
      $(el.children("input").get(0)).focus();
    },

    switchHeightTimeout() {
      clearTimeout(this.heightTimeOut);
      this.heightTimeOut = setTimeout(this.switchToHeight, 3000);
    },

    switchToHeight() {
      const el = $(this.$refs["actual-height-input"].$el);
      $(el.children("input").get(0)).focus();
    },

    setEnterTimeout() {
      clearTimeout(this.enterTimeOut);
      this.enterTimeOut = setTimeout(this.submit, 3000);
    },

    handleMaterialChange(query) {
      const material = _.find(this.packingMaterials, item => {
        return item.id == query;
      });
      this.$emit("update-material", material.full_barcode);
    },

    submit() {
      clearTimeout(this.enterTimeOut);
      let loadingInstance = Loading.service();

      this.$http
        .patch("/admin/scan-order/" + this.order.id, this.formItems)
        .then(response => {
          response.json().then(json => {
            this.$emit("order-change", json);
          });
        })
        .catch(err => {
          this.$Notice.error({
            title: err.body.message
          });

          this.loading = false;
        })
        .then(() => {
          loadingInstance.close();
        });
    }
  },
  mounted: function() {
    if (this.focus) {
      const elWeight = $(this.$refs["actual-weight-input"].$el);
      $(elWeight.children("input").get(0)).focus();
    }
  },
  computed: {},
  watch: {
    order: {
      deep: true,
      handler(val) {
        const material = _.find(this.order.items, item => {
          return item.isPackingMaterial;
        });
        if (material) {
          const exists = _.find(this.packingMaterials, item => {
            return item.full_barcode == material.commodity.barCode;
          });
          this.formItems.material_id = exists.id;
        }
      }
    },
    focus: function(newValue) {
      if (newValue) {
        Vue.nextTick(() => {
          const elWeight = $(this.$refs["actual-weight-input"].$el);
          $(elWeight.children("input").get(0)).focus();
        });
      }
    }
  }
};
</script>
