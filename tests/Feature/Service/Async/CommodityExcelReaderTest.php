<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Commodity\CommodityExcelReader;
use App\Services\AsyncTask\ExcelReader\Service\Client\Commodity\CommodityReader;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\FeatureTestCase;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\BackendTask\BackendTaskService;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Mockery;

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
            'SKU' => 'ABC123',
            'categoryName' => '其他',
            'barCode' => '1234567890123',
            'declareChineseName' => '测试商品',
            'declareEnglishName' => 'Test Product',
            'description' => '这是一个测试商品',
            'declareValue' => 100.00,
            'weight' => 500,
            'length' => 30,
            'width' => 20,
            'height' => 10,
            'hsCode' => '1234.56',
            'hasBattery' => '是',
            'platformSKU' => 'PLT123',
            'identifier' => '2',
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
     * 测试导入产品分类不存在失败场景
     * @group v2excel
     */
    public function testCommodityExcelReaderSetRowCategoryNotExists()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            CommodityExcelReader::class,
            '',
            ['2']
        );

        // 准备数据
        $data = [
            'SKU' => 'ABC123',
            'categoryName' => '不存在的分类',
            'barCode' => '1234567890123',
            'declareChineseName' => '测试商品',
            'declareEnglishName' => 'Test Product',
            'description' => '这是一个测试商品',
            'declareValue' => 100.00,
            'weight' => 500,
            'length' => 30,
            'width' => 20,
            'height' => 10,
            'hsCode' => '1234.56',
            'hasBattery' => '是',
            'platformSKU' => 'PLT123',
            'identifier' => '2',
        ];

        // 断言抛异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('分类不存在');
        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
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
            'SKU' => 'ABC123',
            'categoryName' => '其他',
            'barCode' => '1234567890123',
            'declareChineseName' => '测试商品',
            'declareEnglishName' => 'Test Product',
            'description' => '这是一个测试商品',
            'declareValue' => 100.00,
            'weight' => 500,
            'length' => 30,
            'width' => 20,
            'height' => 10,
            'hsCode' => '1234.56',
            'hasBattery' => '是',
            'platformSKU' => 'PLT123',
            'identifier' => '2',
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
        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }
}
