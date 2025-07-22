<?php

namespace App\Console\Commands\Ones;

use App\Audit;
use App\OutboundOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class RepairOutboundOrderERPOrderId extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:repair-outbound-Order-erp_order_id {--confirm=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '修复出库单 erp_order_id 因后台二次修改导致的覆盖为 null';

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
     * 这里是 217条 审计表 的 id 列表
     * 统计了所有 erp_order_id 从有值改为 null 的记录
     * 由于查询sql 时间太长，现在改为提前取出 id
     * 具体 sql 为：
     * SET statement_timeout = 0;
     *
     * SELECT id
     * FROM audits_2025
     * WHERE created_at >= '2025-04-01'
     * AND new_values::jsonb = '{"erp_name": null, "erp_order_id": null}'::jsonb
     * AND user_type IS NOT NULL;
     * 期望这个 sql 被 review 一下
     *
     * @var array
     */
    protected array $auditId = [
        121473312, 121473712, 121474047, 121522122, 104214442, 122249239, 114774664,
        114791256, 114793892, 114794201, 114794590, 114795160, 114795509, 114796177,
        114796678, 114796949, 114797266, 114797534, 114797707, 114798199, 114798339,
        114798924, 114799345, 114799848, 114800244, 125073319, 125135393, 125136621,
        125137804, 125146321, 125149030, 126064762, 126065801, 126067906, 126085716,
        126096585, 126652767, 126652983, 126995999, 127098571, 127098656, 127419740,
        127419831, 127423843, 127423896, 129307512, 129307600, 132872053, 134707286,
        134707589, 134707726, 134707805, 134707867, 135056933, 135065058, 135094487,
        135095155, 136088537, 136107185, 137334838, 138245862, 139315171, 139316109,
        141049779, 79825373, 116299655, 125163310, 125200220, 125203934, 125216190,
        125216735, 125217045, 125217478, 125218598, 125218943, 125219344, 125221062,
        125222065, 125222171, 125222404, 125222491, 127208458, 127208480, 127208541,
        127208578, 127209070, 127209797, 127211190, 127211240, 127211322, 127211360,
        127217105, 127538624, 129410595, 129410647, 129411692, 134562514, 134562809,
        134607397, 134607668, 135866014, 135866839, 135867792, 135869303, 137031477,
        137261427, 139899381, 139900141, 139901063, 139902137, 139951413, 139951551,
        140934587, 140939201, 140939383, 140993789, 140994068, 141962300, 142007564,
        142008300, 142009737, 142011258, 142011699, 142012784, 142013633, 142015226,
        142015927, 142017026, 142017838, 142018653, 142019171, 142019705, 142029886,
        142030343, 142030636, 142031445, 142032909, 121347984, 105479456, 105648371,
        116873780, 116873851, 116873872, 119552738, 123756458, 123756661, 123761638,
        124982661, 125854128, 125909497, 126108824, 126111346, 126111730, 126112452,
        126114299, 126127091, 126134161, 126135366, 126136686, 126144696, 126146238,
        126146276, 126146860, 126152598, 126154833, 126159362, 126999234, 129439610,
        129439655, 129476930, 129477320, 130188232, 130188281, 130188342, 130551102,
        134494857, 134495924, 134496404, 134497315, 138416750, 138417553, 139144234,
        139818516, 139884164, 140825788, 140826349, 140826913, 140827502, 140828082,
        140849377, 140849654, 140849969, 140850312, 140850909, 140852045, 140852592,
        140857497, 140857828, 140858138, 140858414, 140858688, 140858968, 140859467,
        140859668, 140861659, 140862015, 140862438, 140862760, 140862971, 140863003,
        140863112, 140863176, 140863263, 140863353, 120560674, 120560715, 120560843
    ];
    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $confirm = (string)$this->option('confirm') === '1';
        $count = 0;
        DB::transaction(function () use ($confirm, &$count) {
            Audit::query()->whereIn('id', $this->auditId)
                ->chunkById(1000, function ($audits) use ($confirm, &$count) {
                    foreach ($audits as $audit) {
                        $old_values = json_decode($audit->old_values, true); // 这个是原始值，我需要还原回去，如果当前订单查询出来已经存在 erp_order_id 就不需要还原了
                        // 根据审计表auditable_id字段 查询出库单
                        $outboundOrder = OutboundOrder::query()->find($audit->auditable_id);
                        if (!($outboundOrder instanceof OutboundOrder)) {
                            $this->line('未找到出库单，id:' . $audit->auditable_id);
                            continue;
                        }
                        // 如果 erp_order_id 已经有值，则跳过
                        if ($outboundOrder->erp_order_id) {
                            $this->line('出库单' . $outboundOrder->id . '已存在 erp_order_id，跳过');
                            continue;
                        }

                        if (isset($old_values['erp_order_id']) && $old_values['erp_order_id'] != null) {
                            $outboundOrder->erp_order_id = $old_values['erp_order_id'];
                        }
                        if (isset($old_values['erp_name']) && $old_values['erp_name'] != null) {
                            $outboundOrder->erp_name = $old_values['erp_name'];
                        }
                        if (
                            isset($old_values['erp_order_id']) && $old_values['erp_order_id'] != null
                            ||
                            isset($old_values['erp_name']) && $old_values['erp_name'] != null
                        ) {
                            $this->line("修改出库单 {$outboundOrder->id}");
                            $this->line('oldValues: ' . json_encode([
                            'erp_order_id' => $old_values['erp_order_id'],
                            'erp_name'     => $old_values['erp_name']
                            ]));
                            $this->line('newValues: ' . json_encode([
                            'erp_order_id' => $outboundOrder->erp_order_id,
                            'erp_name'     => $outboundOrder->erp_name
                            ]));
                            $count++;
                        }
                        if ($confirm) {
                            $outboundOrder->save();
                        }
                    }
                });
        });
        $this->line('处理完成，共修改' . $count . '个订单' . '-本次应该处理的订单数:' . count($this->auditId));
        return 0;
    }
}
// @codingStandardsIgnoreEnd
