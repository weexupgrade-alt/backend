<?php

namespace Tests\old\Unit\Jobs;

use App\Jobs\SequenceRecordJob;
use App\Models\SequenceRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\old\TestCase;

class SequenceRecordJobTest extends TestCase
{
    use RefreshDatabase;

    public function testHandleSuccess()
    {

        // 创建一个不存在的 SequenceRecord
        $key = 'test_key';
        $sequenceValue = 10;

        // 执行 Job
        (new SequenceRecordJob($key, $sequenceValue))->handle();

        // 断言
        $this->assertDatabaseHas('sequence_records', [
            'key' => $key,
            'sequence_value' => $sequenceValue,
        ]);
    }

    public function testHandleUpdateSuccess()
    {

        // 创建一个已存在的 SequenceRecord
        $key = 'test_key';
        $existingSequenceValue = 5;
        factory(SequenceRecord::class)->create(['key' => $key, 'sequence_value' => $existingSequenceValue]);

        // 执行 Job
        (new SequenceRecordJob($key, 10))->handle();

        // 断言
        $this->assertDatabaseHas('sequence_records', [
            'key' => $key,
            'sequence_value' => 10,
        ]);
    }

    public function testHandleNoUpdate()
    {

        // 创建一个已存在的 SequenceRecord，新值小于现有值
        $key = 'test_key';
        $existingSequenceValue = 10;
        factory(SequenceRecord::class)->create(['key' => $key, 'sequence_value' => $existingSequenceValue]);

        // 执行 Job
        (new SequenceRecordJob($key, 5))->handle();

        // 断言
        $this->assertDatabaseHas('sequence_records', [
            'key' => $key,
            'sequence_value' => $existingSequenceValue,
        ]);
    }

    public function testHandleException()
    {
        $this->expectException(\Exception::class);

        $mockSequenceRecord = Mockery::mock(SequenceRecord::class);
        $mockSequenceRecord->shouldReceive('where')
            ->with('key', 'sequence_name')
            ->andThrow(new \Exception('Database error'));

        DB::shouldReceive('beginTransaction')->once();
        DB::shouldReceive('rollBack')->once();

        $job = new SequenceRecordJob('sequence_name', 100);
        $job->handle();
        Mockery::close();
    }
}
