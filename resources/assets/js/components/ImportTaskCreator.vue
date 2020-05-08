<template>
  <div
    v-loading.fullscreen.lock="loading"
    :element-loading-text="loadingText"
    element-loading-background="rgba(0, 0, 0, 0.8)"
  >
    <input
      class="ant-btn"
      type="file"
      ref="file"
      name="file"
      accept=".csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel"
    />

    <slot :params="params"></slot>

    <button
      class="ant-btn ant-btn-primary"
      style="margin-top: 10px;"
      :disabled="loading"
      @click="submit"
    >
      导入
    </button>
  </div>
</template>

<script>
export default {
  name: "ImportTaskCreator",
  props: {
    type: {
      type: String,
      required: true,
    },
  },
  data() {
    return {
      loading: false,
      loadingText: "正在处理，请等待",
      params: {},
      trackingTaskId: null,
      fetchInterval: null,
    };
  },
  methods: {
    submitUrl() {
      return "/admin/import-tasks";
    },

    submit() {
      let files = this.$refs.file.files;
      if (files.length === 0) {
        alert("请先选择要上传的文件");
        return;
      }
      let file = files[0];
      let formData = new FormData();
      formData.append("file", file);
      formData.append("type", this.type);
      formData.append("params", JSON.stringify(this.params));

      this.$http.post(this.submitUrl(), formData).then((res) => {
        this.startTrack(res.body.id);
      });
    },

    startTrack(taskId) {
      this.trackingTaskId = taskId;
      this.loading = true;
      this.fetchInterval = setInterval(() => {
        this.$http.get("/admin/import-tasks/" + taskId).then(({ body }) => {
          const { status, started_at, terminate_message, ended_at } = body;

          if (status === 2) {
            this.stopTrack();
            if (terminate_message !== "success") {
              this.$notify.error({
                title: "任务失败终止",
                message: terminate_message,
                duration: 0,
              });
            } else {
              this.$notify({
                title: "任务结束",
                message: "导入任务已处理完成",
                duration: 0,
                type: "success",
              });
            }
          }
        });
      }, 1000);
    },

    stopTrack() {
      this.trackingTaskId = null;
      this.loading = false;
      clearInterval(this.fetchInterval);
      this.fetchInterval = null;
    },
  },
};
</script>

<style scoped></style>
