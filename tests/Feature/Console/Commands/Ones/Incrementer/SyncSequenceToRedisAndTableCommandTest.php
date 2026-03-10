<?php

// namespace Tests\Feature\Console\Commands\Ones\Incrementer;

// use App\Models\SequenceRecord;
// use Illuminate\Support\Facades\DB;
// use Illuminate\Support\Facades\Redis;
// use Mockery;
// use Tests\FeatureTestCase;

// class SyncSequenceToRedisAndTableCommandTest extends FeatureTestCase
// {
//     /**
//      * @runInSeparateProcess
//      * @preserveGlobalState disabled
//      */
//     public function testHandleSuccessfullySyncsData()
//     {

//         DB::shouldReceive('select')
//             ->once()
//             ->with("SELECT count(*) as total FROM pg_class c WHERE c.relkind = 'S' ")
//             ->andReturn([(object) ['total' => 1]]);

//         DB::shouldReceive('table')
//             ->once()
//             ->with('pg_class')
//             ->andReturn(
//                 Mockery::mock('Illuminate\Database\Query\Builder')
//                     ->shouldReceive('where')
//                     ->once()
//                     ->with('relkind', 'S')
//                     ->andReturnSelf() // Allow method chaining
//                     ->shouldReceive('orderBy')
//                     ->once()
//                     ->with('oid')
//                     ->andReturnSelf() // Allow method chaining
//                     ->shouldReceive('chunk')
//                     ->once()
//                     ->with(100, Mockery::any())
//                     ->andReturnUsing(function ($size, $callback) {
//                         $callback(collect([(object) ['relname' => 'sequence_name']]));
//                     })
//                     ->getMock() // Ensure the mock is returned correctly
//             );

//         DB::shouldReceive('table')
//             ->once()
//             ->with('pg_sequences')
//             ->andReturn(
//                 Mockery::mock('Illuminate\Database\Query\Builder')
//                     ->shouldReceive('where')
//                     ->once()
//                     ->with('sequencename', 'sequence_name')
//                     ->andReturnSelf() // Allow method chaining
//                     ->shouldReceive('get')
//                     ->once()
//                     ->andReturn(collect([(object) ['last_value' => 100]]))
//                     ->getMock() // Ensure the mock is returned correctly
//             );

//         $mockRedisConnection = Mockery::mock('Illuminate\Redis\Connections\Connection');
//         $mockRedisConnection->shouldReceive('set')
//             ->once()
//             ->with('SEQUENCE_sequence_name', 100)
//             ->andReturn(true);

//         Redis::shouldReceive('connection')
//             ->once()
//             ->with('sequence')
//             ->andReturn($mockRedisConnection);

//         Mockery::mock('alias:' . SequenceRecord::class)
//             ->shouldReceive('shouldSkip')
//             ->once()
//             ->with('sequence_name')  // Ensure the argument matches
//             ->andReturn(false) // Skip 返回 false
//             ->shouldReceive('isPersistent')
//             ->once()
//             ->with('sequence_name')  // Ensure the argument matches
//             ->andReturn(false) // Skip 返回 false
//             ->shouldReceive('getDefaultExpireDays')
//             ->once()
//             ->andReturn(365) // Skip 返回 false
//             ->shouldReceive('updateOrCreate')
//             ->once()
//             ->with(
//                 ['key' => 'sequence_name'],
//                 [
//                     'sequence_value' => 100,
//                     'persistent' => false,
//                     'expire_days' => 365,
//                 ]
//             )
//             ->andReturn(true);

//         $this->artisan('ones:incrementer:sync-sequence-to-redis-and-table')
//             ->expectsOutput('开始同步序列数据')
//             ->expectsOutput('序列同步完成')
//             ->assertExitCode(0);
//         Mockery::close();
//     }
// }
