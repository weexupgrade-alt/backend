{{ csrf_field() }}

<?php
    $roles = \App\UserEmployeeRole::where('user_id', \Auth::user()->id)->get();
?>

@include('components.form-item', [
    'name' => 'role_id',
    'field' => '用户组',
    'collections' => $roles->map(function($item) {
        return [$item->id, $item->name];
    }),
    'value' => $resource->role_id ?? null
])

@include('components.form-item', [
    'name' => 'name',
    'field' => '姓名',
    'value' => $resource->name ?? null
])

@include('components.form-item', [
    'name' => 'username',
    'field' => '用户名',
    'value' => $resource->username ?? null
])

@include('components.form-item', [
    'name' => 'password',
    'field' => '密码',
    'type' => 'password',
])

@include('components.form-submit-button', [
    'position' => 'ant-col-sm-offset-7'
])