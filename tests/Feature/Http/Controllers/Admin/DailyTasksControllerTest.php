<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\AdminUser;
use App\Models\DailyTask;
use App\Services\Business\BackendTask\BTaskDailyTaskAutoOutbound;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;
class DailyTasksControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }

    public function testIndex()
    {
        $user = factory(AdminUser::class)->create();
        factory(DailyTask::class, 5)->create(['admin_id' => $user->id]);

        $this->adminSignIn($user)
            ->get(route('admin.daily-tasks.index', ['admin_id' => $user->id]))
            ->assertStatus(200);
    }

    public function testAutoOutboundWhenNoFile()
    {
        $user = factory(AdminUser::class)->create();

        $this->adminSignIn($user)
            ->post(route('admin.daily-tasks.auto-outbound'))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => '请上传文件']);
    }

    public function testAutoOutboundWhenVerificationFails()
    {
        $user = factory(AdminUser::class)->create();
        $file = 'path/to/fake/file.csv';

        Artisan::shouldReceive('call')->andReturn(-1);
        Artisan::shouldReceive('output')->andReturn('Verification failed');

        $this->adminSignIn($user)
            ->post(route('admin.daily-tasks.auto-outbound', ['file' => $file]))
            ->assertStatus(200);

        $this->assertDatabaseHas('daily_tasks', [
            'type' => DailyTask::TYPE_AUTO_OUTBOUND,
            'admin_id' => $user->id,
            'state' => DailyTask::STATE_INVALID,
            'verify_result' => 'Verification failed',
        ]);
    }

    public function testAutoOutboundSuccess()
    {
        $user = factory(AdminUser::class)->create();
        $file = 'path/to/fake/file.csv';

        Artisan::shouldReceive('call')->andReturn(0);
        Artisan::shouldReceive('output')->andReturn('Verification success');

        Queue::fake();
        
        $this->adminSignIn($user)
            ->post(route('admin.daily-tasks.auto-outbound', ['file' => $file]))
            ->assertStatus(200);

        $this->assertDatabaseHas('daily_tasks', [
            'type' => DailyTask::TYPE_AUTO_OUTBOUND,
            'admin_id' => $user->id,
            'state' => DailyTask::STATE_PROCESSING,
            'verify_result' => 'Verification success',
        ]);

    }
}
