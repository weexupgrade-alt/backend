<?php

namespace Tests\old\Unit\Models;

use App\UniqueCommodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class UniqueCommodityTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testUniqueCommodityCreateSKUDupl()
    {
        $uniqueCommodity = factory(UniqueCommodity::class)->create([
            'user_id' => User::query()->first()->id,
        ]);

        $this->expectExceptionMessage('产品SKU - ' . $uniqueCommodity->SKU . ' - 或 barCode - ' . $uniqueCommodity->barCode . ' 已存在不能创建唯一产品');
        factory(UniqueCommodity::class)->create([
            'user_id' => User::query()->first()->id,
            'SKU' => $uniqueCommodity->SKU,
            'barCode' => $uniqueCommodity->barCode,
        ]);
    }
}
