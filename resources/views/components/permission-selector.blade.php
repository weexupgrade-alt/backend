<div class="form-group">
    <label class="col-sm-2 control-label"></label>
    <div class="col-sm-8">
        <div class="panel panel-default">
            <div class="panel-heading">权限</div>
            <div class="panel-body">
                @foreach($permissions as $permission_group)
                    <div class="panel panel-default">
                        <div class="panel-heading">{{ $permission_group['name'] }}</div>
                        <div class="panel-body">
                            @foreach($permission_group['children'] as $permission)
                                <div class="checkbox" style="float: left; margin-right: 20px; width: 150px;">
                                    <?php
                                        $permission_key = $permission_group['key'] . '.' . $permission['key'];
                                    ?>
                                    <label>
                                        <input name="permissions[]" type="checkbox" value="{{ $permission_key }}"
                                                @if(isset($permissions_selected) && in_array($permission_key, $permissions_selected))
                                                    checked
                                                @endif
                                        >{{ $permission['name'] }}
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
