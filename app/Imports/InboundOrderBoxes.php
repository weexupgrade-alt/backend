<?php

namespace App\Imports;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\ToCollection;
use Vtiful\Kernel\Excel;

/**
 * @package App\Imports
 * 用于入库单批量导入装箱单的解析 和 校验
 */
class InboundOrderBoxes implements ToCollection
{
    /**
     * @param Collection $collection
     */
    public function collection(Collection $collection)
    {
        // 这个方法为空，因为我们直接使用 Excel::toArray() 来获取数据
        // 这个类只是为了满足 Excel::toArray() 的参数要求
    }

    /**
     * 校验装箱单数据
     * @param array $data Excel数据数组，每行格式：[0 => 标识号, 1 => 箱数, 2 => sku, 3 => 单箱数量]
     * @return array 返回一个数组，数组的第一元素表示是否有错误；第二个元素为 $data， 如果有错误，则会附带到里面
     * @throws LogicException
     */
    public function validateBoxData($data)
    {
        if (empty($data)) {
            throw new LogicException('File is empty or has no data rows.');
        }

        $result = true;

        // 逐条校验数据是否正常
        foreach ($data as $index => &$row) {
            $errors = []; // 用于收集这条记录所有的错误；
            $rowIndex = (int)$index + 2; // Excel行号（从2开始，因为第1行是表头）

            // 检查数据完整性
            if (count($row) < 4) {
                $errors[] = Helper::trans("inbound-order-box.import.data-incomplete", ["index" => $rowIndex]);
                continue;
            }

            $identifier = trim($row[0] ?? '');
            $boxCount = trim($row[1] ?? '');
            $sku = trim($row[2] ?? '');
            $quantityPerBox = trim($row[3] ?? '');

            // 检查必填字段
            if (empty($identifier) || !is_numeric($identifier) || $identifier <= 0) {
                $errors[] = Helper::trans("inbound-order-box.import.identifier_bigger_zero", ["index" => $rowIndex]);
            }

            if (empty($boxCount) || !is_numeric($boxCount) || $boxCount <= 0) {
                $errors[] = Helper::trans("inbound-order-box.import.box_count_bigger_zero", ["index" => $rowIndex]);
            }

            if (empty($sku)) {
                $errors[] = Helper::trans("inbound-order-box.import.sku-not-null", ["index" => $rowIndex]);
            } else { // 看 sku 存在； 如果存在，记录下 id , 后面要返回给前端
                /** @psalm-suppress NoInterfaceProperties */
                $commodity = Commodity::query()
                    ->where('user_id', Auth::user()->id)
                    ->where('SKU', $sku)->first();
                if (!$commodity) {
                    $errors[] = Helper::trans("inbound-order-box.import.sku-not-exist", [
                        "index" => $rowIndex,
                        'sku' => $sku,
                    ]);
                } else {
                    $row['id'] = $commodity->id;
                }
            }

            if (empty($quantityPerBox) || !is_numeric($quantityPerBox) || $quantityPerBox <= 0) {
                $errors[] = Helper::trans("inbound-order-box.import.sku-count_bigger_zero", ["index" => $rowIndex]);
            }


            // 按标识号分组，并检查箱数是否一致
            if (!isset($groupedData[$identifier])) {
                $groupedData[$identifier] = [
                    'box_count' => $boxCount,
                    'box_count_rows' => [$rowIndex], // 记录该箱数对应的行号
                    'skus' => [],
                    'rows' => [],
                ];
            } else {
                // 检查同标识号下箱数是否一致
                if ($groupedData[$identifier]['box_count'] != $boxCount) {
                    $previousRows = implode('、', $groupedData[$identifier]['box_count_rows']);
                    $errors[] = Helper::trans("inbound-order-box.import.box-count-must-equal", [
                        "index" => $rowIndex,
                        'boxCount' => $boxCount,
                        'identifier' => $identifier,
                        'previousRows' => $previousRows,
                        'previousRowsCount' => $groupedData[$identifier]['box_count']
                    ]);
                } else {
                    // 箱数一致，添加行号到记录中
                    $groupedData[$identifier]['box_count_rows'][] = $rowIndex;
                }
            }


            // 检查同标识号下SKU是否重复
            if (in_array($sku, $groupedData[$identifier]['skus'])) {
                $errors[] = Helper::trans("inbound-order-box.import.sku-repeated", [
                    "index" => $rowIndex,
                    "identifier" => $identifier,
                    'sku' => $sku,
                ]);
            }
            $groupedData[$identifier]['skus'][] = $sku;
            $groupedData[$identifier]['rows'][] = $rowIndex;

            if (!empty($errors)) {
                $result = false;
                $row[4] = implode("; ", $errors);
            }
        }

        return [$result, $data];
    }


    /**
     * 如果有错误，生成错误Excel并抛出异常
     */
    public function generateErrorExcel($data): ?string
    {
        try {
            // @codingStandardsIgnoreLine
            $headerRow = app()->getLocale() == 'en_US' ? ["*Identifier", "*Box Count", "*SKU", "*SKU Count", "Error"] : ['*标识号', '*箱数', '*SKU', '*单箱数量', '错误原因']; // 表头

            $excelData = [];

            // 遍历所有原始数据行，构建数据
            foreach ($data as $originalRow) {
                // 构建数据行，保留原始数据，第5列显示错误原因
                $row = [
                    $originalRow[0] ?? '', // 标识号
                    $originalRow[1] ?? '', // 箱数
                    $originalRow[2] ?? '', // SKU
                    $originalRow[3] ?? '', // 单箱数量
                    $originalRow[4] ?? '' // 错误原因
                ];

                $excelData[] = $row;
            }

            // 生成Excel文件
            $fileName = 'Inbound_Order_Box_Import_Error' . date('Y-m-d_H-i-s') . '.xlsx';

            $excel = new Excel(['path' => storage_path('app')]);
            $filePath = $excel->fileName($fileName)
                ->header($headerRow)
                ->data($excelData)
                ->output();

            // 上传到OSS
            $ossKey = 'excel_errors/' . date('Y/m/d') . '/' . $fileName;
            $ossUrl = Helper::uploadOss($filePath, $ossKey, 'excel');

            if (!$ossUrl) {
                throw new LogicException('Upload Error Excel Failed');
            }

            // 删除临时文件
            if (file_exists($filePath)) {
                unlink($filePath);
            }

            return Helper::ossUrl($ossUrl);
        } catch (\Exception $e) {
            Helper::writeLog('box_import_error', [
                // @codingStandardsIgnoreLine
                'message' => '生成错误Excel文件失败',
                'error' => $e->getMessage(),
            ]);
            throw new LogicException('Failed to generate error report：' . $e->getMessage());
        }
    }

    /**
     * 按标识号分组数据
     *
     * @param array $data Excel数据数组，每行格式：[0 => 标识号, 1 => 箱数, 2 => sku, 3 => 单箱数量]
     * @return array 按标识号分组的数据
     */
    public function groupDataByIdentifier(array $data): array
    {
        $groupedData = [];

        foreach ($data as $row) {
            $identifier = trim($row[0] ?? '');
            $boxCount = (int) trim($row[1] ?? '');
            $sku = trim($row[2] ?? '');
            $count = (int) trim($row[3] ?? '');
            $id = $row['id'] ?? '';

            // 初始化标识号分组
            if (!isset($groupedData[$identifier])) {
                $groupedData[$identifier] = [
                    'identifier' => $identifier,
                    'box_count' => $boxCount,
                    'items' => []
                ];
            }

            // 添加商品明细
            $groupedData[$identifier]['items'][] = [
                'sku' => $sku,
                'count' => $count,
                'id' => $id,
            ];
        }

        return array_values($groupedData); // 重新索引数组，返回索引数组
    }
}
