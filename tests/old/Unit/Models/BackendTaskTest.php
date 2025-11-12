<?php

namespace Tests\old\Unit\Models;

use App\BackendTask;
use App\Helper;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class BackendTaskTest extends FeatureTestCase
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

    public function testBackendTaskAbsolutePath()
    {
        $task = factory(BackendTask::class)->create([
            'download_url' => config('filesystems.disks.oss.domains') . '/' . 'excelWriterImport/2024-10-28/1730084229O823672410240004%E5%88%86%E7%AE%B1%E7%BB%93%E6%9E%9C%E5%AF%BC%E5%87%BA.csv',
            'error_log_download_url' => config('filesystems.disks.oss.domains') . '/' . 'excelWriterImport/2024-10-26/CutomLabel%E5%A4%A7%E5%AE%97%E8%AE%A2%E5%8D%95%E5%AF%BC%E5%85%A51729906083.txt'
        ]);
        $this->assertDatabaseHas('backend_task', [
            'id' => $task->id,
            'download_url' => urldecode('excelWriterImport/2024-10-28/1730084229O823672410240004%E5%88%86%E7%AE%B1%E7%BB%93%E6%9E%9C%E5%AF%BC%E5%87%BA.csv'),
            'error_log_download_url' => urldecode('excelWriterImport/2024-10-26/CutomLabel%E5%A4%A7%E5%AE%97%E8%AE%A2%E5%8D%95%E5%AF%BC%E5%85%A51729906083.txt')
        ]);
    }

    public function testBackendTaskRelativePath()
    {
        $task = factory(BackendTask::class)->create([
            'download_url' => config('filesystems.disks.oss.domains') . '/' . 'excelWriterImport/2024-10-28/1730084229O823672410240004%E5%88%86%E7%AE%B1%E7%BB%93%E6%9E%9C%E5%AF%BC%E5%87%BA.csv',
            'error_log_download_url' => config('filesystems.disks.oss.domains') . '/' . 'excelWriterImport/2024-10-26/CutomLabel%E5%A4%A7%E5%AE%97%E8%AE%A2%E5%8D%95%E5%AF%BC%E5%85%A51729906083.txt'
        ]);
        $this->assertEquals(
            Helper::ossUrl(urldecode('excelWriterImport/2024-10-28/1730084229O823672410240004%E5%88%86%E7%AE%B1%E7%BB%93%E6%9E%9C%E5%AF%BC%E5%87%BA.csv')),
            $task->download_url
        );
        $this->assertEquals(
            Helper::ossUrl(urldecode('excelWriterImport/2024-10-26/CutomLabel%E5%A4%A7%E5%AE%97%E8%AE%A2%E5%8D%95%E5%AF%BC%E5%85%A51729906083.txt')),
            $task->error_log_download_url
        );
    }
}
