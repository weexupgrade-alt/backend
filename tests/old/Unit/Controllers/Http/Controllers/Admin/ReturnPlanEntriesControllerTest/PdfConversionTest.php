<?php

namespace Tests\old\Unit\Http\Controllers\Admin\ReturnPlanEntriesControllerTest;

use App\BackendTask;
use App\Jobs\Kafka\AdminImagesToPdf;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\Business\BackendTask\BTaskAdminImagesToPdf;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class PdfConversionTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
        putenv("KAFKA_ENABLE=true");
    }

    /**
     * @test
     * @group feature/unit-demo
     * 重复打印标签如果不重试，应该返回已有任务
     */
    public function testTaskExists()
    {
        Queue::fake();
        $returnPlanEntry = factory(ReturnPlanEntry::class)->create(['user_id' => 80000]);
        $box = factory(ReturnPlanEntryBox::class)->create(['entry_id' => $returnPlanEntry->id]);

        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $box->id,
        ]);

        $box2 = factory(ReturnPlanEntryBox::class)->create(['entry_id' => $returnPlanEntry->id]);

        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $box2->id,
        ]);

        $this->adminSignIn()->get(
            route("admin.return-plan-entries.print-label", [
                'id' => $returnPlanEntry->id,
                'type' => 1,
            ])
        )->assertStatus(200);

        Queue::assertPushedOn(
            'file-service',
            AdminImagesToPdf::class,
        );

        $taskHash = hash('sha256', BTaskAdminImagesToPdf::TYPE . $returnPlanEntry->id);
        $backendTaskQuery = BackendTask::whereJsonContains(
            'params',
            ['taskHash' => $taskHash],
        );

        $this->assertEquals(1, $backendTaskQuery->count());
        $this->assertNotNull($backendTaskQuery->first()->started_at);

        $backendTaskQuery->update(['status' => BackendTask::STATUS_ENDED]);

        $response = $this->adminSignIn()->get(
            route("admin.return-plan-entries.print-label", [
                'id' => $returnPlanEntry->id,
                'type' => 1,
            ]),
        )->assertStatus(200);

        $oldTask = $backendTaskQuery->find($backendTaskQuery->first()->id);
        $this->assertEquals(1, $backendTaskQuery->count());
        $this->assertNotNull($oldTask);

        $response->assertJson([
            'data' => [
                'task' => [
                    'params' => [
                        'taskHash' => $taskHash,
                    ],
                ],
            ],
        ]);
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试强制重试
     */
    public function testForceRetry()
    {
        Queue::fake();
        $returnPlanEntry = factory(ReturnPlanEntry::class)->create(['user_id' => 80000]);
        $box = factory(ReturnPlanEntryBox::class)->create(['entry_id' => $returnPlanEntry->id]);

        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $box->id,
        ]);

        $box2 = factory(ReturnPlanEntryBox::class)->create(['entry_id' => $returnPlanEntry->id]);

        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $box2->id,
        ]);

        $this->adminSignIn()->get(
            route("admin.return-plan-entries.print-label", [
                'id' => $returnPlanEntry->id,
                'type' => 1,
            ])
        )->assertStatus(200);

        Queue::assertPushedOn(
            'file-service',
            AdminImagesToPdf::class,
        );

        $taskHash = hash('sha256', BTaskAdminImagesToPdf::TYPE . $returnPlanEntry->id);
        $backendTaskQuery = BackendTask::whereJsonContains(
            'params',
            ['taskHash' => $taskHash],
        );

        $this->assertEquals(1, $backendTaskQuery->count());

        $oldTask = $backendTaskQuery->first();
        $this->assertNotNull($oldTask->started_at);

        $backendTaskQuery->update(['status' => BackendTask::STATUS_ENDED]);

        $this->adminSignIn()->get(
            route("admin.return-plan-entries.print-label", [
                'id' => $returnPlanEntry->id,
                'type' => 1,
                'retry' => $oldTask->id,
            ]),
        )->assertStatus(200);

        $newTask = $backendTaskQuery->first();
        $this->assertNotEquals($oldTask->id, $newTask->id);
    }
}
// @codingStandardsIgnoreEnd
