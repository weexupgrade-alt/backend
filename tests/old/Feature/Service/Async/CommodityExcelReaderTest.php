<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Commodity\CommodityExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Commodity\CommodityReader;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class CommodityExcelReaderTest extends FeatureTestCase
{
    use DatabaseTransactions;

    protected int $userId;

    protected $reader;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->userId = $userInfo->id;
        $this->reader = new CommodityReader();
        $this->signIn($userInfo);
    }

    /**
     * 测试导入产品成功场景
     * @group v2excel
     */
    public function testCommodityExcelReaderSetRowSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            CommodityExcelReader::class,
            '',
            ['2']
        );

        // 准备数据
        $data = [
            "SKU" => "VALIDSKU123",
            "categoryName" => "纺织品",
            "barCode" => "1234567890123",
            "declareChineseName" => "申报中文名称",
            "declareEnglishName" => "DeclareEnglishName",
            "declareValue" => 100,
            "weight" => 500,
            "length" => 30,
            "width" => 20,
            "height" => 10,
            "hasBattery" => true,
            "identifier" => 2,
            "category_id" => "1",
            "state" => "enabled",
            "user_id" => 80000,
        ];

        // 异步导入插入数据库方法
        $result = $this->reader->setRow($data, $this->userId, $createBackendTask['id']);

        // 断言成功
        $this->assertTrue($result);

        // 查询数据库任务是否成功
        $resBackendTask = BackendTask::query()->where('id', $createBackendTask['id'])->first();
        $this->assertNotNull($resBackendTask);
        $this->assertEquals(500, $resBackendTask->status);
        // 查询产品表是否有这个产品
        $resCommodity = Commodity::query()->where('SKU', $data['SKU'])->first();
        $this->assertNotNull($resCommodity);
    }

    /**
     * 测试导入产品SKU已存在失败场景
     * @group v2excel
     */
    public function testCommodityExcelReaderSetRowSKUExists()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            CommodityExcelReader::class,
            '',
            ['2']
        );

        // 准备数据
        $data = [
            "SKU" => "VALIDSKU123",
            "categoryName" => "纺织品",
            "barCode" => "1234567890123",
            "declareChineseName" => "申报中文名称",
            "declareEnglishName" => "DeclareEnglishName",
            "declareValue" => 100,
            "weight" => 500,
            "length" => 30,
            "width" => 20,
            "height" => 10,
            "hasBattery" => true,
            "identifier" => 2,
            "category_id" => "1",
            "state" => "enabled",
            "user_id" => 80000,
        ];

        // 异步导入插入数据库方法
        $result = $this->reader->setRow($data, $this->userId, $createBackendTask['id']);

        // 断言成功
        $this->assertTrue($result);

        // 查询数据库任务是否成功
        $resBackendTask = BackendTask::query()->where('id', $createBackendTask['id'])->first();
        $this->assertNotNull($resBackendTask);
        $this->assertEquals(500, $resBackendTask->status);
        // 查询产品表是否有这个产品
        $resCommodity = Commodity::query()->where('SKU', $data['SKU'])->first();
        $this->assertNotNull($resCommodity);
        // 断言抛异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('barCode：1234567890123 已存在，请重新填写');
        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }
}
// @codingStandardsIgnoreEnd
