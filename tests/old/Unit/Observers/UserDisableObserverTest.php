<?php

namespace Tests\old\Unit\Observers;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Observers\UserDisableObserver;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

class UserDisableObserverTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    public function testCreating()
    {
        $this->mock(UserDisableObserver::class, function (MockInterface $mock) {
            $mock->shouldReceive('creating')->withAnyArgs()->andReturn(null);
        });
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $this->assertEquals($commodity->user_id, $this->user->id);
    }

    public function testCreatingWhileException()
    {
        $this->expectException(LogicException::class);
        // 断言会抛出异常
        $this->mockUserDisableObserver(true);
        factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
    }

    public function testUpdating()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $this->mockUserDisableObserver();
        $carbon = now();
        $commodity->updated_at = $carbon->format("Y-m-d H:i:s");
        $commodity->save();
        $this->assertEquals($commodity->updated_at, $carbon->format("Y-m-d H:i:s"));
    }

    public function testUpdatingWhileException()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $this->expectException(LogicException::class);
        // 断言会抛出异常
        $this->mockUserDisableObserver(true);
        $commodity->updated_at = now()->format("Y-m-d H:i:s");
        $commodity->save();
    }

    public function testDeleting()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $this->mockUserDisableObserver();
        $commodity->delete();
        $this->assertNotNull($commodity->deleted_at);
    }

    public function testDeletingWhileException()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $this->expectException(LogicException::class);
        // 断言会抛出异常
        $this->mockUserDisableObserver(true);
        $commodity->delete();
    }


    /**
     * @return void
     */
    public function mockUserDisableObserver($exception = false)
    {
        $this->mock(UserDisableObserver::class, function (MockInterface $mock) use ($exception) {
            $mock->shouldReceive('creating')->withAnyArgs()->andReturn(null);
            $mock->shouldReceive('updating')->withAnyArgs()->andReturn(null);
            $mock->shouldReceive('deleting')->withAnyArgs()->andReturn(null);
            if ($exception) {
                $mock->shouldReceive('onlySpecialAdminCanDealWithDisabledUser')
                    ->withAnyArgs()
                    ->andThrowExceptions(throw new LogicException("该用户已禁用，操作失败"));
            }
        });
    }
}
