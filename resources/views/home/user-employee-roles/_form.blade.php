{{ csrf_field() }}

<?php
$home_permissions = \App\Permission::home_permissions();
?>

<div class="form-group">
    <label for="name" class="col-sm-2 control-label">name：</label>
    <div class="col-sm-8">
        <input type="text" class="form-control" id="name" name="name" value="{{$resource->name ?? ''}}">
    </div>
</div>

@include('components.permission-selector', [
    'permissions' => $home_permissions,
    'permissions_selected' => $resource->permissions ?? []
])

@include('components.form-submit-button')