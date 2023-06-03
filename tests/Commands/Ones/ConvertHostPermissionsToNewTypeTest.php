<?php

namespace Tests\Commands\Ones;

use Database\Seeders\TestingSeeder;
use Exception;
use Illuminate\Support\Facades\Schema;
use Tests\FeatureTestCase;

class ConvertHostPermissionsToNewTypeTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * 转换角色权限到新的鉴权模式 - 成功
     * @test
     * @group feature/commands
     */
    public function testConvertHostPermissionsToNewTypeSuccess()
    {
        $this->artisan('ones:convert-host-permissions-to-new-type')->assertSuccessful();
    }

    /**
     * 转换角色权限到新的鉴权模式 - 失败
     * @test
     * @group feature/commands
     */
    public function testConvertHostPermissionsToNewTypeFail()
    {
        Schema::dropIfExists('admin_roles');
        $this->expectException(Exception::class);
        $this->artisan('ones:convert-host-permissions-to-new-type');
    }
}
