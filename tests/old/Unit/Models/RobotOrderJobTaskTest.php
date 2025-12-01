<?php

namespace Tests\old\Unit\Models;

use App\Helper;
use App\Models\RobotOrderJobTask;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class RobotOrderJobTaskTest extends FeatureTestCase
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

    public function testSetItemImageUrlAttribute()
    {
        $task = factory(RobotOrderJobTask::class)->create([
            'item_image_url' => config(
                'filesystems.disks.oss.domains'
            ) . '/' . 'pdf-merge/daf93216-ea94-43f2-8d0e-87be91b970be.pdf'
        ]);
        $this->assertDatabaseHas('robot_order_job_tasks', [
            'id' => $task->id,
            'item_image_url' => 'pdf-merge/daf93216-ea94-43f2-8d0e-87be91b970be.pdf',
        ]);
    }

    public function testGetItemImageUrlAttribute()
    {
        $task = factory(RobotOrderJobTask::class)->create([
            'item_image_url' => config('filesystems.disks.oss.domains') . '/' . 'pdf-merge/daf93216-ea94-43f2-8d0e-87be91b970be.pdf'
        ]);
        $this->assertEquals(
            Helper::ossUrl('pdf-merge/daf93216-ea94-43f2-8d0e-87be91b970be.pdf'),
            $task->item_image_url
        );
    }
}
