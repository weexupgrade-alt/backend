<?php

/*
 * @Author: wangdeer admin@toomore.us
 * @Date: 2023-05-25 12:29:22
 * @Description: 转换角色权限到新的鉴权模式
 */

namespace App\Console\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\AdminUser;
use App\Helper;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;
use Lauthz\Facades\Enforcer;
use Lauthz\Models\Rule;

/**
 * ConvertHostPermissionsToNewType
 * @package App\Console\Commands\Ones
 */
class ConvertHostPermissionsToNewType extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:convert-host-permissions-to-new-type';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '转换 Host 权限配置为新的类型';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        ini_set('memory_limit', '4G');
        $this->handelMsg('start convert');

        try {
            DB::beginTransaction();
            $this->handelMsg('start convert roles permissions to new table');

            // 转换角色 permissions 到新表
            AdminRolePermission::query()->truncate();
            $roles = AdminRole::query()->get();

            // 设置进度条
            $this->handelMsg('has ' . count($roles) . ' roles');
            $progressBar = $this->output->createProgressBar(count($roles));
            $progressBar->start();
            foreach ($roles as $role) {
                $wareHouses = Warehouse::query()->whereIn('code', \array_keys($role->permissions))->get();
                $this->handelMsg('roleId:' . $role->id);
                foreach ($wareHouses as $wareHouse) {
                    $this->handelMsg('warehouse:' . $wareHouse->id);
                    $groups = $role->permissions[$wareHouse->code];
                    foreach ($groups as $groupKey => $group) {
                        $this->handelMsg('groupKey:' . $groupKey);
                        $groupPermission = AdminRolePermission::create([
                            'role_id'       => $role->id,
                            'warehouse_id'  => $wareHouse->id,
                            'group'         => $groupKey,
                            'permission'    => $groupKey,
                            'ismenu'        => true,
                        ]);
                        foreach ($group as $permissionsStrKey => $permissionsStr) {
                            $this->handelMsg('permissionsStrKey:' . $permissionsStrKey);
                            $subGroupPermission = AdminRolePermission::create(
                                [
                                    'role_id'       => $role->id,
                                    'warehouse_id'  => $wareHouse->id,
                                    'group'         => $groupKey,
                                    'permission'    => $permissionsStrKey,
                                    'ismenu'        => true
                                ],
                                $groupPermission
                            );
                            $permissions = \explode(',', $permissionsStr);
                            foreach ($permissions as $permission) {
                                $this->handelMsg('permission:' . $permission);
                                AdminRolePermission::create(
                                    [
                                        'role_id'           => $role->id,
                                        'warehouse_id'      => $wareHouse->id,
                                        'group'             => $groupKey,
                                        'permission'        => $permission,
                                        'admin_attributes'  => 'r.admin_rule.password_verify == 1'
                                    ],
                                    $subGroupPermission
                                );
                            }
                        }
                    }
                }
                $progressBar->advance();
            }

            $progressBar->finish();
            $this->handelMsg(PHP_EOL . 'convert roles permissions to new table complete');

            // 插入权限策略
            Rule::query()->truncate();
            $roles = AdminRole::query()->get();

            $insertRulesprogressBar = $this->output->createProgressBar(count($roles));
            $insertRulesprogressBar->start();
            foreach ($roles as $role) {
                $this->handelMsg('insert rule for role:'  . $role->id);
                $adminUsers = AdminUser::query()->where('role_id', $role->id)->get();
                foreach ($adminUsers as $adminUser) {
                    $this->handelMsg('insert role to user:' . $adminUser->id . '-' . $adminUser->username);
                    Enforcer::addRoleForUser((string)$adminUser->id, 'r_' . $role->id);
                }

                AdminRolePermission::query()->where('ismenu', false)->chunk(100, function ($adminRolePermissions) {
                    foreach ($adminRolePermissions as $permission) {
                        $this->handelMsg('insert rule:'  . $permission->id . '-' . $permission->permission);
                        Enforcer::addPermissionForUser(
                            'r_' . $permission->role_id,
                            $permission->warehouse_id,
                            $permission->permission,
                            $permission->admin_attributes,
                            $permission->effect
                        );
                    }
                });
                $insertRulesprogressBar->advance();
            }
            $insertRulesprogressBar->finish();
            $this->handelMsg('insert rules complete');

            DB::commit();
        } catch (\Exception $exception) {
            DB::rollBack();
            $this->error($exception->getMessage());
            $this->error($exception->getTraceAsString());
            throw $exception;
        }
    }

    private function handelMsg(string $msg)
    {
        $this->info(PHP_EOL . $msg);
        Helper::WriteLog('convert-host-permissions-to-new-type', $msg);
    }
}
