<?php

namespace App\Console\Commands\SfExpress;

use App\Models\SfExpress\SfInboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfInboundOrdersService;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

// @codingStandardsIgnoreStart
class SfInboundOrderRepush extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sf:repush-inbound-order {ids* : sf入库单ID列表，多个ID用空格分隔}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '重新推送顺丰入库单到异步队列 (仅限大于200个SKU的订单)';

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
        $ids = $this->argument('ids');
        $this->info("开始处理重新推送顺丰入库单任务...");

        foreach ($ids as $id) {
            $this->info("正在处理入库单 ID: {$id}");
            
            $sfInboundOrder = SfInboundOrder::find($id);
            if (!$sfInboundOrder) {
                $this->error("入库单 ID: {$id} 不存在，跳过");
                continue;
            }

            // 检查是否已经生成了系统入库单
            if ($sfInboundOrder->inbound_order_id) {
                $this->warn("入库单 ID: {$id} 已经关联了系统入库单 (InboundOrderID: {$sfInboundOrder->inbound_order_id})，请确认是否需要重复推送本次跳过");
                continue;
            }

            try {
                DB::transaction(function () use ($sfInboundOrder) {
                    /** @var SfInboundOrdersService $service */
                    $service = SfService::getService(SfInboundOrder::class);
                    // 调用 storeInboundOrder 方法重新触发处理逻辑
                    // 该方法内部会检查 SKU 数量，如果 > 200 会推送到异步队列
                    $user = User::find($sfInboundOrder->user_id);
                    Auth::login($user);
                    // 设置顺丰的语言环境为英文
                    app()->setLocale('en_US');
                    $service->storeInboundOrder($sfInboundOrder);
                });
                $this->info("入库单 ID: {$id} 推送成功");
            } catch (Throwable $e) {
                $this->error("入库单 ID: {$id} 推送失败: " . $e->getMessage());
                // 打印堆栈以便调试
                $this->line($e->getTraceAsString());
            }
        }

        $this->info("所有任务处理完成");
        return 0;
    }
}
// @codingStandardsIgnoreEnd
