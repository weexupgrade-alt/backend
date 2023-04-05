<?php

namespace Tests\Unit\Services;

use Illuminate\Support\Facades\App;
use Tests\TestCase;

class AliLogTest extends TestCase
{
    public function testCanNotPushInTesting(){
        $this->assertFalse(app("AliLog")->canPush());
    }

    public function testCanNotPushInLocal(){
        $this->app['env'] = 'local';
        $this->assertFalse(app("AliLog")->canPush());
    }

    public function testCanNotPushInProduction(){
        $this->app['env'] = 'production';
        $this->assertFalse(app("AliLog")->canPush());
    }

    public function testCanPushInProductionWithConfig(){
        $this->app['env'] = 'production';
        config(['aliyun_log.push' => true]);
        $this->assertTrue(app("AliLog")->canPush());
    }

    public function testCount(){
        $this->app['env'] = 'production';
        config(['aliyun_log.push' => true]);
        $this->assertEquals(0, app("AliLog")->count());
        app("AliLog")->appendLog('hello','world','info');
        $this->assertEquals(1, app("AliLog")->count());
    }

    public function testAppendLog(){
        $this->app['env'] = 'production';
        config(['aliyun_log.push' => true]);
        $AliLog = app("AliLog");
        $AliLog->appendLog('hello','world','info');
        $cache = $this->getPrivateValue($AliLog, 'cache');
        $this->assertArrayHasKey('hello', $cache);
        $this->assertCount(1, $cache['hello']);
    }

    public function testSendBatch(){
        $this->app['env'] = 'production';
        config(['aliyun_log.push' => true]);
        $AliLog = app("AliLog");
        $AliLog->appendLog('hello','world','info');
        $this->doesNotPerformAssertions(function () use ($AliLog) {
            $AliLog->sendBatch();
            $this->assertEmpty($this->getPrivateValue($AliLog, 'cache'));
        });
    }

    public function testSendOnce(){
        $this->app['env'] = 'production';
        config(['aliyun_log.push' => true]);
        $AliLog = app("AliLog");
        $AliLog->appendLog('hello','world','info');
        $this->doesNotPerformAssertions(function () use ($AliLog) {
            $AliLog->sendOnce();
        });
    }
}
