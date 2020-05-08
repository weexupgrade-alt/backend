<template>
  <Spin>
    <Icon type="load-c" size="18" class="demo-spin-icon-load"></Icon>
    <div>加载中</div>
  </Spin>
</template>

<style lang='less' scoped>
@keyframes ani-demo-spin {
  from {
    transform: rotate(0deg);
  }
  50% {
    transform: rotate(180deg);
  }
  to {
    transform: rotate(360deg);
  }
}
.demo-spin-icon-load {
  animation: ani-demo-spin 1s linear infinite;
}
</style>