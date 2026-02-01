<?php

namespace Tests;

use App\Message;
use App\Services\Internal\UserPanel\UserPanelService;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Tests\Traits\Asserts;
use Tests\Traits\MockData;
use Tests\Traits\SignIn;
use Tests\Traits\TestHttpRequests;

class FeatureTestCase extends TestCase
{
    use SignIn;
    use Asserts;
    use MockData;
    use TestHttpRequests;


    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
    }

    /**
     * 每个测试结束后回滚事务
     */
    public function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * @param \Throwable $t
     * @return void
     * @throws \Throwable
     */
    public function onNotSuccessfulTest(\Throwable $t): void
    {
        $input = new  ArgvInput();
        $output = new ConsoleOutput();
        $io = new SymfonyStyle($input, $output);
        if (!empty($this->request) && !empty($this->request->getContent())) {
            $msg = 'Request Url:' . $this->request->getUri() . ',Request Params:' . json_encode($this->request->toArray());
            $io->note($msg);
            $io->newLine();
        }
        if (!empty($this->response)) {
            $io->error("Error Msg:" . $t->getMessage());
            $msg = "Response Header:" . json_encode($this->response->headers->all()) . " Response Content:" . $this->response->getContent();
            $io->note($msg);
            $io->newLine();
        }
        // 调用父类的 onNotSuccessfulTest 方法
        parent::onNotSuccessfulTest($t);
    }


    /**
     * mock user_panel
     * @param array $userInfo 用户数据数组
     * @param array $mockParam 需要 mock 的方法和返回数据 [ 'methodName' => [ 'args' => [], 'return' => [],'skip' => false ] ]
     * @return void
     */
    public function mockUserPanel(array $userInfo = [], array $mockParam = [])
    {
        $chargeNamesMockData = $this->getChargeNamesMockData();
        $mock = Mockery::mock(UserPanelService::class)->makePartial();
        // 用户返回wallets钱包字段
        if (empty($userInfo['wallets'])) {
            $userInfo['wallets'] = [];
        }

        // 返回余额
        if (empty($userInfo['balance'])) {
            $userInfo['balance'] = random_int(100, 1000);
        }

        // 返回信用额度
        if (empty($userInfo['credit'])) {
            $userInfo['credit'] = random_int(100, 1000);
        }

        $defaultParam = [
            'pushUser' => ['return' => []],
            'getVendorConfig' => ['return' => []],
            'getDiscount' => ['return' => null],
            'pay' => ['return' => null],
            'charge' => ['return' => null],
            'getUser' => ['return' => $userInfo],
            'getUsers' => [
                'return' => User::query()->limit(10)->get()
                            ->map(function (User $user) {
                                $user->status = 'active';
                                $user->balance = \random_int(100, 10000);
                            })->toArray()
            ],
            'getStatements' => ['return' => null],
            'statementsExport' => ['return' => null],
            'changeUserStatus' => ['return' => null],
            'updateUserInfo' => ['return' => null],
            'getBills' => ['return' => null],
            'getChargeNames' => ['return' => $chargeNamesMockData],
            'getChargePackages' => ['return' => []],
            'beforeRequestParamsHandle' => ['return' => null],
            'getSurchargeNames' => ['return' => ['outbound_order' => [['name' => '运费']],'custom' => [['name' => '自定义费用']]]]
        ];
        $merged = array_merge($defaultParam, $mockParam);
        foreach ($merged as $key => $value) {
            $return = isset($value['return']) ? $value['return'] : [];
            if (isset($value['skip']) && $value['skip']) {
                // 若在 defaultParam 中设置了 mock 方法，可以在传入的 mockParam 中设置 skip => true 来跳过
                continue;
            }
            if (isset($value['args'])) {
                $mock->shouldReceive($key)->withArgs($value['args'])->andReturn($return);
            } else {
                $mock->shouldReceive($key)->withAnyArgs()->andReturn($return);
            }
        }
        $this->instance('user_panel', $mock);
    }


    /**
     * 指定用户登录host
     * @param array $userInfo 用户数据数组
     * @return FeatureTestCase
     */
    public function hostUserLoginBefore(array $userInfo = []): FeatureTestCase
    {
        if (empty($userInfo)) {
            $userInfo = [
                'id' => 80000,
                'username' => 'test_user',
                'name' => 'test_user',
                'email' => 'test_user@gmail.com',
                'email_verify' => 1,
                'confirmed_clause' => true,
                'can_use_direct_order' => true,
                'can_use_return_plan' => true,
                'can_use_check_repair' => true,
                'can_use_truck_service' => true,
                'password' => Hash::make('test_user'),
                'remember_token' => str_random(10),
                "mobile_country_code" => 86,
                "phone" => "13333333333",
                "mobile" => "13333333333",
                "address" => "test address"
            ];
        }
        $this->mockUserPanel($userInfo);
        $user = factory(User::class)->make($userInfo);
        $user->save();
        return $this->signIn($user);
    }

    /**
     * mock message_server
     * @param array $mockParam 需要 mock 的方法和返回数据 [ 'methodName' => [ 'args' => [], 'return' => [],'skip' => false ] ]
     * @return void
     */
    public function mockMessageServer(array $mockParam = [])
    {
        $mock = Mockery::mock(Message::class)->makePartial();

        $defaultParam = [
            'createMessage' => ['return' => null],
            'getMessage' => ['return' => null],
            'getMergedMessage' => ['return' => ['data' => [], 'meta' => ['total' => 0]]],
            'getMergedMessageJsonFilter' => ['return' => ['data' => [], 'meta' => ['total' => 0]]],
            'getUnreadMessageCount' => ['return' => ['data' => [], 'meta' => ['total' => 0]]],
            'getMessageList' => ['return' => ['data' => [], 'meta' => ['total' => 0]]],
            'sendGetRequest' => ['return' => null],
            'sendPostRequest' => ['return' => null],
        ];

        $merged = array_merge($defaultParam, $mockParam);

        foreach ($merged as $key => $value) {
            $return = isset($value['return']) ? $value['return'] : null;
            if (isset($value['skip']) && $value['skip']) {
                // 若在 defaultParam 中设置了 mock 方法，可以在传入的 mockParam 中设置 skip => true 来跳过
                continue;
            }
            if (isset($value['args'])) {
                $mock->shouldReceive($key)->withArgs($value['args'])->andReturn($return);
            } else {
                $mock->shouldReceive($key)->withAnyArgs()->andReturn($return);
            }
        }

        $this->instance('message_server', $mock);
    }
}
