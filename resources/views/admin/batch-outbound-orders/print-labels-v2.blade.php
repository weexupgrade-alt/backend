@extends('admin.print-labels.template')
@section('content')
@if ($task && isset($task->params['ids']))
<div>
    <p><strong>批量标签生成成功</strong></p>
    <p>已选择分拣批次</p>
    @foreach($task->params['ids'] as $id)
    <p>{{$id}}</p>
    @endforeach
</div>
@endif
@endsection