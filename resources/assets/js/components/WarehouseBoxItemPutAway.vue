<template>
  <div>
    <Modal :value="showDetail" title="上架商品" @on-ok="submit" @on-cancel="close" @input="input">
      <template v-if="item">
        <table class="table table-bordered">
          <tbody>
            <tr>
              <td class="align-right">商品总数</td>
              <td>{{ item.count }}</td>
            </tr>
            <tr>
              <td class="align-right">长</td>
              <td>
                <Input v-model="adjustLength" />
              </td>
            </tr>
            <tr>
              <td class="align-right">宽</td>
              <td>
                <Input v-model="adjustWidth" />
              </td>
            </tr>
            <tr>
              <td class="align-right">高</td>
              <td>
                <Input v-model="adjustHeight" />
              </td>
            </tr>
            <tr>
              <td class="align-right">重量</td>
              <td>
                <Input v-model="adjustWeight" />
              </td>
            </tr>
            <tr>
              <td class="align-right">本次上架数量</td>
              <td>
                <Input v-model="mount_count" />
              </td>
            </tr>
          </tbody>
        </table>
      </template>
      <template v-else>
        <Loading></Loading>
      </template>
    </Modal>
  </div>
</template>

<script>
import Loading from "./Loading";

export default {
  props: ["id", "putAwayGetUrl"],
  data: () => {
    return {
      container_id: null,
      item: null,
      mount_count: null,
      showDetail: true,
      adjustLength: null,
      adjustWidth: null,
      adjustHeight: null,
      adjustWeight: null
    };
  },
  created: function() {
    this.getItem();
  },
  methods: {
    input(val) {
      this.showDetail = val;
    },
    close() {
      this.$emit("close");
    },
    submit() {
      const that = this;
      this.$Modal.confirm({
        title: "确定上架商品",
        content: `条码为 <b>${this.item.commodity.barCode}</b> 上架数量：<b>${this.mount_count}</b>`,
        onCancel: () => {
          this.showDetail = true;
        },
        loading: true,
        onOk: function() {
          that.submitToServer();
        }
      });
    },
    submitToServer() {
      this.$http
        .patch(this.getUrl(), {
          mount_count: this.mount_count,
          container_id: this.container_id,
          adjust_params: {
            height: this.adjustHeight,
            width: this.adjustWidth,
            length: this.adjustLength,
            weight: this.adjustWeight
          }
        })
        .then(response => {
          response.json().then(json => {
            let res = "";
            $.each(json, (k, v) => {
              let area_name = null;
              if (k == "rack") {
                area_name = "流通区";
              } else if (k == "stack") {
                area_name = "密集区";
              }

              if (v.container_id) {
                res += `${area_name}上架数量：${v.fitting_count}，上架位置：${v.container_id}\n`;
              }
            });
            this.close();
            this.$Modal.remove();
            // bug of iview
            setTimeout(() => {
              this.$Modal.success({
                title: "上架成功",
                content: res,
                loading: false,
                onOk: function() {
                  window.location.reload();
                }
              });
            }, 300);
          });
        })
        .catch(err => {
          this.$Modal.remove();
          setTimeout(() => {
            this.$Modal.error({
              title: "上架失败",
              content: err.body,
              onOk: () => {
                this.showDetail = true;
                this.getItem();
              }
            });
          }, 300);
        });
    },
    getUrl() {
      return this.putAwayGetUrl.replace("id", this.id);
    },
    getItem() {
      this.item = null;
      this.$http
        .get(this.getUrl())
        .then(response => {
          response.json().then(json => {
            this.container_id = json.containerId;
            this.item = json.item;
            this.mount_count = json.item.count - json.item.mounted_count;
            this.adjustHeight = json.item.commodity.height;
            this.adjustWeight = json.item.commodity.weight;

            this.adjustLength = json.item.commodity.length;

            this.adjustWidth = json.item.commodity.width;
          });
        })
        .catch(err => {});
    }
  },
  components: {
    Loading
  }
};
</script>
