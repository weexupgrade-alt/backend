<?php

namespace SfExpress;

use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Imagick;
use ImagickException;
use ImagickPixel;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use Tests\FeatureTestCase;

class SfToolsControllerTest extends FeatureTestCase
{
    use WithFaker;

    private string $companyCode;
    private SfUser $sfUser;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->seed(TestingSeeder::class);
        // 设置测试用户ID
        config(['sf_express.test.user_id' => 80000]);
        $this->companyCode = 'ZMT';
        $sfUser = factory(SfUser::class)->create([
            'user_id'        => 80000,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'vendor_code'    => $this->companyCode,
            'vendor_name'    => $this->companyCode,
            'active'         => true,
        ]);
        $this->sfUser = $sfUser;
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * @group SfExpress
     * test - 验证 resizeAndRotatePdfImage 方法处理带数据头部的 base64 图片
     * @throws ImagickException
     */
    public function testResizeAndRotatePdfImageWithDataHeader(): void
    {
        // 创建一个简单的 base64 图片数据（PNG格式的简单测试数据）
        $testImageData = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $base64WithHeader = 'data:image/png;base64,' . $testImageData;

        // Mock Imagick 实例
        $mockImagick = Mockery::mock(Imagick::class);
        $mockImagick->expects('setResolution')->with(300, 300);
        $mockImagick->expects('readImageBlob')->once();
        $mockImagick->expects('rotateImage')->once()->with(Mockery::type(ImagickPixel::class), Mockery::any());
        $mockImagick->expects('resizeImage')->once()->with(1200, 1800, Imagick::FILTER_LANCZOS, 1);
        $mockImagick->expects('setImageCompressionQuality')->once()->with(100);
        $mockImagick->expects('getImageBlob')->once()->andReturn('processed_image_data');
        $mockImagick->expects('clear')->once();
        $mockImagick->expects('destroy')->once();

        // 绑定 mock 到容器
        $this->app->instance(Imagick::class, $mockImagick);

        // 调用方法
        $result = SfTools::resizeAndRotatePdfImage($base64WithHeader, 90, 1200, 1800);

        // 验证返回的是 base64 编码的结果
        $this->assertIsString($result);
        $this->assertEquals(base64_encode('processed_image_data'), $result);
    }

    /**
     * @group SfExpress
     * test - 验证 resizeAndRotatePdfImage 方法处理带空格的 base64 图片
     */
    public function testResizeAndRotatePdfImageWithSpaces(): void
    {
        $testImageData = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $base64WithSpaces = str_replace('+', ' ', $testImageData);

        // Mock Imagick 实例
        $mockImagick = Mockery::mock(Imagick::class);
        $mockImagick->expects('setResolution')->once()->with(300, 300);
        $mockImagick->expects('readImageBlob')->once();
        $mockImagick->expects('rotateImage')->once()->with(Mockery::type(ImagickPixel::class), Mockery::any());
        $mockImagick->expects('resizeImage')->once();
        $mockImagick->expects('setImageCompressionQuality')->once();
        $mockImagick->expects('getImageBlob')->once()->andReturn('processed_image_data');
        $mockImagick->expects('clear')->once();
        $mockImagick->expects('destroy')->once();

        $this->app->instance(Imagick::class, $mockImagick);

        // 调用方法
        $result = SfTools::resizeAndRotatePdfImage($base64WithSpaces, 0, 800, 600);

        $this->assertIsString($result);
        $this->assertEquals(base64_encode('processed_image_data'), $result);
    }

    /**
     * @group SfExpress
     * test - 验证 resizeAndRotatePdfImage 方法正确处理旋转角度（负数转换）
     */
    public function testResizeAndRotatePdfImageRotateAngleConversion(): void
    {
        $testImageData = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        // Mock Imagick 实例，验证旋转角度被转换为负数
        $mockImagick = Mockery::mock(Imagick::class);
        $mockImagick->expects('setResolution')->once();
        $mockImagick->expects('readImageBlob')->once();
        $mockImagick->expects('rotateImage')->once()->with(Mockery::type(ImagickPixel::class), -90); // 验证90度转换为-90度
        $mockImagick->expects('resizeImage')->once();
        $mockImagick->expects('setImageCompressionQuality')->once();
        $mockImagick->expects('getImageBlob')->once()->andReturn('processed_image_data');
        $mockImagick->expects('clear')->once();
        $mockImagick->expects('destroy')->once();

        $this->app->instance(Imagick::class, $mockImagick);

        // 调用方法，传入90度旋转
        $result = SfTools::resizeAndRotatePdfImage($testImageData, 90, 800, 600);

        $this->assertIsString($result);
    }
}
