@if ($namespace == 'tracking_expire')

    <?php
    $content = json_decode($item['content']);
    $type = $content->params->type;
    ?>
    @if($type != 1)
        <a data-method="DELETE" data-confirm="确认删除？"
           href="{{ route('admin.message.destroy-storage', ['type' => $type, 'planid' => $content->params->plan_id, 'id' => $item['id']]) }}"
           class="ivu-btn ivu-btn-primary ivu-btn-small">销毁</a>
    @endif
@else
    <button class="ivu-btn ivu-btn-primary ivu-btn-small pop-form"
            data-href="{{ route('admin.messages.show', ['id' => $item['id']]) }}">
        标记为已读
    </button>
@endif