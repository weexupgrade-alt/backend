<template>
  <el-upload
    class="image-uploader"
    drag
    :data="formData"
    :on-success="handleSuccess"
    :before-upload="beforeUpload"
    action="https://up-z2.qbox.me"
  >
    <i class="el-icon-upload"></i>
    <div class="el-upload__text">
      将文件拖到此处，或
      <em>点击上传</em>
    </div>
    <div class="el-upload__tip" slot="tip">
      <template v-if="fileUrl">
        <a :href="fileUrl" target="_blank">查看已上传文件</a>
      </template>
    </div>
  </el-upload>
</template>

<script>
export default {
  props: ["initFileUrl", "resourceId"],
  data: function() {
    return {
      fileUrl: this.initFileUrl,
      fileId: this.resourceId,
      formData: {
        token: window.Laravel.qiniuToken
      }
    };
  },
  methods: {
    beforeUpload(file) {
      const isLt500K = file.size / 1024 < 500;

      if (!isLt500K) {
        this.$message.error("上传文件大小不能超过 500K，请重新选择文件");
      }
      return isLt500K;
    },

    handleSuccess(response) {
      this.fileUrl = `http://${response.link}`;
      this.$emit("file-change", this.fileUrl, this.fileId);
    }
  }
};
</script>

<style lang="less">
.image-uploader {
  .el-upload__input {
    display: none;
  }
}
</style>
