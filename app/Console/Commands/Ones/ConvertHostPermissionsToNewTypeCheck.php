<?php

namespace App\Console\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\AdminUser;
use App\Helper;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Lauthz\Models\Rule;

/**
 * ConvertHostPermissionsToNewTypeCheck
 * @package App\Console\Commands\Ones
 */
class ConvertHostPermissionsToNewTypeCheck extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:convert-host-permissions-to-new-type-check';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '转换 Host 权限配置为新的类型-结果检查';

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
        $this->handelMsg('start check');

        try {
            $this->handelMsg('start check roles permissions to new table');

            // 查询所有角色
            $roles = AdminRole::query()->get();

            // 设置进度条
            $this->handelMsg('has ' . count($roles) . ' roles');
            $progressBar = $this->output->createProgressBar(count($roles));
            $progressBar->start();
            foreach ($roles as $role) {
                $wareHouses = Warehouse::query()->whereIn('code', \array_keys($role->permissions))->get();
                $this->handelMsg('开始检查-roleId:' . $role->id);
                $adminUsers = AdminUser::query()->where('role_id', $role->id)->get();
                foreach ($adminUsers as $adminUser) {
                    $this->handelMsg('开始检查管理员角色映射关系-adminUser:' . $adminUser->id . '');
                    if (
                        Rule::query()
                            ->where('ptype', 'g')
                            ->where('v0', $adminUser->id)
                            ->where('v1', 'r_' . $role->id)
                            ->exists()
                    ) {
                        $this->handelMsg('adminUser:' . $adminUser->id . '-角色关系映射成功');
                    } else {
                        $this->handelMsg('adminUser:' . $adminUser->id . '-角色关系映射失败');
                    }
                }

                foreach ($wareHouses as $wareHouse) {
                    $this->handelMsg('开始检查-warehouse:' . $wareHouse->id);
                    $groups = $role->permissions[$wareHouse->code];
                    foreach ($groups as $groupKey => $group) {
                        $this->handelMsg('开始检查一级节点-groupKey:' . $groupKey);
                        if (
                            AdminRolePermission::query()
                                ->where('role_id', $role->id)
                                ->where('warehouse_id', $wareHouse->id)
                                ->where('group', $groupKey)
                                ->where('permission', $groupKey)
                                ->where('ismenu', true)
                                ->exists()
                        ) {
                            $this->handelMsg('一级节点-groupKey:' . $groupKey . '-转换成功');
                        } else {
                            $this->handelMsg('一级节点-groupKey:' . $groupKey . '-转换失败');
                        }

                        foreach ($group as $permissionsStrKey => $permissionsStr) {
                            $this->handelMsg('开始检查二级节点-permissionsStrKey:' . $permissionsStrKey);
                            if (
                                AdminRolePermission::query()
                                ->where('role_id', $role->id)
                                ->where('warehouse_id', $wareHouse->id)
                                ->where('group', $groupKey)
                                ->where('permission', $permissionsStrKey)
                                ->where('ismenu', true)
                                ->exists()
                            ) {
                                $this->handelMsg('二级节点-permissionsStrKey:' . $permissionsStrKey . '-转换成功');
                            } else {
                                $this->handelMsg('二级节点-permissionsStrKey:' . $permissionsStrKey . '-转换失败');
                            }


                            $permissions = \explode(',', $permissionsStr);
                            foreach ($permissions as $permission) {
                                $this->handelMsg('开始检查权限条目-permission:' . $permission);
                                if (
                                    AdminRolePermission::query()
                                    ->where('role_id', $role->id)
                                    ->where('warehouse_id', $wareHouse->id)
                                    ->where('group', $groupKey)
                                    ->where('permission', $permission)
                                    ->where('admin_attributes', 'r.admin_rule.password_verify == 1')
                                    ->exists()
                                ) {
                                    $this->handelMsg('权限条目-permission:' . $permission . '-转换成功');
                                } else {
                                    $this->handelMsg('权限条目-permission:' . $permission . '-转换失败');
                                }
                                $this->handelMsg('开始检查权限策略-permission-rule:' . $permission);
                                if (
                                    Rule::query()
                                        ->where('ptype', 'p')
                                        ->where('v0', 'r_' . $role->id)
                                        ->where('v1', $wareHouse->id)
                                        ->where('v2', $permission)
                                        ->where('v3', 'r.admin_rule.password_verify == 1')
                                        ->where('v4', 'allow')
                                        ->exists()
                                ) {
                                    $this->handelMsg('权限策略-permission-rule:' . $permission . '-插入成功');
                                } else {
                                    $this->handelMsg('权限策略-permission-rule:' . $permission . '-插入失败');
                                }
                            }
                        }
                    }
                }
                $progressBar->advance();
            }

            $progressBar->finish();
            $this->handelMsg(PHP_EOL . 'convert roles permissions to new table check complete');
        } catch (\Exception $exception) {
            $this->error($exception->getMessage());
            $this->error($exception->getTraceAsString());
            throw $exception;
        }
    }

    private function handelMsg(string $msg)
    {
        $this->info(PHP_EOL . $msg);
        Helper::WriteLog('convert-host-permissions-to-new-type-check', $msg);
    }
}
