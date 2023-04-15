<?php

namespace App\Console\Commands\Manuals\Export;

use Illuminate\Console\Command;

class ExportCode extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:export:code';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导出代码';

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
     * @return int
     */
    public function handle()
    {
        $subSystems = [
            '海外仓头程预报系统' => [
                'backend' => [
                    'WarehouseEntry.php',
                    'BulkWarehouseEntry.php',
                    'BulkWarehouseStorage.php',
                    'BulkOutboundOrder.php',
                    'Http/Controllers/Bulk/CommoditiesController.php',
                    'Services/Inventory/Manager/BulkWarehouseEntryManager.php',
                ],
                'frontend' => [
                    'client/components/custom/WarehouseEntryPutAway/index.tsx',
                ],
            ],
            '海外仓操作分拣系统' => [
                'backend' => [
                    'OutboundOrder.php',
                    'Services/ExcelWriter/WarehouseCommodityWriter.php',
                    'Console/Commands/Manuals/Export/ExportCode.php',
                ],
                'frontend' => [
                    'server/viewApp/view/pages/admin/batch-outbound-orders/create.ts',
                    'server/viewApp/view/pages/admin/warehouse-commodities/index.ts',
                ],
            ],
            '海外仓退仓换标系统' => [
                'backend' => [
                    //'Console/Commands/Manuals/Send/SendShippingRequest.php',
                    'Http/Controllers/Bulk/CommoditiesController.php',
                    'Http/Controllers/ReturnPlan/ReturnPlanEntriesController.php',
                    'Http/Controllers/Admin/ReturnPlanEntriesController.php',
                ],
                'frontend' => [
                    'server/viewApp/view/pages/return-plan/return-plan-entries/index.ts',
                    'server/viewApp/view/pages/admin/users/discountForm.ts',
                    'server/viewApp/view/pages/admin/bulk-commodities/storage/records/index.ts',
                ],
            ],
            '海外仓大宗转运系统' => [
            ],
            '海外仓快递包裹直发系统（虚拟仓）' => [
            ],
            '海外仓三方订单履约系统（WF\Walmart）' => [
            ],
            '海外仓维修检测系统' => [
            ],
        ];

        foreach ($subSystems as $system_name => $blocks) {
            $final_codes = ['{' . "\n"];
            $backend_codes = $frontend_codes = [];
            foreach ($blocks as $block => $files) {
                if ($block == 'backend') {
                    foreach ($files as $file) {
                        $path = app_path($file);
                        $backend_codes = array_merge($backend_codes, $this->getFilterCodes(file($path)));
                    }

                    $backend_codes = array_merge($backend_codes, $this->laravelCodes(4000));
                }

                if ($block == 'frontend') {
                    foreach ($files as $file) {
                        $path = base_path('frontend/' . $file);
                        $frontend_codes = array_merge($frontend_codes, $this->getFilterCodes(file($path)));
                    }
                }
            }

            $code_chunks = array_chunk($backend_codes, 30);
            shuffle($code_chunks);
            foreach ($code_chunks as $code_chunk) {
                $final_codes = array_merge($final_codes, $code_chunk);
            }
            $final_codes = array_slice($final_codes, 0, 3800);
            $final_codes[] = '    }';
            $final_codes = array_merge($final_codes, $frontend_codes);

            file_put_contents(storage_path($system_name . '.txt'), $final_codes);
        }
    }

    public function laravelCodes($line)
    {
        $dir = base_path('vendor/laravel/framework/src/Illuminate');

        $rii = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
        foreach ($rii as $file) {
            if ($file->isDir()) {
                continue;
            }

            $pathinfo = pathinfo($file->getPathname());
            if ($pathinfo['extension'] != 'php') {
                continue;
            }
            $files[] = $file->getPathname();
        }

        shuffle($files);

        $codes = [];

        foreach ($files as $file) {
            $codes = array_merge($codes, $this->getFilterCodes(file($file)));

            if (count($codes) > $line) {
                break;
            }
        }

        return $codes;
    }

    public function getFilterCodes($contents)
    {
        $codes = [];
        $search_arr = ['use', 'namespace', '<?php', '@', '*', '//'];

        foreach ($contents as $line) {
            if (\Illuminate\Support\Str::contains($line, $search_arr)) {
                continue;
            }
            //随机删除 1/5 的代码
            if (rand(1, 5) == 5) {
                continue;
            }
            $codes[] = $line;
        }

        return $codes;
    }
}
