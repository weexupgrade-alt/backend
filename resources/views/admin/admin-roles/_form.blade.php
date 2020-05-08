@if(Route::currentRouteName() == "admin.admin-roles.create")
<admin-role-form
    :warehouses='{!! json_encode(\App\Warehouse::all()->toArray()) !!}'
    :permissions='{!! json_encode(\App\Permission::admin_permissions()) !!}'
    save-url='{{ route('admin.admin-roles.store') }}'
></admin-role-form>
@else
<admin-role-form
    :warehouses='{!! json_encode(\App\Warehouse::all()->toArray()) !!}'
    :permissions='{!! json_encode(\App\Permission::admin_permissions()) !!}'
    :role='{!! json_encode($resource); !!}'
    save-url='{{ route('admin.admin-roles.update',  $resource) }}'
></admin-role-form>
@endif