
@if ($task && $task->status == \App\BackendTask::STATUS_ENDED)
    @if ($task->succeed_num > 0)
        <div >
            <div>
                <p>已选择分拣批次</p>
                @foreach($task->params['ids'] as $id)
                    <p>{{$id}}</p>
                @endforeach
            </div>
            <p>已成功生成{{$task->succeed_num}}个标签</p>
            <p><a href="{{$task->params['result']['pdf']['oss']}}">点击下载</a></p>
        </div>
    @else
        <div >
            <p>生成标签失败</p>
        </div>
    @endif
@else
    <div >
        <p>正在生成标签，请不要关闭本页面，<span id="countdown" >10</span>秒后自动刷新...</p>
    </div>
    <script>
        
        var countdown = 10;
        var timer = setInterval(function () {
            countdown--;
            document.getElementById("countdown").innerHTML = countdown;
            if (countdown <= 0) {
                clearInterval(timer);
                //刷新页面
                window.location.reload();
            }
        }, 1000);
    </script>
@endif