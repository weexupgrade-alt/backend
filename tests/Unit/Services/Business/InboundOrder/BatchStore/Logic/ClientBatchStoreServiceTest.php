<?php

namespace Tests\Unit\Services\Business\InboundOrder\BatchStore\Logic;

use App\Commodity;
use App\Services\Business\InboundOrder\BatchStore\BatchStoreService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ClientBatchStoreServiceTest extends TestCase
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

        $sourceFile = __DIR__ . '/resources/Inbound_Order_Batch_Import_Template_ZH_CN_Test.xlsx';
        $tempFile = sys_get_temp_dir() . '/Inbound_Order_Batch_Import_Template_ZH_CN_Test.xlsx';
        copy($sourceFile, $tempFile);

        $file = new UploadedFile(
            $tempFile,
            'Inbound_Order_Batch_Import_Template_ZH_CN_Test.xlsx'
        );

        $data = [
            'file' => $file,
        ];

        $result = BatchStoreService::getService('client_batch_store', $data)->handle();

        $this->assertArrayHasKey('id', $result);
        $this->assertArrayHasKey('taskName', $result);
    }

    public function testRunWithNoFileFail()
    {
        $data = [
            'file' => null,
        ];

        $this->expectException(\App\Exceptions\LogicException::class);

        BatchStoreService::getService('client_batch_store', $data)->handle();
    }
}
