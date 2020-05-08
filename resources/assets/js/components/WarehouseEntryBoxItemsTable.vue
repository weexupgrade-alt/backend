<template>
  <table style="word-break:break-word;width:100%;margin-top:20px;">
    <thead class="ant-table-thead wrapline">
      <tr>
        <th>{{ $t('commodities.barcode') }}</th>
        <th>SKU</th>
        <th>{{ $t('return-orders.chinese-name') }}</th>
        <th>{{ $t('return-orders.english-name') }}</th>
        <th>{{ $t('return-orders.weight') }}</th>
        <th>{{ $t('return-orders.declared-value') }}</th>
        <th>{{ $t('return-orders.amount') }}</th>
        <th v-if="editBarCode">新条码</th>
        <th v-if="hasActions">{{ $t('return-orders.operation')}}</th>
      </tr>
    </thead>

    <tbody class="ant-table-tbody wrapline">
      <tr class="ivu-table-row" v-for="(item, index) in items" :key="index">
        <td>{{ item.barCode }}</td>
        <td>{{ item.SKU }}</td>
        <td>{{ item.declareChineseName }}</td>
        <td>{{ item.declareEnglishName}}</td>
        <td>{{ item.weight }}</td>
        <td>{{ item.declareValue }}</td>
        <td>
          <Input-number v-model="item.count" :min="1" @on-change="itemChange"></Input-number>
        </td>
        <td width="150px" v-if="editBarCode">
          <el-input v-model="item.newBarcode" @change="itemChange"></el-input>
        </td>
        <td v-if="hasActions">
          <slot name="actions" :props="item"></slot>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<script>
export default {
  props: {
    items: {
      type: Array,
      required: true
    },
    hasActions: {
      type: Boolean,
      default: false
    },
    editBarCode: {
      type: Boolean,
      default: false
    }
  },
  methods: {
    itemChange() {
      this.$emit("item-change");
    }
  }
};
</script>
