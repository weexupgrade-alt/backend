<?php

// 扩展范围函数，处理类似 "100-102" 的范围
function expandRange($value)
{
    // 如果包含 "-" 则处理范围
    if (strpos($value, '-') !== false) {
        list($start, $end) = explode('-', $value);
        return array_map(function ($number) {
            return str_pad($number, 5, '0', STR_PAD_LEFT);
        }, range((string)$start, (string)$end));
    }
    return [$value]; // 返回值本身作为数组
}

// 去除 BOM 字符
function removeBOM($string)
{
    // UTF-8 BOM is \xEF\xBB\xBF
    $bom = "\xEF\xBB\xBF";
    if (substr($string, 0, 3) === $bom) {
        return substr($string, 3); // 移除 BOM
    }
    return $string; // 如果没有 BOM，则返回原字符串
}

// 处理CSV文件的函数
function processCsv($inputFile, $outputFile)
{
    // 打开输入CSV文件
    if (($handle = fopen($inputFile, "r")) === false) {
        die("无法打开输入文件。");
    }

    // 打开输出文件进行写入
    $file = fopen($outputFile, "w");

    // 读取每一行数据
    while (($row = fgetcsv($handle)) !== false) {
        foreach ($row as $cell) {
            if (!empty($cell)) {  // 只处理非空值
                $cell = removeBOM($cell); // 去除 BOM 字符
                $expandedValues = expandRange($cell);
                foreach ($expandedValues as $value) {
                    // 将每个数字写入文件，每个数字后加上换行符
                    fwrite($file, $value . "\n");
                }
            }
        }
    }

    // 关闭文件句柄
    fclose($handle);
    fclose($file);
    echo "处理完成，输出保存至 {$outputFile}\n";
}

// 扩展数据并写入不同的文件
$inputFiles = [
    [
      'inputfile' => 'remoteAzone.csv',
      'outputfile' => 'expanded_data_output-a.txt',
    ],
    [
        'inputfile' => 'remoteBzone.csv',
        'outputfile' => 'expanded_data_output-b.txt',
    ],
    [
        'inputfile' => 'remoteCzone.csv',
        'outputfile' => 'expanded_data_output-c.txt',
    ]
];

// 处理输入文件并分别输出到三个文件
foreach ($inputFiles as $inputFile) {
    processCsv($inputFile['inputfile'], $inputFile['outputfile']);
}

// 合并数据的代码
$fileA = 'expanded_data_output-a.txt';
$fileB = 'expanded_data_output-b.txt';
$fileC = 'expanded_data_output-c.txt';

// 读取每个文件的内容
$dataA = file($fileA, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$dataB = file($fileB, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$dataC = file($fileC, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

// 合并数据（假设三个文件的行数相同）
$maxLength = max(count($dataA), count($dataB), count($dataC));
$mergedData = [];

for ($i = 0; $i < $maxLength; $i++) {
    $row = [];

    // 每个文件的内容按行读取，若某行不存在则填充为空
    $row[] = isset($dataA[$i]) ? $dataA[$i] : '';
    $row[] = isset($dataB[$i]) ? $dataB[$i] : '';
    $row[] = isset($dataC[$i]) ? $dataC[$i] : '';

    $mergedData[] = $row;
}

// 创建或打开CSV文件进行写入
$outputFile = '../fedex_zone.csv';
$output = fopen($outputFile, 'w');

// 写入表头
fputcsv($output, [
    'zonea',
    'zoneb',
    'mountainous'
]);

// 写入数据到CSV
foreach ($mergedData as $row) {
    fputcsv($output, $row);
}

// 关闭文件
fclose($output);

echo "CSV文件已创建：$outputFile\n";
