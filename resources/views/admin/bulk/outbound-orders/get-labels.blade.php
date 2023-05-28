
@extends('admin.print-labels.template')
@section('content')
@if ($task && isset($task->params['ids']))
<div>
    <p><strong>运单生成成功</strong></p>
    <p>订单ID：{{json_encode($task->params['ids'])}}</p>
</div>
@endif
@endsection
