<?php

namespace Tests\old\Unit\Models;

use App\Helper;
use App\OutboundOrderPickingBatch;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class OutboundOrderPickingBatchTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $this->mockUserPanel($user->getAttributes());
        // mock Fei Shu 通知
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });
    }

    public function testOutboundOrderPickingBatchAbsolutePath()
    {
        $batch = factory(OutboundOrderPickingBatch::class)->create([
            'label_url' => config('filesystems.disks.oss.domains') . '/' . 'pdf-merge/daf93216-ea94-43f2-8d0e-87be91b970be.pdf',
        ]);
        $this->assertDatabaseHas('outbound_order_picking_batches', [
            'id' => $batch->id,
            'label_url' => 'pdf-merge/daf93216-ea94-43f2-8d0e-87be91b970be.pdf',
        ]);
    }

    public function testOutboundOrderPickingBatchRelativePath()
    {
        $batch = factory(OutboundOrderPickingBatch::class)->create([
            'label_url' => 'pdf-merge/daf93216-ea94-43f2-8d0e-87be91b970be.pdf',
        ]);
        $this->assertequals(
            Helper::ossUrl('pdf-merge/daf93216-ea94-43f2-8d0e-87be91b970be.pdf'),
            $batch->label_url
        );
    }
}
