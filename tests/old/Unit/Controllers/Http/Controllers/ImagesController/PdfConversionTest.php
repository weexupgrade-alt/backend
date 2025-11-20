<?php

namespace Tests\old\Unit\Http\Controllers\ImagesController;

use App\OutboundOrderDeliveryBox;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class PdfConversionTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
        putenv("KAFKA_ENABLE=true");
    }

    /**
     * @test
     * @group feature/unit-demo
     */
    public function testImagesToPdfSuccess()
    {
        $labelImage = 'https://zipto-stage.oss-cn-hongkong.aliyuncs.com/label-of-images/2023/11/5f2baa62-0a03-41ed-a7fe-893d536e5ae1';
        $labelPdf =  'https://zipto-stage.oss-cn-hongkong.aliyuncs.com/label-of-pdfs/2023/11/5f2baa62-0a03-41ed-a7fe-893d536e5ae1';

        // 批量中转出库单箱子
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'label_image_url' => $labelImage,
        ]);
        $this->assertStringContainsString('images-to-pdf', $box->label_image_url);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'label_image_url' => $labelPdf,
        ]);
        $this->assertStringNotContainsString('images-to-pdf', $box->label_image_url);
    }
}
// @codingStandardsIgnoreEnd
