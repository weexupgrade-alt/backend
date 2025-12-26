<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\User;
use App\Warehouse;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\FeatureTestCase;

class UsersControllerTest extends FeatureTestCase
{
    // 方便生成fake数据
    use WithFaker;
    // 方便登录
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
       
        $this->mock('user_panel', function ($mock) {
            $mock->shouldReceive('getUsers')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });

    }

    /**
     * @group test-users-index
     * @return void
     */
    public function testIndex()
    {
        $this->adminSignIn()->get(route('admin.users.index'))->assertOk();
        $this->adminSignIn()->get(route('admin.users.index', [
            'currency' => Warehouse::CURRENCY_USD
        ]))->assertOk();
    }

    public function testIndexWhenValidateFailed()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.users.index';

        $url = route($baseUrl, [
            'currency' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 currency 是无效的', $content['message']);

        $url = route($baseUrl, [
            'userId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'userId' => '1',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 的最小长度为 80000 位', $content['message']);

        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $url = route($baseUrl, [
                'queryDateRange' => $key
            ]);
            $resposne = $this->get($url);
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }
    }

    public function testIndexWithUsersFilter()
    {
        // check if the userIds is not an integer array
        $this->adminSignIn()->get(route('admin.users.index', [
            'userIds' => "ajtoew"
        ]))->assertStatus(400);

        $user1 = factory(User::class)->create();
        $user2 = factory(User::class)->create();

        // check if query multi users
        $testResponse = $this->adminSignIn()->get(route('admin.users.index', [
            'userIds' => implode(',', [$user1->id, 80000])
        ]));
        $testResponse->assertSee(80000);
        $testResponse->assertSee($user1->id);
        $testResponse->assertDontSee($user2->id);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testReviewDiscounts()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.users.reviewDiscounts';

        $url = route($baseUrl, [
            'id' => 'asd',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'id' => '1',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 80000 位', $content['message']);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShowChangeState()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.users.show-change-state';

        $url = route($baseUrl, [
            'id' => 'asd',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'id' => '1',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 80000 位', $content['message']);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShowDiscounts()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.users.showDiscounts';

        $url = route($baseUrl, [
            'id' => 'asd',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'id' => '1',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 80000 位', $content['message']);
    }
}
