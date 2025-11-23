<?php

namespace Tests\Feature\Admin;

use App\Models\ExternalShortLink;
use App\Models\TruckDeliveryOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class ShortLinkControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * 访问外部链接成功 - 重定向地址
     *
     * @group TruckService
     */
    public function testExternalShortLinkSuccess()
    {
        $code = ExternalShortLink::genCode();
        ExternalShortLink::create([
            'code' => $code,
            'linkable_id' => $this->faker()->numerify('####'),
            'linkable_type' => TruckDeliveryOrder::class,
            'redirect_to' => $this->faker()->word(),
        ]);
        $this->get(route('external.short-link', ['code' => $code]))->assertStatus(302);
    }
    /**
     * 访问外部链接失败 - Code不正确
     *
     * @group TruckService
     */
    public function testExternalShortLinkWithWrongCodeFail()
    {
        $this->get(route('external.short-link', ['code' => "wrong_code"]))
        ->assertStatus(422)
        ->assertSeeText('\u94fe\u63a5\u65e0\u6548\u6216\u5df2\u8fc7\u671f'); // 链接无效或已过期
    }

    public function testSetOutdatedInvalid()
    {
        $link = ExternalShortLink::create([
            'code' => 'abc',
            'linkable_id' => $this->faker()->numerify('####'),
            'linkable_type' => TruckDeliveryOrder::class,
            'redirect_to' => $this->faker()->word(),
            'valid_before' => now()->subDay(),
        ]);
        $this->assertTrue(ExternalShortLink::setOutdatedInvalid());
        $this->assertTrue($link->refresh()->valid, false);
    }
}
