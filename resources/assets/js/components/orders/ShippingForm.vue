<template>
  <div class="form-container">
    <div class="row">
      <div class="col-sm-12">
        <h4 class="header">| {{ $t('return-orders.shipping-order-information')}}</h4>
      </div>
    </div>

    <div class="row" style="margin-top:10px;">
      <div class="col-sm-6">
        <Form ref="form" :model="formData" :label-width="100" :rules="ruleValidate">
          <Form-item :label="$t('return-orders.shipping-method')" prop="shipping_channel_key">
            <Select
              v-model="formData.shipping_channel_key"
              placeholder="请选择渠道"
              class="shipping-channel-select"
              filterable
            >
              <Option
                :value="channel.key"
                :key="channel.key"
                v-for="channel in shippingChannels"
                :data-channel-key="channel.key"
                :disabled="channel.errors.length > 0"
                :label="channel.key + ' ' + channel.chinese_name"
              >
                <p>{{ channel.key }} {{ channel.chinese_name }} | {{ channel.tip }}</p>
                <template v-if="channel.errors.length > 0">
                  <p
                    class="channel-error"
                    v-for="error in channel.errors"
                  >条件: {{error.attribute}}，要求: {{error.limit}} 实际: {{error.tester}}</p>
                </template>
              </Option>
            </Select>
          </Form-item>

          <Form-item :label="$t('return-orders.reference-number')" prop="ref_no">
            <Input
              v-model="formData.ref_no"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.reference-number')"
            ></Input>
          </Form-item>

          <Form-item :label="$t('return-orders.store-name')" prop="shop_name">
            <Input
              v-model="formData.shop_name"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.store-name')"
            ></Input>
          </Form-item>

          <Form-item :label="$t('return-orders.name')" prop="consigneeAddress.contact_name">
            <Input
              v-model="formData.consigneeAddress.contact_name"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.name')"
            ></Input>
          </Form-item>

          <Form-item :label="$t('return-orders.country')" prop="country">
            <Select
              filterable
              v-model="formData.consigneeAddress.country"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.country')"
            >
              <Option
                :value="country_code"
                :key="country_code"
                v-for="(country_name, country_code) in countries"
              >{{ country_code}} {{ country_name }}</Option>
            </Select>
          </Form-item>

          <Form-item :label="$t('return-orders.state')" prop="consigneeAddress.state">
            <Input
              v-model="formData.consigneeAddress.state"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.state')"
            ></Input>
          </Form-item>

          <Form-item :label="$t('return-orders.city')" prop="consigneeAddress.city">
            <Input
              v-model="formData.consigneeAddress.city"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.city')"
            ></Input>
          </Form-item>

          <Form-item :label="$t('return-orders.address1')" prop="consigneeAddress.street1">
            <Input
              type="textarea"
              v-model="formData.consigneeAddress.street1"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.address1')"
            ></Input>
          </Form-item>

          <Form-item :label="$t('return-orders.address2')" prop="consigneeAddress.street2">
            <Input
              type="textarea"
              v-model="formData.consigneeAddress.street2"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.address2')"
            ></Input>
          </Form-item>

          <Form-item
            :label="$t('return-orders.address3')"
            prop="consigneeAddress.street3"
            :required="false"
            v-show="formData.consigneeAddress.country !== 'US'"
          >
            <Input
              type="textarea"
              v-model="formData.consigneeAddress.street3"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.address3')"
            ></Input>
          </Form-item>

          <Form-item :label="$t('return-orders.postal-code')" prop="consigneeAddress.postal_code">
            <Input
              v-model="formData.consigneeAddress.postal_code"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.postal-code')"
            ></Input>
          </Form-item>

          <Form-item
            :label="$t('return-orders.contact-info')"
            :required="formData.consigneeAddress.country !== 'US'"
            prop="consigneeAddress.phone"
          >
            <Input
              v-model="formData.consigneeAddress.phone"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.contact-info')"
            ></Input>
          </Form-item>

          <Form-item :label="$t('return-orders.note')" prop="remark">
            <Input
              type="textarea"
              v-model="formData.remark"
              :placeholder="$t('return-orders.please-input') + $t('return-orders.note')"
            ></Input>
          </Form-item>

          <Form-item :label="$t('是否添加包材')" prop="is_package">
            <Select filterable v-model="formData.is_package" :placeholder="否">
              <Option :value="true" :key="formData.is_package">是</Option>
              <Option :value="false" :key="formData.is_package">否</Option>
            </Select>
          </Form-item>

          <Form-item label="SKU信息" prop="sku_info" v-if="orderType == 'direct_order'">
            <Input
              v-model="formData.sku_info"
              :placeholder="$t('return-orders.please-input') + 'SKU信息'"
            ></Input>
          </Form-item>

          <slot></slot>

          <Form-item>
            <Button
              type="primary"
              @click="submit"
              :disabled="submitting"
            >{{ $t('return-orders.submit') }}</Button>
          </Form-item>
        </Form>
        <div style="display: none">{{ totalCount }}</div>
      </div>
    </div>
  </div>
</template>

<script>
import _ from "lodash";

export default {
  props: {
    defaultFormData: {
      type: Object,
      required: false,
      default: function() {
        return {};
      }
    },
    isReturnForm: {
      type: Boolean,
      default: function() {
        return false;
      }
    },
    submitting: {
      type: Boolean,
      required: false,
      default: function() {
        return false;
      }
    },
    orderType: {
      type: String,
      required: false,
      default: ""
    },
    items: {
      type: Array,
      required: false,
      default: function() {
        return [];
      }
    },
    countries: {
      type: Object,
      required: true
    }
  },
  data: function() {
    return {
      changeNums: 0,
      shippingChannels: [],
      formData: {
        package_type: _.get(this.defaultFormData, "package_type", "package"),
        shipping_channel_key: _.get(
          this.defaultFormData,
          "shipping_channel_key"
        ),
        ref_no: _.get(this.defaultFormData, "ref_no"),
        remark: _.get(this.defaultFormData, "remark"),
        shop_name: _.get(this.defaultFormData, "shop_name"),
        sku_info: _.get(this.defaultFormData, "sku_info"),
        is_package: _.get(this.defaultFormData, "is_package", false),
        consigneeAddress: {
          contact_name: _.get(
            this.defaultFormData,
            "consigneeAddress.contact_name"
          ),
          country: _.get(
            this.defaultFormData,
            "consigneeAddress.country",
            "US"
          ),
          phone: _.get(this.defaultFormData, "consigneeAddress.phone"),
          state: _.get(this.defaultFormData, "consigneeAddress.state"),
          city: _.get(this.defaultFormData, "consigneeAddress.city"),
          street1: _.get(this.defaultFormData, "consigneeAddress.street1"),
          street2: _.get(this.defaultFormData, "consigneeAddress.street2"),
          street3: _.get(this.defaultFormData, "consigneeAddress.street3"),
          postal_code: _.get(
            this.defaultFormData,
            "consigneeAddress.postal_code"
          )
        }
      },
      ruleValidate: {
        "consigneeAddress.street1": [
          { required: true, message: "请填写配送地址1" }
        ],
        "consigneeAddress.contact_name": [
          { required: true, message: "请填写姓名" }
        ],
        "consigneeAddress.state": [{ required: true, message: "请填写州" }],
        "consigneeAddress.city": [{ required: true, message: "请填写城市" }],
        "consigneeAddress.postal_code": [
          { required: true, message: "请填写邮编" }
        ],
        shipping_channel_key: [{ required: true, message: "请选择运输方式" }],
        "consigneeAddress.phone": []
      }
    };
  },
  created: function() {
    if (this.formData.shipping_channel_key) {
      this.queryChannels({
        items: this.items,
        country: this.formData.consigneeAddress.country
      });
    }
  },
  methods: {
    submit: function() {
      this.$refs.form.validate(valid => {
        if (!valid) {
          return this.$Message.error("表单验证失败!");
        }

        this.$emit("submit", this.formData);
      });
    },
    queryChannels: function(data) {
      data["items"] = _.map(data.items, item => {
        return {
          id: item["key"],
          count: item["count"]
        };
      });

      data["isReturnForm"] = this.isReturnForm;
      data["orderType"] = this.orderType;

      this.$http
        .post("/home/shipping-channels", data)
        .then(response => {
          response.json().then(json => {
            this.shippingChannels = _.sortBy(json, function(channel) {
              return channel.errors.length;
            });
          });
        })
        .catch(err => {});
    }
  },
  computed: {
    totalCount() {
      if (this.changeNums !== 0) {
        this.formData.shipping_channel_key = "";
      }

      this.changeNums += 1;

      this.queryChannels({
        items: this.items,
        country: this.formData.consigneeAddress.country
      });

      return _.reduce(
        this.items,
        function(sum, item) {
          return sum + parseInt(item.count);
        },
        0
      );
    }
  },
  watch: {
    "formData.consigneeAddress.country": function(newCountry) {
      if (newCountry === "US") {
        this.ruleValidate["consigneeAddress.phone"] = [];
      } else {
        this.ruleValidate["consigneeAddress.phone"] = [
          {
            required: true,
            message: "请输入联系电话"
          }
        ];
      }

      this.shipping_channel_key = null;
      this.queryChannels({
        items: this.items,
        country: newCountry
      });
    }
  }
};
</script>

<style lang="less" scoped>
.channel-error {
  font-size: 10px;
}
.header {
  height: 33px;
  line-height: 33px;
  position: relative;
  color: #040404;
  font-size: 15px;
  font-weight: bold;
  margin-top: 10px;
  border-bottom: 1px solid #3c8dbc;
}
</style>
