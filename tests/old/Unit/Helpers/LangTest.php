<?php

namespace Tests\old\Unit\Helpers;

use App\Helper;
use Tests\old\TestCase;

/**
 *
 * 翻译单元测试
 *
 */

class LangTest extends TestCase
{
    /**
     * 正确的返回翻译
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testTransSuccess()
    {
        $locale = 'zh_CN';
        $lang = Helper::trans('app.main_name');
        $this->assertEquals('至美通', $lang);

        $locale = 'en_US';
        app()->setLocale($locale);
        $lang = Helper::trans('app.main_name');
        $this->assertEquals('Zipto', $lang);
    }

    /**
     * 测试翻译 key 不存在
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testTransKeyNotExists()
    {
        $key = 'test.key.not-exists';
        $locale = 'zh_CN';
        $lang = Helper::trans($key, [], $locale);
        $this->assertEquals($key, $lang);
        $this->assertStringContainsString(
            "{$key} for {$locale} not exists",
            file_get_contents(storage_path('logs/lang_debug.log'))
        );
    }

    /**
     * 正确的返回翻译
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testTransChoiceSuccess()
    {
        $locale = 'zh_CN';
        $lang = Helper::trans_choice('app.main_name', 0);
        $this->assertEquals('至美通', $lang);

        $locale = 'en_US';
        app()->setLocale($locale);
        $lang = Helper::trans('app.main_name');
        $this->assertEquals('Zipto', $lang);
    }

    /**
     * 测试翻译 key 不存在
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testTransChoiceKeyNotExists()
    {
        $key = 'test.key.not-exists';
        $locale = 'zh_CN';
        $lang = Helper::trans_choice($key, 0, [], $locale);
        $this->assertEquals($key, $lang);
        $this->assertStringContainsString(
            "{$key} for {$locale} not exists",
            file_get_contents(storage_path('logs/lang_debug.log'))
        );
    }
}
