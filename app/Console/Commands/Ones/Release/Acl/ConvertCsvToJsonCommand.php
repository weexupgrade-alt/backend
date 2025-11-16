<?php

namespace App\Console\Commands\Ones\Release\Acl;

use App\AdminRole;
use App\Warehouse;
use Illuminate\Console\Command;
use League\Csv\Reader;
use Illuminate\Support\Facades\File;

// @codingStandardsIgnoreStart
class ConvertCsvToJsonCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:release:acl:convert-csv-to-json {--input=roleMenusAssign.csv : 输入的CSV文件路径} {--output=roleMenusAssign.json : 输出的JSON文件路径}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '将角色菜单分配CSV文件转换为JSON格式';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $inputPath = $this->option('input');
        $outputPath = $this->option('output');

        // 检查输入文件是否存在
        if (!File::exists($inputPath)) {
            $this->error("输入文件不存在: {$inputPath}");
            return 1;
        }

        $this->info("开始转换CSV文件: {$inputPath}");

        // 读取CSV文件
        $csv = Reader::createFromPath($inputPath, 'r');
        $csv->setHeaderOffset(0); // 设置表头行

        $records = $csv->getRecords();
        $header = $csv->getHeader();

        // 解析角色和仓库信息
        $roleWarehouseColumns = array_slice($header, 2); // 跳过"一级菜单"和"二级菜单"列
        $roleWarehouseMap = [];

        foreach ($roleWarehouseColumns as $column) {
            [$role, $warehouse] = explode(':', $column);
            if (!isset($roleWarehouseMap[$role])) {
                $roleWarehouseMap[$role] = [];
            }
            $roleWarehouseMap[$role][] = $warehouse;
        }

        // 读取角色
        $roles = AdminRole::query()->get()->pluck('id', 'name')->toArray();

        // 读取仓库
        $warehouses = Warehouse::query()->get()->pluck('id', 'code')->toArray();

        // 初始化结果数组
        $result = [];

        // 计算记录总数（使用临时数组）
        $tempRecords = iterator_to_array($records, false);
        $totalRecords = count($tempRecords);

        $progressBar = $this->output->createProgressBar($totalRecords);
        $progressBar->start();

        // 遍历CSV记录
        foreach ($tempRecords as $record) {
            $firstLevelMenu = $record['一级菜单'];
            $secondLevelMenu = $record['二级菜单'];

            // 提取菜单key（通过/分割，取/后面的值）
            $firstLevelKey = explode('/', $firstLevelMenu)[1] ?? '';
            $secondLevelKey = explode('/', $secondLevelMenu)[1] ?? '';

            // 遍历每个角色和仓库的权限配置
            foreach ($roleWarehouseColumns as $column) {
                [$role, $warehouse] = explode(':', $column);
                $permission = $record[$column];

                // 只处理有权限的记录（√）
                if ($permission === '√') {
                    // 构建角色ID
                    $roleId = $roles[$role] ?? $role;
                    $warehouseId = $warehouses[$warehouse] ?? $warehouse;

                    // 确保角色和仓库的数组存在
                    if (!isset($result[$roleId])) {
                        $result[$roleId] = [
                            'role_id' => $roleId,
                            'warehouse_menu_keys' => [],
                        ];
                    }

                    // 添加仓库ID
                    if (!isset($result[$roleId]['warehouse_menu_keys'][$warehouseId])) {
                        $result[$roleId]['warehouse_menu_keys'][$warehouseId] = [
                            'warehouse_id' => $warehouseId,
                            'menu_keys' => [],
                        ];
                    }

                    // 添加仓库一级菜单key
                    if (!isset($result[$roleId]['warehouse_menu_keys'][$warehouseId]['menu_keys'][$firstLevelKey])) {
                        $result[$roleId]['warehouse_menu_keys'][$warehouseId]['menu_keys'][$firstLevelKey] = [];
                    }

                    // 添加二级菜单
                    if (!in_array($secondLevelKey, $result[$roleId]['warehouse_menu_keys'][$warehouseId]['menu_keys'][$firstLevelKey])) {
                        $result[$roleId]['warehouse_menu_keys'][$warehouseId]['menu_keys'][$firstLevelKey][] = $secondLevelKey;
                    }
                }
            }
            $progressBar->advance();
        }

        $progressBar->finish();
        $this->line('');

        // 转换为数组
        $resultArray = array_values($result);

        // 将 warehouse_menu_keys 转换为数组
        $resultOutput = [];
        foreach ($resultArray as $role) {
            $role['warehouse_menu_keys'] = array_values($role['warehouse_menu_keys']);
            $resultOutput[] = $role;
        }

        // 写入JSON文件
        File::put($outputPath, json_encode($resultOutput, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $this->info("转换完成！JSON文件已保存到: {$outputPath}");
        $this->info("共处理了 " . count($resultOutput) . " 个角色的权限配置");

        return 0;
    }
}
// @codingStandardsIgnoreEnd
