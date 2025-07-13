<?php

namespace App\Console\Commands\Sys\Check;

use App\Exceptions\LogicException;
use App\User;
use Database\Seeders\UsersERPNamesSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

// @codingStandardsIgnoreStart
class CheckUsersERPNames extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'check:users-erp-names';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查用户的 erp_names 字段是符合预期，并且检查映射是否符合预期';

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
     */
    public function handle()
    {
        // 获取当前所属环境
        $env = App::environment();

        // 获取当前环境中使用的 ERP 与用户 ID 映射关系
        try {
            $userERPList = UsersERPNamesSeeder::userERPList($env);
        } catch (LogicException $e) {
            $this->error("获取用户 ERP 映射关系失败: " . $e->getMessage());
            return false;
        }

        // 查询该用户
        $users = User::query()->whereIn('id', array_keys($userERPList))->get();
        $users->each(function (User $user) use ($userERPList) {
            // 检查 数据
            if ($user->erp_names !== $userERPList[$user->id]) {
                $this->error("用户 {$user->id} 的 erp_names 字段不符合预期，请检查");
            }
            // 检查 User->isUserERP 方法符合预期
            foreach ($userERPList[$user->id] as $erpName) {
                if (!$user->isUserERP($user->id, $erpName)) {
                    $this->error("用户 {$user->id} 的 erp_names 字段不符合预期，请检查: 错误的 ERP" . $erpName . "  ，erp_names 的值为:" . json_encode($userERPList[$user->id]));
                }
            }
        });
        $this->info('检查完成');
        return true;
    }
}
// @codingStandardsIgnoreEnd
