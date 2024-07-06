<?php

namespace App\Console\Commands\Ones;

use App\AdminUser;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Arr;

/**
 * CorrectIndexAfterHostPermissionsToNewType
 * @package App\Console\Commands\Ones
 */
class UpdateHostAdminUsertPermissionsIndex extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:update-host-admin-user-permissions-index {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '更新 HOST 端管理员自定义权限索引';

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

        $save = (int)$this->option('save');
        if (1 == $save) {
            $this->handelMsg('save data');
        } else {
            $this->handelMsg('dont save');
        }

        ini_set('memory_limit', '4G');
        $this->handelMsg('start correct');

        try {
            $this->handelMsg('start correct index after adminUsers permissions to new table');

            // 查询所有管理员
            $adminUsers = AdminUser::query()->get();

            // 查询权限配置
            $adminPermissions = config('admin_permissions');

            // 设置进度条
            $this->handelMsg('has ' . count($adminUsers) . ' adminUsers');
            $progressBar = $this->output->createProgressBar(count($adminUsers));
            $progressBar->start();
            $correctedCount = 0;
            foreach ($adminUsers as $adminUser) {
                // 按仓库分组获取当前管理员新版权限
                $warehouses = $adminUser->admin_user_permissions;
                $this->handelMsg('start correct-adminUserId:' . $adminUser->id);

                // 按仓库进行修正
                foreach ($warehouses as $warehouseId => $groups) {
                    $this->handelMsg('start correct-warehouse:' . $warehouseId);

                    // 按权限一级节点进行修正
                    foreach ($groups as $group) {
                        $this->handelMsg('start correct level 1-groupKey:' . $group->group);

                        // 获取一级节点的权限配置
                        $leve1AdminPermissions = Arr::first($adminPermissions, function ($value) use ($group) {
                            return $group->group == ($value['key'] ?? null);
                        });

                        // 从权限配置未查到对应的一级权限组
                        if (!$leve1AdminPermissions) {
                            $this->handelMsg('not found level 1-group');
                            continue;
                        }

                        // 按权限二级节点进行修正
                        foreach ($group->children as $gruopLevel2) {
                            $this->handelMsg('start correct level 2-permissionsStrKey:' . $gruopLevel2->permission);

                            // 将二级权限节点下属权限条目拼装成字符串（还原成和权限配置一样的字符串方便匹配）
                            $permissionsStr = implode(',', $gruopLevel2->children->pluck('permission')->toArray() ?? []);
                            $this->handelMsg('level 2-permissions:' . $permissionsStr);

                            // 获取二级节点权限配置的索引下标
                            $leve2Index = null;
                            Arr::first($leve1AdminPermissions['children'], function ($value, $key) use (&$leve2Index, $permissionsStr) {
                                // 二级节点权限配置拼装成字符串方便匹配
                                $valuesStr = implode(',', $value['values']);
                                if ($permissionsStr == $valuesStr) {
                                    $leve2Index = $value['key'];
                                    return true;
                                }
                            });

                            // 从权限配置中未查找到原始的索引下标
                            if (null === $leve2Index) {
                                $this->handelMsg('not found level 2-index');
                                continue;
                            }

                            // 索引不匹配则进行修正
                            if ($gruopLevel2->permission != $leve2Index) {
                                $this->handelMsg('corrected level 2-index-from-' . $gruopLevel2->permission . '-to-' . $leve2Index);
                                $gruopLevel2->permission = $leve2Index;
                                if ($save) {
                                    $gruopLevel2->save();
                                }
                                $correctedCount++;
                            }
                        }
                    }
                }
                $progressBar->advance();
            }

            $progressBar->finish();
            $this->handelMsg(PHP_EOL . 'correct adminUsers index after permissions to new table complete');
            $this->handelMsg(PHP_EOL . 'correctedCount:' . $correctedCount);
        } catch (\Exception $exception) {
            $this->error($exception->getMessage());
            $this->error($exception->getTraceAsString());
            throw $exception;
        }
    }

    private function handelMsg(string $msg)
    {
        $this->info(PHP_EOL . $msg);
        Helper::WriteLog('update-host-admin-user-permissions-index', $msg);
    }
}
