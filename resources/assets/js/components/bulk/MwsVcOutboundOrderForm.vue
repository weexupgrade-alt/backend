<template>
  <div>
    <div style="margin-bottom: 20px;">
      <el-button
              size="small"
              @click="addTab()"
              v-if="canAddDelivery"
      >
        新增发货信息
      </el-button>
    </div>
    <el-tabs v-model="activeTabId" type="border-card" :closable="canAddDelivery" @tab-remove="removeTab">
      <el-tab-pane
              v-for="(item, index) in deliveries"
              :key="item._id"
              :label="'发货信息' + (index + 1)"
              :name="`${item._id}`"
      >
        <select-items
                :key="item._id"
                :commodities="commodities"
                :init-items="item.items"
                @itemsChange="items => handleItemsChange(items, index)"
                editBarCode
        ></select-items>
        <div style="margin-top: 10px;"></div>
        <order-form
                @formChange="formData => handleFormChange(formData, index)"
                :init-data="item"
                :type="type"
        ></order-form>
      </el-tab-pane>
    </el-tabs>
    <div style="margin-top: 10px;"></div>
    <el-button :loading="submitting" data-test-target="submit-button" type="primary" @click="submit">提交</el-button>
  </div>
</template>
<script>
    import SelectItems from '../orders/SelectItems.vue';
    import OrderForm from './MwsOrderForm.vue';

    function handleServerError(err) {
        if (err.status === 422) {
            err.json().then(data => {
                const message = data.message;
                this.$message({
                    showClose: true,
                    message: message,
                    type: 'error'
                });
            })
        }
    }

    export default {
        props: {
            'commodities': Array,
            'initOrder': Object,
            'type': {
                type: String,
                default: 'vc'
            }
        },
        data: function() {
            let deliveries = null;
            if (this.initOrder) {
                deliveries = _.map(this.initOrder.deliveries, delivery => {
                    const mappedDelivery = delivery;
                    mappedDelivery['items'] = _.map(_.get(delivery, 'items', []), (item) => {
                        const commodity = this.commodities.filter(commodity => {
                            return commodity.id === item.commodity_id;
                        })[0];

                        return Object.assign({}, commodity, {
                            newBarcode: item.new_barcode,
                            count: item.count,
                            key: `${commodity.id}`,
                            id: this.randomId(),
                        });
                    });

                    return {
                        ...mappedDelivery,
                        _id: this.guid(),
                    };
                });

            } else {
                deliveries = [ this.gDelivery() ];
            }

            return {
                submitting: false,
                activeTabId: `${deliveries[0]._id}`,
                deliveries: deliveries
            }
        },
        methods: {
            submit() {
                this.submitting = true;

                const data = {
                    deliveries: this.deliveries,
                    type: this.type,
                };

                let request = null;

                if(this.initOrder) {
                    request = this.$http.patch('/bulk-service/mws-outbound-orders/' + this.initOrder.id, data);
                }else {
                 
                    request = this.$http.post('/bulk-service/mws-outbound-orders', data);
                }

                request.then(function(response) {
                    this.$alert('提交成功', '成功提交订单', {
                        confirmButtonText: '确定',
                        callback: action => {
                           // window.location.href = '/bulk-service/outbound-orders';
                        }
                    });
                }).catch(function(err) {
                    handleServerError.call(this, err);
                }).then(function() {
                    this.submitting = false;
                });
            },
            handleFormChange(formData, index) {
                this.deliveries[index].formData = formData;
            },
            handleItemsChange(items, index) {
                this.deliveries[index].commodities = _.map(items, items => ({
                    id: items.key,
                    count: items.count,
                    newBarcode: items.newBarcode
                }));
            },
            gDelivery() {
                return {
                    _id: this.guid(),
                    commodities: []
                };
            },
            guid() {
                function s4() {
                    return Math.floor((1 + Math.random()) * 0x10000)
                        .toString(16)
                        .substring(1);
                }
                return s4() + s4() + '-' + s4() + '-' + s4() + '-' + s4() + '-' + s4() + s4() + s4();
            },
            randomId() {
                return Math.random().toString(36).substr(2, 10);
            },
            addTab() {
                this.deliveries.push(this.gDelivery());
                this.activeTabId = this.deliveries[this.deliveries.length - 1]._id;
            },
            removeTab(targetName) {
                if (this.deliveries.length === 1) {
                    return;
                }

                let tabs = this.deliveries;
                let activeName = this.activeTabId;

                if (activeName === targetName) {
                    tabs.forEach((tab, index) => {
                        if (tab._id === targetName) {
                            let nextTab = tabs[index + 1] || tabs[index - 1];
                            if (nextTab) {
                                activeName = nextTab._id;
                            }
                        }
                    });
                }

                this.activeTabId = activeName;
                this.deliveries = tabs.filter(tab => tab._id !== targetName);
            }
        },
        computed: {
            canAddDelivery: function () {
                return this.type !== 've';
            }
        },
        components: {
            SelectItems,
            OrderForm,
        }
    }
</script>