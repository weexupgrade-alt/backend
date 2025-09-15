<?php

namespace App\Console\Commands\Ones\Release\Acl;

use App\AdminRole;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class AssignMenuesToRoles extends Command
{
    use ConfirmableTrait;

    protected $signature = 'one:release:acl:assign-menues-to-roles';
    protected $description = 'Assign menues to roles';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $menuData = config('admin_menues');
        $menuKeys = [];

        foreach ($menuData as $menu) {
            // 仅处理包含 children 的菜单项
            if (isset($menu['key'], $menu['children']) && is_array($menu['children'])) {
                $childKeys = array_column($menu['children'], 'key');
                $menuKeys[$menu['key']] = $childKeys;
            }
        }

        // 查询所有角色
        $roles = AdminRole::query()->get();

        /** @var AdminRole $role */
        foreach ($roles as $role) {
            $this->info('Assign menues to role: ' . $role->name);
            $role->menu_keys = $menuKeys;
            $role->save();
        }

        $this->info('Menues assigned to roles successfully!');
    }
}
