<template>
  <Card class="box" :class="{'empty-box': empty()}">
    <div slot="title">
      <Icon type="ios-box" />
      <span>{{ $t('warehouse-entries.box') }} {{ id + 1}}</span>
      <template>
        <div style="float: right" @click.stop="removeBox">
          <Icon type="close-circled"></Icon>
        </div>
      </template>
    </div>
    <template v-if="items.length == 0">
      <div>
        <Icon type="plus" />
        <p>{{ $t('warehouse-entries.click-to-add-products') }}</p>
      </div>
    </template>

    <template v-else>
      <p>{{ $t('warehouse-entries.in-box') }}</p>
      <p>{{ items.length }}{{ $t('warehouse-entries.type-product') }}</p>
      <p>{{ totalCount }}{{ $t('warehouse-entries.products') }}</p>
    </template>
  </Card>
</template>

<script>
export default {
  props: {
    items: {
      type: Array,
      required: true,
      default: () => {
        return [];
      }
    },
    id: {
      type: Number,
      required: true
    }
  },
  methods: {
    empty() {
      return this.items.length == 0;
    },
    removeBox() {
      this.$emit("removeBox", this.id);
    }
  },
  computed: {
    totalCount() {
      return _.reduce(
        this.items,
        (sum, item) => {
          return sum + parseInt(item.count);
        },
        0
      );
    }
  }
};
</script>

<style scoped lang='less'>
.box {
  cursor: pointer;
  .ivu-card-head {
  }
  text-align: center;
  .ivu-icon-plus {
    font-size: 60px;
    color: #ccc;
  }
  p {
    margin-top: 10px;
  }
}
</style>
