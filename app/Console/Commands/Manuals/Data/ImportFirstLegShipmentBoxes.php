<?php

namespace App\Console\Commands\Manuals\Data;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Inbound\InboundOrderReader;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Vtiful\Kernel\Excel;

// @codingStandardsIgnoreStart
class ImportFirstLegShipmentBoxes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'Data:ImportFirstLegShipmentBoxes {--confirm=0}';
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导入头程箱子信息（大批量数据专用）';

    protected InboundOrderReader $reader;
    protected $warehouseEntry = null;

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->reader = new InboundOrderReader();
        parent::__construct();
    }

    public function commodityQuery()
    {
        return Commodity::query();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        set_time_limit(0);
        gc_enable(); // 开启垃圾回收
        /** @psalm-suppress UndefinedInterfaceMethod */
        DB::connection()->disableQueryLog(); // 禁用
        // excel oss 文件地址
        $confirm = $this->option('confirm') === '1';
        $excelUrl = "https://zipto-stage.oss-cn-hongkong.aliyuncs.com/asyncExcel/2025/06/7a724407-6944-431b-a878-9012b64bd81d.xlsx";
        $userId = 84418; // 用户ID
        // 检查文件是否存在
        // 下载 Excel 内容
        $this->info("开始读取 OSS Excel 文件...");
        $response = Http::get($excelUrl);
        if (!$response->successful()) {
            $this->error("文件无法访问或下载失败：" . $response->status());
            return 1;
        }
        // 临时保存为本地文件
        $tmpPath = storage_path('app/tmp_first_leg_boxes.xlsx');
        file_put_contents($tmpPath, $response->body());
        // 读取 Excel 数据
        $this->info("正在解析 Excel 内容...");
        // 使用持久化的文件路径
        $excel = new Excel(['path' => '']);
        $emptyRowCount = 0; // 用于记录连续空行的数量
        // 校验 sheet 是否存在
        $sheetList = $excel->openFile($tmpPath)
            ->sheetList();
        // 判断sheet是否存在
        if (!in_array(Helper::trans('async.upload-page'), $sheetList)) {
            throw new LogicException(Helper::trans('async.The-format-of-the-uploaded-file-is-incorrect'));
        }

        // ---------- 读取 excel 部分 start ----------
        $excelData = [];
        $data = $excel->openFile($tmpPath)
            // 指定 sheetName ，并且跳过空行
            ->openSheet(Helper::trans('async.upload-page'), Excel::SKIP_EMPTY_ROW);
        // 获取最大列
        $header = $this->reader->header();
        $endColIndex = count($header);
        // 游标的模式获取数据
        while ($row = $excel->nextRow()) {
            // 过滤列
            $row = array_slice($row, 0, $endColIndex);
            // 如果连续存在 10 行空行，则停止读取
            if (count(array_filter($row)) == 0) {
                $emptyRowCount++;
                if ($emptyRowCount >= 10) {
                    break;
                }
            } else {
                $emptyRowCount = 0;
            }
            // 处理每一行数据
            $excelData[] = $row;
        }
        $excelData = collect($excelData);
        $headerRow = array_map(fn($map) => $header[$map] ?? null, $excelData->first());
        $result = [];
        // 处理表头映射
        foreach ($excelData as $rowIndex => $row) {
            if ($rowIndex === 0) {
                continue;
            }
            $rowData = [];
            foreach ($headerRow as $index => $field) {
                if ($field !== null) {
                    $value = $row[$index] ?? null;
                    // 如果值为空字符串，则设置为 null
                    if (trim($value) === '') {
                        $value = null;
                    }
                    $rowData[$field] = $value;
                }
            }
            $rowData['identifier'] = (int)$rowIndex + 1;
            $result[] = $rowData;
        }
        $this->info("共读取到 " . count($result) . " 行箱子数据");
        // 校验数据
        try {
            $result = $this->validatorStructureData($result);
            $this->info("数据格式校验通过，开始校验数据内容...");
            // 校验数据内容
            $result = $this->checkData($result, $userId);
            $this->info("数据内容校验通过，开始导入数据...");
        } catch (LogicException $e) {
            $this->error("数据校验失败: " . $e->getMessage());
            return 1;
        }
        $countOrder = 0;
        DB::transaction(function () use ($confirm, &$countOrder, $result, $userId) {
            if ($confirm) {
                foreach ($result as $readerData) {
                    try {
                        if (!empty($readerData['trackingNumber'])) {
                            $readerData['user_id'] = $userId;
                            $modelName = $this->newEntry();
                            $this->warehouseEntry = new $modelName($readerData);
                            $isTransport = $readerData['is_transport'] ?? false;
                            $this->warehouseEntry->is_transport = $isTransport;
                            $this->warehouseEntry->save();
                        }
                        $count = 0;
                        $item_count = 0;
                        foreach ($readerData['commodities'] as $row) {
                            $boxId = $row['box_id'];
                            $box = $this->warehouseEntry->boxes()->updateOrCreate(['boxId' => $boxId], ['boxId' => $boxId]);
                            $box->items()->create([
                                'commodity_id' => $row['commodity_id'],
                                'count'        => $row['count']
                            ]);
                            //更新入库单商品的总数量
                            $item_count += $row['count'];
                            $count++;
                            $this->info("第 " . ($countOrder + 1) . " 个订单导入第" . $count . "个箱子完成");
                        }
                        // 更新入库单商品的总数量
                        $this->warehouseEntry->item_count += $item_count;
                        $this->warehouseEntry->save();
                    } catch (LogicException $e) {
                        throw new LogicException(Helper::trans("exceptions.common.message", [
                            'message' => $e->getMessage()
                        ]));
                    } catch (Exception $e) {
                        $message = $e->getMessage();
                        $traceText = $e->getTraceAsString();
                        Helper::writeLog('async_excel_writer_log', [$message, $traceText]);
                        throw new Exception(Helper::trans("exceptions.common.message", [
                            'message' => $e->getMessage()
                        ]));
                    }
                    $countOrder++;
                    $this->info("第 " . $countOrder . " 个订单导入完成");
                }
            }
            return true;
        });
        $this->line('导入完成');
        return 0;
    }

    /**
     * User: Yan
     * 校验数据
     * 构造分组
     * 把excel读出来的数据 进行拼装
     * 读出来的数据见 $this->map
     * @throws LogicException
     */
    public function validatorStructureData($readerExcelData): array
    {
        // 构造订单数据
        $ordersData = [];
        $errMsg = '';
        foreach ($readerExcelData as $rowIndex => $rowValue) {
            $rowIndexLen = $this->getExcelRowNumber($rowIndex);
            //构造主订单字段
            if ($rowIndex == 0 || !empty($rowValue['trackingNumber'])) {
                $validator = validator($rowValue, [
                    'trackingNumber'      => 'required|regex:/^[a-zA-Z0-9]+$/',
                    'warehouse_id'        => 'required|string',
                    'is_official_shipper' => 'required|string|in:' . implode(',', $this->boolIs()),
                    'entry_type'          => 'required|string|in:' . implode(',', [
                            '整柜',
                            '散卡',
                            '快递',
                        ]),
                    'load_type'           => 'required_if:entry_type,整柜|nullable|string|in:floor,pallet',
                    'remark'              => 'nullable',
                    'SKU'                 => 'required|regex:/^[a-zA-Z\pN_-]+$/u|max:35|min:5',
                    'count'               => 'required|integer|min:1',
                    'box_id'              => 'required|string||regex:/^[a-zA-Z0-9]+$/',
                ]);
                if ($validator->fails()) {
                    $errMsg .= "Line: $rowIndexLen " . $validator->errors()->first() . "\n";
                }
                if (
                    !$this->supportEntryType(
                        $rowValue['is_official_shipper'] == '是',
                        $this->getEntryType()[$rowValue['entry_type']] ?? ''
                    )
                ) {
                    $errMsg .= $rowIndexLen . "行不支持扣费的头程类型" . "\n";
                }
                if (
                    ('full' == ($this->getEntryType()[trim($rowValue['entry_type'])] ?? null))
                    && (empty($rowValue['load_type']))
                ) {
                    $errMsg .=
                        "Line: $rowIndexLen 发货类型为「整柜」时，整柜装载类型不能为空" . "\n";
                }
                $ordersData[] = [
                    'trackingNumber'      => $rowValue['trackingNumber'],
                    'warehouse_id'        => $rowValue['warehouse_id'],
                    'is_official_shipper' => trim($rowValue['is_official_shipper']) === '是',
                    'entry_type'          => $this->getEntryType()[trim($rowValue['entry_type'])] ?? null,
                    'load_type'           => $rowValue['load_type'] ?? null,
                    'remark'              => $rowValue['remark'],
                    'SKU'                 => $rowValue['SKU'],
                    'count'               => $rowValue['count'],
                    'box_id'              => $rowValue['box_id'],
                    'identifier'          => $rowIndexLen,
                ];
            }

            //构造产品字段
            if ($rowValue['SKU']) {
                $validator = validator($rowValue, [
                    'SKU'    => 'required|regex:/^[a-zA-Z\pN_-]+$/u|max:35|min:5',
                    'count'  => 'required|integer|min:1',
                    'box_id' => 'required|string||regex:/^[a-zA-Z0-9]+$/',
                ]);
                if ($validator->fails()) {
                    $errMsg .= "Line: $rowIndexLen " . $validator->errors()->first() . "\n";
                }
                $ordersData[array_key_last($ordersData)]['commodities'][] = [
                    'SKU'    => $rowValue['SKU'],
                    'count'  => $rowValue['count'],
                    'box_id' => $rowValue['box_id'],
                ];
            }
        }
        if ($errMsg) {
            throw new LogicException($errMsg);
        }
        return $ordersData;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/20
     * @param int $rowIndex
     * @return int 获取excel对应数据行数
     * 获取excel对应数据行数
     * excel行数从1开始 除去表头，所以要加2
     */
    public function getExcelRowNumber(int $rowIndex): int
    {
        return $rowIndex + 2;
    }

    private function boolIs(): array
    {
        return [
            '是', '否'
        ];
    }

    /**
     * User: Yan
     * DateTime: 2024/12/15
     * @param $isOfficial
     * @param $entryType
     * @return bool
     * 判断是否支持扣费的头程类型
     */
    public function supportEntryType($isOfficial, $entryType): bool
    {
        $types = [
            'partly',
            'full',
        ];

        if (!$isOfficial) {
            $types[] = 'express';
        }

        return in_array($entryType, $types);
    }

    private function getEntryType(): array
    {
        return [
            '整柜' => 'full',
            '散卡' => 'partly',
            '快递' => 'express',
        ];
    }

    /**
     * 产品数据校验方法
     * 4. warehouse_id 是否存在 并且获取 warehouse_id 的 id 赋值
     * 5. 查看SKU 是否对与当前用户存在
     * @param array $readerExcelData 读取的 Excel 数据
     * @param int $userId
     * @param bool $isReview 是否是复查
     * @return array
     * @throws LogicException
     */
    public function checkData(array $readerExcelData, int $userId, bool $isReview = false): array
    {
        $errors = [];
        $readerExcelDataOriginal = $readerExcelData;// Excel 原文
        // 获取当前语言
        // 2.1 条码｜SKU 导入的数据是否存在重复
        // 提取导入数据中的 barCode / SKU
        $warehouses = array_column($readerExcelData, 'warehouse_id');
        // $warehouses 移除 null
        $warehouses = array_filter($warehouses, fn($code) => $code !== null && $code !== '');
        $warehouses = array_unique($warehouses);
        //$readerExcelData[]['commodities'] 下的SKU
        $skus = array_reduce($readerExcelData, function ($carry, $row) {
            if (isset($row['commodities']) && is_array($row['commodities'])) {
                foreach ($row['commodities'] as $commodity) {
                    if (!empty($commodity['SKU'])) {
                        $carry[] = trim($commodity['SKU']);
                    }
                }
            }
            return array_unique($carry);
        }, []);
        // 构建错误信息
        // 2.2 条码｜SKU 数据库中是否存在重复
        // 从主服务获取数据 [hash,skuList,barCodeList]
        $fetchMainServiceCheckDataWhere = [
            'skus'       => $skus,
            'warehouses' => $warehouses,
        ];
        $checkData = $this->reader->checkData($userId, $fetchMainServiceCheckDataWhere);
        if (empty($checkData)) {
            throw new LogicException(trans('checkData-empty'));
        }
        foreach ($readerExcelData as &$row) {
            $row['user_id'] = (string)$userId;
            // SKU 是否存在检查 并且 赋值 commodity_id
            if (!empty($row['commodities'])) {
                foreach ($row['commodities'] as &$commodity) {
                    $commodity['SKU'] = isset($commodity['SKU']) ? trim($commodity['SKU']) : '';
                    if (!empty($checkData['skus'][$commodity['SKU']])) {
                        $commodity['commodity_id'] = (string)$checkData['skus'][$commodity['SKU']];
                    } else {
                        $errors[] = 'Line ' . $row["identifier"] . ' ，SKU ' . $commodity['SKU'] . ' 不存在';
                    }
                }
            }
            // warehouse_id 是否存在检查
            if (isset($row['warehouse_id']) && $row['warehouse_id'] != null) {
                $row['warehouse_id'] = trim($row['warehouse_id']);
                if (!empty($row['warehouse_id']) && !empty($checkData['warehouseList'][$row['warehouse_id']])) {
                    $row['warehouse_id'] = (string)$checkData['warehouseList'][$row['warehouse_id']];
                } else {
                    $errors[] = trans('warehouse-commodities.warehouse-not-found', [
                        'warehouse_id' => $row['warehouse_id']
                    ]);
                }
            }
        }
        if (!empty($errors)) {
            throw new LogicException(implode("\n", array_map('strval', array_unique($errors))));
        }
        // 已经检查完毕没有问题，复查一次 hash 是否正确
        $checkDataReview = $this->reader->checkData($userId, $fetchMainServiceCheckDataWhere);

        // 如果 hash 不一致，说明数据有变更，需要重新校验
        if ($checkData['hash'] !== $checkDataReview['hash'] && !$isReview) {
            $this->checkData($readerExcelDataOriginal, $userId, true);
        }
        return $readerExcelData;
    }

    public function newEntry()
    {
        return InboundOrder::class;
    }
}
// @codingStandardsIgnoreEnd
