<?php

namespace Tests\Unit\Services\Business\InboundOrder\Preprocess\Logic;

use App\InboundOrder;
use App\InboundOrderBox;
use App\Services\Business\InboundOrder\Preprocess\Logic\ReceivedBoxesService;
use Tests\UnitTestCase;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReceivedBoxesServiceTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function testRunSuccess(): void
    {
        // 准备数据
        $warehouseId = 1;
        $userId = $this->user->id;

        $inbound = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => 'A' . time() . rand(100, 999),
        ]);

        // 符合条件的 Box
        $trackingNo = 'TRACKING' . time() . rand(1000, 9999);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
            'tracking_no' => $trackingNo,
            'tracking_at' => now(),
            'created_at' => now(),
        ]);

        // 不符合条件的 Box (tracking_no 为空)
        $box2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
            'tracking_no' => null,
            'tracking_at' => null,
            'created_at' => now(),
        ]);

        // 另一个用户的入库单及 Box
        $otherUser = factory(\App\User::class)->create();
        $otherInbound = factory(InboundOrder::class)->create([
            'user_id' => $otherUser->id, // 其他用户
            'warehouse_id' => $warehouseId,
        ]);
        $box3 = factory(InboundOrderBox::class)->create([
            'entry_id' => $otherInbound->id,
            'tracking_no' => 'OTHER_TRACKING',
            'tracking_at' => now(),
        ]);

        // 执行
        $service = new ReceivedBoxesService([
            'warehouseId' => $warehouseId,
            'userId' => $userId,
        ]);

        $result = $service->handle();
        $result = $result->paginate(request('perPage', 20));

        // 断言
        $this->assertNotEmpty($result->items());
        $resultItems = collect($result->items());

        // 结果应该包含 box1，不包含 box2（没有 tracking_no），不包含 box3（不是当前用户）
        $this->assertTrue($resultItems->contains('id', $box1->id));
        $this->assertFalse($resultItems->contains('id', $box2->id));
        $this->assertFalse($resultItems->contains('id', $box3->id));
    }

    public function testRunWithFiltersSuccess(): void
    {
        // 准备数据
        $warehouseId = 1;

        $inbound = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => $warehouseId,
            // entryId 可能在模型 boot 中被重写，保存后再获取真实值
        ]);
        $entryIdStr = $inbound->refresh()->entryId;

        $trackingNoStr = 'TRACKING' . time() . rand(1000, 9999);
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
            'tracking_no' => $trackingNoStr,
            'tracking_at' => Carbon::now()->subDays(2),
            'created_at' => now(),
        ]);

        // 不符合条件的 Box（同个入库单，不同 tracking_no）
        $boxOther = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
            'tracking_no' => 'OTHER' . rand(1000, 9999),
            'tracking_at' => Carbon::now()->subDays(2),
            'created_at' => now(),
        ]);

        // 绑定 request() 辅助函数模拟请求
        $request = new Request([
            'entryId' => $entryIdStr,
            'trackingNo' => $trackingNoStr,
            'queryDateRange' => Carbon::now()
                    ->subDays(5)
                    ->timestamp . '000 - ' . Carbon::now()
                    ->addDay()
                    ->timestamp . '000'
        ]);
        app()->instance('request', $request);

        // 执行
        $service = new ReceivedBoxesService([
            'warehouseId' => $warehouseId,
            'userId' => $this->user->id,
            'entryId' => $entryIdStr,
            'trackingNo' => $trackingNoStr,
        ]);

        $result = $service->handle();
        $result = $result->paginate(request('perPage', 20));
        $resultItems = collect($result->items());

        // 断言
        $this->assertNotEmpty($result->items());
        $this->assertTrue($resultItems->contains('id', $box->id));
        $this->assertFalse($resultItems->contains('id', $boxOther->id)); // 不应包含不同 tracking_no 的箱子
    }
}
