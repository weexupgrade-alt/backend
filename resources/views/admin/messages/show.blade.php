@component('components.box', ['title' => '查看消息'])
    {{ \App\Helper::showMessage($message['data']['content']) }}
@endcomponent