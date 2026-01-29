<?php

namespace App\Jobs\Temu;

use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Manifest;
use App\Models\Temu\TemuQueryCustomerLabelScanForm;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class ScanFormQuery implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    public const STATE_CREATING = 0;                // 创建中 0
    public const STATE_CREATED = 10;                // 创建成功  10
    public const STATE_FAILED = 99;                 // 创建失败  99
    public int $timeout = 300;                      // 5分钟
    protected ?array $batchUuidAndUsers;
    private Collection $temuQueryBulkScanForms;
    private string $warehouseCode;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(string $warehouseCode, Collection $temuQueryBulkScanForms, ?array $batchUuidAndUsers = null)
    {
        $this->warehouseCode = $warehouseCode;
        $this->temuQueryBulkScanForms = $temuQueryBulkScanForms;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }

    /**
     * Execute the job.
     *
     * @return void
     * @throws LogicException|Throwable
     * 4.9 查询已申请的平台面单ScanForm文件
     * temu.certified.warehouse.waybill.scan.form.query
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }
        // 过滤一下
        $temuQueryBulkScanForms = TemuQueryCustomerLabelScanForm::whereIn('id', $this->temuQueryBulkScanForms->pluck('id'))
            ->where('state', TemuQueryCustomerLabelScanForm::STATE_CREATING)
            ->get();
        if ($temuQueryBulkScanForms->isEmpty()) {
            // 如果没有符合条件的记录，直接返回
            return;
        }
        $temuQueryBulkScanForms->each(function (TemuQueryCustomerLabelScanForm $temuQueryBulkScanForm) {
            // 处理每个TemuQueryBulkScanForm
            $this->processScanForm($temuQueryBulkScanForm);
        });
    }


    /**
     * 处理下载请求
     *
     * @param  TemuQueryCustomerLabelScanForm  $temuQueryBulkScanForm
     *
     * @throws Throwable
     */
    private function processScanForm(TemuQueryCustomerLabelScanForm $temuQueryBulkScanForm): void
    {
        $pushType = config('temu.common_uri.scan-form-query');
        try {
            DB::beginTransaction();
            $businessData = [
                'scanFormSn'     => $temuQueryBulkScanForm->scan_form_sn,
                'cwProviderCode' => config('temu.cw_provider_code'),
                'cwProviderName' => config('temu.cw_provider_name'),
            ];
            $request = TemuTools::addRequestCommonParams($businessData, $pushType);
            $res = $this->sendRequest($request, [
                'scanFormSn' => $temuQueryBulkScanForm->scan_form_sn,
                'state'      => $temuQueryBulkScanForm->state,
                'manifestId' => $temuQueryBulkScanForm->manifest_id ?? '',
                'batchList'  => $temuQueryBulkScanForm->batch_list,
            ], $pushType);

            if ($res['success']) {
                if ($res['data']['result']['scanFormStatus'] == self::STATE_CREATED) {
                    $scanFormContent = $res['data']['result']['scanFormContent'];
                    $extension = $res['data']['result']['scanFormContentType'];
                    $key = sprintf("manifests/%s/%s/%s.%s", date('Y'), date('m'), Helper::createUuid(), $extension);
                    // 把文件上传到oss
                    $processedLabelImageUrl = Helper::uploadBase64Image($scanFormContent, $key);
                    // 创建 manifest
                    $manifest = Manifest::create([
                        'temu_url'       => $processedLabelImageUrl,
                        'warehouse_code' => $this->warehouseCode,
                    ]);
                    // 更新 TemuQueryCustomerLabelScanForm
                    $temuQueryBulkScanForm->runEvent('created');
                    $temuQueryBulkScanForm->manifest_id = $manifest->id;
                    $temuQueryBulkScanForm->save();
                } elseif ($res['data']['result']['scanFormStatus'] == self::STATE_FAILED) {
                    // 更新 TemuQueryCustomerLabelScanForm 状态为失败
                    $temuQueryBulkScanForm->runEvent('failed');
                    $temuQueryBulkScanForm->fail_reason = $res['data']['result']['scanFormFailReason'] ?? 'Unknown reason';
                    $temuQueryBulkScanForm->save();
                } elseif ($res['data']['result']['scanFormStatus'] == self::STATE_CREATING) {
                    // 重新分发一个队列
                    ScanFormQuery::dispatch($this->warehouseCode, collect($temuQueryBulkScanForm), $this->batchUuidAndUsers)
                        ->onQueue('temu:scan-form-query')
                        ->delay(now()->addMinutes(5))
                        ->afterCommit(); // 延迟5分钟重新查询
                }
            }
            DB::commit();
        } catch (Throwable $th) {
            DB::rollBack();
            // 飞书通知一下
            TemuNotify::temuScanFormQueryWarn(json_encode([
                'scanFormSn'    => $temuQueryBulkScanForm->scan_form_sn,
                'warehouseCode' => $this->warehouseCode,
            ], JSON_UNESCAPED_UNICODE), $th, $pushType, Feishu::LEVEL_CRITICAL);
        }
    }
}
