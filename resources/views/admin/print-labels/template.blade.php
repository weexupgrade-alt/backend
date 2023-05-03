

<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0">
@if (isset($error) && $error != '')

{{$error}} <span id="countdown">5</span>秒后自动刷新...
<script>
    var countdown = 5;
    var timer = setInterval(function() {
        countdown--;
        document.getElementById("countdown").innerHTML = countdown;
        if (countdown <= 0) {
            clearInterval(timer);
            window.location.reload();
        }
    }, 1000);
</script>
@else
@if ($task && $task->status == \App\BackendTask::STATUS_ENDED)
    @if ($task->succeed_num > 0)
    <div>
        @yield('content')
        
        <p>已成功生成{{$task->succeed_num}}个标签</p>
        <p><a href="{{$task->params['result']['pdf']['oss']}}">点击下载</a></p>
        <p>如本次生成结果异常</p>
        <p>可以尝试 <a href="{{Request::getRequestUri()}}&retry={{$task->id}}">强制重试</a>
        或 <a href="{{Request::getRequestUri()}}&version=old">使用旧版</a></p>
    </div>
    @else
    <div>
        <p>批量生成标签失败，请复制本页信息反馈技术部门分析原因.</p>
        <p>也可选择 <a href="{{Request::getRequestUri()}}&retry={{$task->id}}">强制重试</a>
        或 <a href="{{Request::getRequestUri()}}&version=old">使用旧版</a></p>
        <p>任务ID: {{$task->params['taskHash']}}</p>
        <p>进度{{$task->params['progress']['result']}}%</p>
        @if (isset($task->params['error']))
        <p>错误信息</p>
        <pre>{{(print_r($task->params['error']))}}</pre>
        @endif
    </div>
    @endif
@else
    <div>
        <p>正在生成标签，请不要关闭本页面，<span id="countdown">5</span>秒后自动刷新...</p>
        @if ($task && isset($task->params['progress']))
        <p>任务ID: {{$task->params['taskHash']}}</p>
        <p>进度{{$task->params['progress']['result']}}%</p>
        @else
        <p>如果长时间没有显示进度，请反馈给技术人员，也可以尝试 <a href="{{Request::getRequestUri()}}&version=old">使用旧版</a>
        </p>
        @endif
    </div>
    <script>
        var countdown = 5;
        var timer = setInterval(function() {
            countdown--;
            document.getElementById("countdown").innerHTML = countdown;
            if (countdown <= 0) {
                clearInterval(timer);
                window.location.reload();
            }
        }, 1000);
    </script>
@endif
@endif