<?php

namespace Tests\Unit\Services\Business\InboundOrder\BatchStoreBox\Logic;

use App\Commodity;
use App\Services\Business\InboundOrder\BatchStoreBox\BatchStoreBoxService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ClientBatchStoreBoxServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $token = auth()->login($this->user);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }

    public function testRunSuccess()
    {
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'TEST-SKU-001',
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'TEST-SKU-002',
        ]);
        $commodity3 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'TEST-SKU-003',
        ]);

        $file = new UploadedFile(
            __DIR__ . '/resources/Inbound_Order_Box_Batch_Import_Template_ZH_CN_Test.xlsx',
            'Inbound_Order_Box_Batch_Import_Template_ZH_CN_Test.xlsx'
        );

        $data = [
            'file' => $file,
        ];

        $result = BatchStoreBoxService::getService('client_batch_store_box', $data)->handle();

        $this->assertArrayHasKey('success', $result);
    }

    public function testRunWithNoFileFail()
    {
        $data = [
            'file' => null,
        ];

        $this->expectException(\App\Exceptions\LogicException::class);

        BatchStoreBoxService::getService('client_batch_store_box', $data)->handle();
    }
}
