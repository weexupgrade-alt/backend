<template>
<div class="message-box-container">
    <div class="message-box-icon" v-show="!expand">

    </div>
</div>
</template>

<script>
export default {
    props: {
        userId: {
            type: String,
            required: true,
        },
    },
    data: function() {
        return {
            expand: false,
            loading: false,
        }
    },
    methods: {

    }
}
</script>

<style lang="scss" scoped>
    .message-box-container {
        .message-box-icon {
            position: fixed;
            right: 1%;
            bottom: 1%;
        }
    }
</style>