<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\EmailCode;
use App\Services\Internal\Sender\SenderService;
use App\SmsCode;
use App\User;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/AccountController.php
 */
class AccountControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);

        $mock = Mockery::mock(SenderService::class)->makePartial();
        $mock->shouldReceive('email')->withAnyArgs()->andReturn(new Response(200, [], json_encode([
            'code' => 200,
            'message' => '调用成功'
        ])));
        $this->instance(SenderService::class, $mock);
    }

    /**
     * @return void
     */
    public function testCheckEmailVerify()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/account/check-email-verify
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/account/check-email-verify', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testSendEmailVerify()
    {
        $userInfo = User::where(['id' => 80000])->first();
        $userInfo->email_verify = 0;
        $userInfo->email_verify_token = "token";
        $userInfo->save();
        $this->signIn($userInfo);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/account/send-email-verify
             * method = POST
             * body = [[]]
             */
            $response = $this->json('POST', 'home/account/send-email-verify', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testSendEmailCode()
    {
        $bodyList = array(
            0 =>
                array(
                    'email' => '3077524864@qq.com',
                    'mobile_country_code' => '86',
                    'mobile' => '13927410423',
                    'mobileCode' => '511663',
                ),
            1 =>
                array(
                    'mobile' => '13071377568',
                    'email' => 'scwl02@iflytech.com.cn',
                    'emailCode' => 'scwl02@iflytech.com.cn',
                ),
            2 =>
                array(
                    'mobile' => '13826500314',
                    'email' => '13826500314@163.com',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/account/send-email-code
             * method = POST
             * body = [{"email":"3077524864@qq.com","mobile_country_code":"86","mobile":"13927410423","mobileCode":"511663"},{"mobile":"13071377568","email":"scwl02@iflytech.com.cn","emailCode":"scwl02@iflytech.com.cn"},{"mobile":"13826500314","email":"13826500314@163.com"}]
             */
            $emailCode = factory(EmailCode::class)->create([
                'email' => $body['email'],
                'code' => 'abc',
            ]);
            $response = $this->json('POST', 'home/account/send-email-code', $body);
            $response->assertStatus(200);

            $this->assertEquals(1, $emailCode->refresh()->status);
        }
    }

    /**
     * @return void
     */
    public function testChangeEmail()
    {
        Mail::fake();
        $this->mockDispatchService([]);
        $email = "1174756632@qq.com";
        $emailCode = "251154";
        $mobile = "17318068320";
        $mobileCode = "696891";
        $userInfo = User::where(['id' => 80000])->first();
        factory(SmsCode::class)->create([
            'mobile_country_code' => $userInfo->mobile_country_code,
            'phone' => $userInfo->mobile,
            'code' => $mobileCode,
        ]);
        factory(EmailCode::class)->create([
            'email' => $email,
            'code' => $emailCode,
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'mobile' => $mobile,
                    'email' => $email,
                    'emailCode' => $emailCode,
                    'mobileCode' => $mobileCode,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/account/change-email
             * method = PATCH
             * body = [{"mobile":"17318068320","email":"1174756632@qq.com","emailCode":"251154","mobileCode":"696891"}]
             */
            $response = $this->json('PATCH', 'home/account/change-email', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testCreateApiToken()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/api-token
             * method = POST
             * body = [[]]
             */
            $response = $this->json('POST', 'home/api-token', $body);
            $response->assertStatus(200);
        }
    }
}
