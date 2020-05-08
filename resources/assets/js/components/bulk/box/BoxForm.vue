<template>
<div>
    <el-card>
      <div slot="header" class="clearfix">
        {{ $t('选择箱内货物及商品数量') }}
      </div>

      <el-row :gutter="20">
        <el-col :span="8">
          <div slot="header" class="clearfix">
            {{ $t('选择箱内商品') }}
          </div>
          <el-select v-model="box.itemIds" multiple :placeholder="$t('选择箱内商品')" @change="handleSelectChange">
            <el-option
              v-for="item in deliveryItems"
              :key="item.commodity_id"
              :label="item.commodity.barCode"
              :value="item.commodity_id">
            </el-option>
          </el-select>
        </el-col>

        <el-col :span="16">
          <el-table
            :data="box.items"
          >
            <el-table-column
                label="FNSKU"
            >
              <template slot-scope="scope">
                <span>{{ findCommodityFromId(scope.row.commodity_id).barCode }}</span>
              </template>

            </el-table-column>
            <el-table-column
              label="SKU"
            >
              <template slot-scope="scope">
                <span>{{ findCommodityFromId(scope.row.commodity_id).SKU }}</span>
              </template>

            </el-table-column>

            <el-table-column
              :label="$t('数量')"
            >
              <template slot-scope="scope">
                <el-input-number v-model="box.items[scope.$index].count"></el-input-number>
              </template>

            </el-table-column>
          </el-table>
        </el-col>
      </el-row>

  </el-card>

  <div style="margin-top: 10px"></div>
  <el-card>
      <div slot="header" class="clearfix">
        {{ $t('填写箱子信息') }}
      </div>
      <el-form ref="form" :model="box" label-width="80px">
        <el-form-item :label="$t('重量')">
          <el-input-number v-model="box.weight"></el-input-number>
        </el-form-item>

        <el-form-item :label="$t('选择包材')">
          <el-select v-model="box.packing_material_id" clearable :placeholder="$t('选择包材')">
            <el-option
              v-for="packing in packingMaterials"
              :key="packing.id"
              :label="packing.name"
              :value="packing.id"
            >
            </el-option>
          </el-select>
        </el-form-item>

        <el-form-item :label="$t('选择类型')">
          <el-select v-model="box.type" :placeholder="$t('选择类型')">
            <el-option value="box" :label="$t('箱子')"></el-option>
            <el-option value="plate" :label="$t('无箱容器')"></el-option>
          </el-select>
        </el-form-item>

      </el-form>
  </el-card>
  <div style="margin-top: 10px"></div>
  <el-button type="primary" icon="el-icon-plus" @click="submit">{{ $t('确认') }}</el-button>

</div>
</template>

<script>
export default {
  props: {
    initBox: {
      type: Object,
      default: {
        items: [],
        itemIds: [],
        weight: null,
        type: 'box',
        packing_material_id: null,
      }
    },
    deliveryItems: Array,
    packingMaterials: Array,
  },
  data: function() {
    return {
      box: this.initBox,
    }
  },
  methods: {
    submit() {
      this.$emit('submit', this.box);
    },
    handleSelectChange: function(itemIds) {
      const box = this.box;
      const existItemIds = _.map(box.items, item => item.commodity_id);

      let newItems = [];

      _.each(itemIds, (itemId) => {
        // 不存在于列表中的ID 创建一个item对象
        if (_.indexOf(existItemIds, itemId) === -1 ) {
          newItems.push({
            commodity_id: itemId,
            count: 1,
            SKU: this.findCommodityFromId(itemId).SKU
          });
        }
      });

      newItems = _.concat(newItems, box.items);

      newItems = _.filter(newItems, function(item) {
        return _.indexOf(itemIds, item.commodity_id) !== -1;
      });

      this.box.items = newItems;
    },
    findCommodityFromId(id) {
      const commodity = _.filter(this.deliveryItems, (item) => {
        return item.commodity_id == id;
      });

      if (commodity.length == 1) {
        return commodity[0].commodity;
      } else {
        return null;
      }
    },
  }
}
</script>
