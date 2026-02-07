<?php

namespace App\Console\Commands\Sys\Charge;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Imports\AutoOutboundImport;
use App\OutboundOrder;
use App\PackingMaterial;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * 每天早上根据业务给的表格，对符合条件的订单进行自动出库
 * 流程：
 * 1. 接受一个文件地址，把文件下载下来。 这个文件的模板来自这里：https://github.com/zipto/backend-app/issues/4885#issuecomment-3323918877
 * 2. 解析文件，得到订单的匹配条件，进行必要的校验
 * 3. 根据条件查询订单，进行自动出库
 */

// @codingStandardsIgnoreStart
class AutoOutboundEveryday extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'auto-outbound-everyday {--file=} {--verify=false}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Everyday Morning Auto Outbound';

    /**
     * 检查商品是否存在
     * @param string|null $barcode
     * @return bool
     */
    public function checkCommodity(?string $barcode): bool
    {
        if (empty($barcode)) {
            return true; // 空条码认为是有效的（可选字段）
        }

        $commodity = Commodity::where('barCode', trim($barcode))->first();
        if (!$commodity) {
            $this->error('条码为' . trim($barcode) . '的商品不存在');
            return false;
        }
        return true;
    }

    /**
     * 检查包材是否存在
     * @param string|null $packingName
     * @return bool
     */
    public function checkPackingMaterial(?string $packingName): bool
    {
        if (empty($packingName)) {
            return true; // 包材可选
        }

        $material = PackingMaterial::where('chinese_name', $packingName)->first();
        if (!$material) {
            $this->error('包材为' . $packingName . '的包材不存在');
            return false;
        }
        return true;
    }


    /**
     * 校验基本信息的数值类型和尺寸完整性
     * @param array $row Excel行数据
     * @param int $rowNumber 行号（用于错误提示）
     * @return bool 校验结果
     */
    public function validateBasicInfo(array $row, int $rowNumber): bool
    {
        $isValid = true;

        // 校验基本信息的数值类型（重量、长、宽、高）
        foreach ([0, 1, 2, 3] as $colIndex) {
            $value = $row[$colIndex] ?? null;
            if (!empty($value) && !is_numeric($value)) {
                $fieldNames = ['重量', '长度', '宽度', '高度'];
                $this->error("第{$rowNumber}行：{$fieldNames[$colIndex]}必须为数字，当前值为{$value}");
                $isValid = false;
            }
        }

        // 校验长宽高必须同时填写或同时不填写
        $length = $row[1] ?? null;
        $width = $row[2] ?? null;
        $height = $row[3] ?? null;

        $dimensionValues = [$length, $width, $height];
        $filledCount = count(array_filter($dimensionValues, function($value) {
            return !empty($value) && trim($value) !== '';
        }));

        if ($filledCount > 0 && $filledCount < 3) {
            $this->error("第{$rowNumber}行：长度、宽度、高度必须同时填写或同时不填写");
            $isValid = false;
        }

        return $isValid;
    }

    /**
     * 校验条码和数量
     * @param array $row Excel行数据
     * @param int $rowNumber 行号（用于错误提示）
     * @return bool 校验结果
     */
    public function validateBarcodeAndQuantity(array $row, int $rowNumber): bool
    {
        $isValid = true;
        $hasValidBarcode = false;

        // 校验条码和数量（4组：5-6, 7-8, 9-10, 11-12）
        for ($i = 0; $i < 4; $i++) {
            $barcodeIndex = 5 + ($i * 2); // 5, 7, 9, 11
            $quantityIndex = $barcodeIndex + 1; // 6, 8, 10, 12

            $barcode = $row[$barcodeIndex] ?? null;
            $quantity = $row[$quantityIndex] ?? null;

            if (!empty($barcode)) {
                // 校验条码存在性
                if (!$this->checkCommodity($barcode)) {
                    $isValid = false;
                }

                // 校验数量
                if (empty($quantity) || !is_numeric($quantity) || $quantity <= 0) {
                    $this->error("第{$rowNumber}行：条码{$barcode}的数量必须为正整数，当前值为{$quantity}");
                    $isValid = false;
                } else {
                    $hasValidBarcode = true;
                }
            }
        }

        // 校验必须至少有一个有效条码
        if (!$hasValidBarcode) {
            $this->error("第{$rowNumber}行：必须至少有一个条码和对应数量");
            $isValid = false;
        }

        return $isValid;
    }

    /**
     * 验证原始数据
     * @param array $rawData
     * @return bool
     */
    public function validateRawData(array $rawData): bool
    {
        $isValid = true;

        foreach ($rawData as $index => $row) {
            $rowNumber = (int)$index + 2; // +2 因为数组从0开始，且去掉了表头
            // $this->line("正在校验第{$rowNumber}行数据");

            // 校验基本信息
            if (!$this->validateBasicInfo($row, (int)$rowNumber)) {
                $isValid = false;
            }

            // 校验包材
            $packingMaterial = $row[4] ?? null;
            if (!$this->checkPackingMaterial($packingMaterial)) {
                $isValid = false;
            }

            // 校验条码和数量
            if (!$this->validateBarcodeAndQuantity($row, (int)$rowNumber)) {
                $isValid = false;
            }
        }

        return $isValid;
    }

    /**
     * Execute the console command.
     * @throws LogicException
     */
    public function handle(): int
    {
        $file = $this->option('file');
        $verify = (bool)$this->option('verify');

        if (!$file) {
            $this->error('请指定文件路径');
            return -1;
        }

        // 1. 下载和解析Excel文件
        // $this->info('正在下载并解析Excel文件...');
        try {
            if (is_string($file)) {
                Storage::put("auto_outbound_order.xlsx", file_get_contents($file));
            } else {
                throw new \Exception('Invalid file parameter');
            }
        } catch (\Exception $e) {
            $this->error('文件下载失败: ' . $e->getMessage());
            return -2;
        }

        // 2. 直接解析Excel数据
        $sheets = Excel::toArray(new AutoOutboundImport(), storage_path('app/auto_outbound_order.xlsx'));
        $rawData = $sheets[0];

        // 去掉表头
        array_shift($rawData);

        // 过滤掉完全为空的行
        $rawData = array_filter($rawData, function ($row) {
            return !empty(array_filter($row, function ($cell) {
                return !is_null($cell) && trim($cell) !== '';
            }));
        });

        if (empty($rawData)) {
            $this->error('文件中没有有效数据');
            Storage::delete("auto_outbound_order.xlsx");
            return -3;
        }

        $this->info("共读取到 " . count($rawData) . " 条数据");

        // 3. 数据校验
        $this->info('开始数据校验...');
        if (!$this->validateRawData($rawData)) {
            $this->error('数据校验失败');
            Storage::delete("auto_outbound_order.xlsx");
            return -4;
        }
        $this->info('数据校验通过');

        if($verify === true) {
            // 仅验证模式，退出程序
            Storage::delete("auto_outbound_order.xlsx");
            return 0;
        }

        // 4. 处理每条数据
        $bar = $this->output->createProgressBar(count($rawData));
        $bar->start();

        $processedCount = 0;
        $skippedCount = 0;

        foreach ($rawData as $index => $row) {
            $bar->advance();

            try {
                $this->processRow((int)$index + 1, $row, $processedCount, $skippedCount);
            } catch (\Exception $e) {
                $this->newLine();
                $this->error("处理第 " . ((int)$index + 1) . " 行时发生错误: " . $e->getMessage());
                Helper::writeLog('auto-outbound-for-users', "Error processing row " . ((int)$index + 1) . ": " . $e->getMessage());
                $skippedCount++;
            }
        }

        $bar->finish();
        $this->newLine(2);

        // 5. 输出处理结果
        $this->info("处理完成！");
        $this->info("成功处理: {$processedCount} 个项目");
        $this->info("跳过处理: {$skippedCount} 个项目");

        // 6. 清理临时文件
        Storage::delete("auto_outbound_order.xlsx");

        return 0;
    }

    /**
     * 处理单行数据
     * @param int $rowNumber
     * @param array $row
     * @param int $processedCount
     * @param int $skippedCount
     * @return void
     */
    private function processRow(int $rowNumber, array $row, int &$processedCount, int &$skippedCount): void
    {
        // 解析行数据
        $queryCondition = $this->parseRowToCondition($row);

        if (empty($queryCondition['commodities'])) {
            Helper::writeLog('auto-outbound-for-users', "Row {$rowNumber}: No valid commodities found");
            $skippedCount++;
            return;
        }

        // 查找匹配的订单
        $matchedOrders = $this->findMatchingOrders($queryCondition);

        if ($matchedOrders->isEmpty()) {
            Helper::writeLog('auto-outbound-for-users', "Row {$rowNumber}: No matching orders found for condition: " . json_encode($queryCondition));
            $skippedCount++;
            return;
        }

        Helper::writeLog('auto-outbound-for-users', "Row {$rowNumber}: Found " . $matchedOrders->count() . " matching orders");

        // 处理每个匹配的订单
        $matchedOrders->each(function ($order) use ($queryCondition, &$processedCount, $rowNumber, &$skippedCount) {
            try {
                $this->processOrder($order, $queryCondition);
                $processedCount++;
            } catch (\Exception $e) {
                $this->newLine();
                $this->error("处理第 " . ($rowNumber + 1) . " 行时发生错误: " . $e->getMessage() . "; 订单编号：{$order->orderId}");
                Helper::writeLog('auto-outbound-for-users', "Error processing row " . ($rowNumber + 1) . ": " . $e->getMessage() . "; 订单编号：{$order->orderId}");
                $skippedCount++;
            }
        });
    }

    /**
     * 将行数据解析为查询条件
     * @param array $row
     * @return array
     */
    private function parseRowToCondition(array $row): array
    {
        $commodities = [];

        // 解析4组条码数据（5-6, 7-8, 9-10, 11-12）
        for ($i = 0; $i < 4; $i++) {
            $barcodeIndex = 5 + ($i * 2); // 5, 7, 9, 11
            $quantityIndex = $barcodeIndex + 1; // 6, 8, 10, 12

            $barcode = $row[$barcodeIndex] ?? null;
            $quantity = $row[$quantityIndex] ?? null;

            if (!empty($barcode) && !empty($quantity) && $quantity > 0) {
                $commodities[] = [
                    'barCode' => trim($barcode),
                    'count' => (int) $quantity
                ];
            }
        }

        return [
            'commodities' => $commodities,
            'actual_weight' => $row[0] ?? null, // 重量
            'actual_length' => $row[1] ?? null, // 长度
            'actual_width' => $row[2] ?? null,  // 宽度
            'actual_height' => $row[3] ?? null, // 高度
            'package_material_name' => $row[4] ?? null, // 包材
        ];
    }

    /**
     * 查找匹配的订单
     * @param array $condition
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function findMatchingOrders(array $condition)
    {
        // 1. 基础查询条件
        $query = OutboundOrder::query()
            ->where('state', 'sorted')
            ->where('warehouse_id', 1)
            ->where('created_at', '>=', now()->subMonth())
            ->where('order_type', '!=', OutboundOrder::TYPE_TRANSFER);

        // 2. 根据第一个条码进行初步筛选
        if (!empty($condition['commodities'])) {
            $firstBarcode = $condition['commodities'][0]['barCode'];
            $query->whereHas('items', function ($itemQuery) use ($firstBarcode) {
                $itemQuery->where('created_at', '>=', now()->subMonth())
                    ->whereHas('commodity', function ($commodityQuery) use ($firstBarcode) {
                    $commodityQuery->where('barCode', $firstBarcode);
                });
            });
        }

        $orders = $query->get();

        // 3. 精确匹配所有条件
        return $orders->filter(function (OutboundOrder $order) use ($condition) {
            return $this->isOrderMatching($order, $condition);
        });
    }

    /**
     * 检查订单是否匹配条件
     * @param OutboundOrder $order
     * @param array $condition
     * @return bool
     */
    public function isOrderMatching($order, array $condition): bool
    {
        $commodities = $condition['commodities'];

        // 检查商品数量是否匹配
        if ($order->items->count() !== count($commodities)) {
            return false;
        }

        // 检查每个商品和数量是否匹配
        foreach ($commodities as $commodity) {
            $matchedItem = $order->items->first(function ($item) use ($commodity) {
                return $item->commodity->barCode === $commodity['barCode']
                    && $item->count == $commodity['count'];
            });

            if (!$matchedItem) {
                return false;
            }
        }

        return true;
    }

    /**
     * 处理单个订单
     * @param OutboundOrder $order
     * @param array $condition
     * @return void
     */
    public function processOrder(OutboundOrder $order, array $condition): void
    {
        Helper::writeLog('auto-outbound-for-users', "Processing order: {$order->orderId}");

        try {
            // 1. 设置实际重量
            if (!empty($condition['actual_weight'])) {
                $order->actual_weight = $condition['actual_weight'];
            }

            // 2. 设置实际尺寸并进行校正
            $actualLength = $condition['actual_length'];
            $actualWidth = $condition['actual_width'];
            $actualHeight = $condition['actual_height'];

            if ($actualLength && $actualWidth && $actualHeight) {
                // 尺寸校正
                if (!Helper::isDimensionsCorrect($actualLength, $actualWidth, $actualHeight)) {
                    [$actualLength, $actualWidth, $actualHeight] = Helper::dimensionsCorrect($actualLength, $actualWidth, $actualHeight);
                }

                $order->actual_length = $actualLength;
                $order->actual_width = $actualWidth;
                $order->actual_height = $actualHeight;
            }

            // 3. 处理包材
            $packageMaterialName = $condition['package_material_name'];
            if (!empty($packageMaterialName)) {
                $this->applyPackingMaterial($order, $packageMaterialName, $condition);
            }

            // 4. 转换物流渠道
            $this->transferShippingChannel($order, $condition);

            // 5. 设置扫描时间和单位
            $order->scan_order_at = now()->toDateTimeString();
            $order->dimension_unit = 'cm';

            // 6. 保存订单
            $order->save();

            // 7. 触发状态变更事件（扫描出库）
            if ($order->canRunEvent('check_finish')) {
                $order->runEvent('check_finish');
                Helper::writeLog('auto-outbound-for-users', "Order {$order->orderId} scanned out successfully");
            }
        } catch (\Exception $e) {
            Helper::writeLog('auto-outbound-for-users', "Error processing order {$order->orderId}: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * 应用包材设置
     * @param OutboundOrder $order
     * @param string $packageMaterialName
     * @param array $condition
     * @return void
     */
    public function applyPackingMaterial(OutboundOrder $order, string $packageMaterialName, array $condition): void
    {
        $material = PackingMaterial::where('chinese_name', $packageMaterialName)->first();
        if (!$material) {
            Helper::writeLog('auto-outbound-for-users', "Packing material not found: {$packageMaterialName}");
            return;
        }

        Helper::writeLog('auto-outbound-for-users', "Applying packing material: {$packageMaterialName} for order: {$order->orderId}");

        $order->packing_charge = $material->charge;
        $order->actual_height = $material->height;
        $order->actual_width = $material->width;
        $order->actual_length = $material->length;
        $order->package_id = $material->id;

        // 计算总重量 = 包材重量 + 商品重量
        if (!empty($condition['actual_weight'])) {
            $order->actual_weight = $condition['actual_weight'];
        } else {
            $totalWeight = $material->weight;
            $order->items->each(function ($item) use (&$totalWeight) {
                $totalWeight += ($item->count * $item->commodity->weight);
            });
            $order->actual_weight = $totalWeight;
        }
    }

    /**
     * 转换物流渠道
     * @param OutboundOrder $order
     * @param array $condition
     * @return void
     */
    public function transferShippingChannel(OutboundOrder $order, array $condition): void
    {
        if ($order->isThird()) {
            return;
        }

        $weight = $order->actual_weight;
        $shippingChannelTransform = $order->shippingChannelTransform(scanParams: [
            'width' => $condition['actual_width'],
            'length' => $condition['actual_length'],
            'height' => $condition['actual_height'],
            'weight' => $weight,
        ]);

        if ($shippingChannelTransform && $shippingChannelTransform['transformed']) {
            $order->shipping_channel_key = $shippingChannelTransform['charge_shipping_channel'];
            $meta = ['shipping_channel_transform' => $shippingChannelTransform];
            $order->meta = $order->meta ? array_merge($order->meta, $meta) : $meta;
            Helper::writeLog('auto-outbound-for-users', "Shipping channel transformed for order: {$order->orderId}");
        }
    }
}

// @codingStandardsIgnoreEnd
