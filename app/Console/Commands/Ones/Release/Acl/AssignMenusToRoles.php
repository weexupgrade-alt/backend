<?php

namespace App\Console\Commands\Ones\Release\Acl;

use App\AdminRole;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class AssignMenusToRoles extends Command
{
    use ConfirmableTrait;

    protected $signature = 'one:release:acl:assign-menus-to-roles';
    protected $description = 'Assign menus to roles';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $filePath = $this->ask('Please entry file path');
        $filePath = base_path($filePath);

        if (!file_exists($filePath)) {
            $this->error('File not found!');
            return;
        }

        $content = file_get_contents($filePath);
        $rolesMenus = json_decode($content, true);

        foreach ($rolesMenus as $rolesMenu) {
            /** @var AdminRole $role */
            $role = AdminRole::query()->find($rolesMenu['role_id']);
            if (!$role) { /** @phpstan-ignore-line */
                $this->error("Role ID {$rolesMenu['role_id']} not found!");
                continue;
            }
            $role->syncWarehouseMenuKeys($rolesMenu['warehouse_menu_keys']);
            $this->info("Menus assigned to role {$role->id} successfully!");
        }

        $this->info('Menus assigned to roles successfully!');
    }
}
