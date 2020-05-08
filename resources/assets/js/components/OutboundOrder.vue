<template>
  <div class="outbound-order-container">
    <Card>
      <p slot="title">标题</p>
    </Card>

    <Card>
      <p slot="title">标题2</p>
    </Card>
  </div>
</template>

<style>
</style>

<script>
export default {
  props: {
    order: {
      required: true,
      type: Object
    }
  }
};
</script>
