<template>
  <div class="row">
    <div class="col-sm-offset-2 col-sm-4">
      <h5>1. {{ $t('app.download-the-template-and-fill-in-the-form') }}</h5>
      <a
        target="_blank"
        :href="this.templateUrl"
        class="ant-btn ant-btn-primary"
      >{{ $t('app.download-the-template') }}</a>
      <h5 style="margin-top:10px;">2. {{ $t('app.upload-filled-form') }}</h5>
      <input
        type="file"
        ref="file"
        name="file"
        accept=".csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel"
      />
      <button
        class="ant-btn ant-btn-primary"
        style="margin-top: 10px;"
        :disabled="uploading"
        @click="upload"
      >
        <template v-if="uploading">{{ $t('app.uploading') }}</template>
        <template v-else>{{ $t('app.upload-the-form') }}</template>
      </button>
    </div>
  </div>
</template>

<script>
export default {
  props: {
    uploadUrl: {
      type: String,
      required: true
    },
    templateUrl: {
      type: String,
      required: true
    },
    successRedirect: {
      type: String,
      required: true
    }
  },
  data: function() {
    return {
      uploading: false,
      file: ""
    };
  },
  methods: {
    upload: function() {
      let files = this.$refs.file.files;
      if (files.length === 0) {
        alert("请先选择要上传的文件");
        return;
      }
      let file = files[0];
      let formData = new FormData();
      formData.append("file", file);
      this.uploading = true;

      let that = this;
      this.$http
        .post(this.uploadUrl, formData)
        .then(function(response) {
          response.json().then(function(json) {
            alert("导入成功");
            window.location.href = that.successRedirect;
          });
        })
        .catch(function(error) {
          error.json().then(json => {
            const message = json.message;
            alert(message);
          });
          that.uploading = false;
        });
    }
  }
};
</script>

<style>
</style>