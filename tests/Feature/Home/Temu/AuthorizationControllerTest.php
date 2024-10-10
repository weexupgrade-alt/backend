<?php

namespace Tests\Feature\Home\Temu;

use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use App\User;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class AuthorizationControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $this->user = User::first();
        $temuMap = factory(TemuSkuMap::class)->create(
            ['user_id' => $this->user->id]
        );
        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
        $temuMap->save();
    }

    /**
     * @group Temu
     * 授权信息推送接口，成功
     */
    public function testTokenInfoPushSuccess()
    {
        $this->signIn($this->user)->postJson(route('temu.warehouse-token-info-push'), ['ticket' => $this->faker->word()])
            ->assertStatus(200);

        // 保存货主信息
        $this->assertNotNull(TemuSkuMap::where('user_id', $this->user->id)->first());
    }
}
