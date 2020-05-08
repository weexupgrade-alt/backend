<template>
    <div>
        <Form :model="formItem" :label-width="80">
            <Form-item label="运费">
                <Input v-model="formItem['运费']" placeholder="请输入运费"/>
            </Form-item>
            <Form-item label="燃油费">
                <Input v-model="formItem['燃油费']" placeholder="请输入燃油费"/>
            </Form-item>
            <Form-item label="处理费">
                <Input v-model="formItem['处理费']" placeholder="请输入处理费"/>
            </Form-item>
            <Form-item label="服务费">
                <Input v-model="formItem['服务费']" placeholder="请输入服务费"/>
            </Form-item>
            <Form-item label="包材费">
                <Input v-model="formItem['包材费']" placeholder="请输入包材费"/>
            </Form-item>
            <Form-item>
                <Button type="primary" @click="submit">提交</Button>
            </Form-item>
        </Form>
    </div>
</template>

<script>
import _ from "lodash";
export default {
  props: ["priceTable"],
  data: function() {
    return {
      formItem: {
        运费: this.getPriceFromPriceTable("运费"),
        燃油费: this.getPriceFromPriceTable("燃油费"),
        处理费: this.getPriceFromPriceTable("处理费"),
        服务费: this.getPriceFromPriceTable("服务费"),
        包材费: this.getPriceFromPriceTable("包材费")
      }
    };
  },
  methods: {
    submit() {
      this.$emit("submit", this.formItem);
    },
    getPriceFromPriceTable(item) {
      if (!this.priceTable) {
        return null;
      }

      let res = null;
      _.forEach(this.priceTable.items, function(priceItem) {
        if (priceItem.name == item) {
          res = priceItem.price;
        }
      });

      return res;
    }
  }
};
</script>