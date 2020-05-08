<template>
  <div>
    <template v-if="entry">
      <Collapse :value="open">
        <Panel name="base-information">
          基本信息
          <template slot="content">
            <AttributeForm
              :formData.sync="entry"
              :editing="true"
              :is-truck="entry.is_truck"
              @submit="editEntry"
            ></AttributeForm>
          </template>
        </Panel>

        <template v-for="box in entry.boxes">
          <Panel>
            箱子 {{ box.boxId }} Tracking Number:
            <b>{{ box.trackingNumber }}</b>
            {{ $t('状态') }}:
            <b>{{ $t(box.state) }}</b>
            <div slot="content">
              <BoxItemTable :items="box.items"></BoxItemTable>
            </div>
          </Panel>
        </template>

        <template v-for="order in entry.orders">
          <Panel>
            订单 {{ order.orderId }}
            <table class="table" slot="content">
              <thead>
                <tr>
                  <th>客户ID</th>
                  <th>参考号</th>
                  <th>运输方式</th>
                  <th>创建时间</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>{{ order.user_id }}</td>
                  <td>{{ order.ref_no }}</td>
                  <td>{{ order.shipping_channel_key }}</td>
                  <td>{{ order.created_at }}</td>
                </tr>
              </tbody>
            </table>
          </Panel>
        </template>
      </Collapse>
    </template>

    <template v-else>
      <Loading></Loading>
    </template>
  </div>
</template>

<script>
import BoxItemTable from "./ReturnPlanEntryBoxItemsTable";
import AttributeForm from "./ReturnPlanEntryAttributeForm";
import Loading from "./Loading";
export default {
  props: ["id", "loadingPath"],
  data: () => {
    return {
      entry: null,
      open: "1base-information"
    };
  },
  methods: {
    showPutAwayModal(id) {},
    pathOfEntry(id) {
      return this.loadingPath.replace("itemId", id);
    },
    loadingData() {
      this.$http
        .get(this.pathOfEntry(this.id))
        .then(response => {
          response.json().then(data => {
            this.entry = data;
          });
        })
        .catch(err => {});
    },
    editEntry() {
      const data = this.entry;
      this.$http
        .patch(this.pathOfEntry(this.id), { data })
        .then(response => {
          this.$Modal.success({
            title: "修改成功",
            content: "成功修改入库单",
            okText: "确认"
          });
        })
        .catch(err => {});
    }
  },
  created: function() {
    this.loadingData();
  },
  components: {
    BoxItemTable,
    AttributeForm,
    Loading
  }
};
</script>
