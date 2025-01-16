<?php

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

function processFile($inputFilename, $outputFilename)
{
    // 打开文件进行读取
    if (($inputFile = fopen($inputFilename, "r")) !== false) {
        // 打开输出文件进行写入
        if (($outputFile = fopen($outputFilename, "w")) !== false) {
            // 写入表头
            fputcsv($outputFile, [
                'ZipCode',
                'Zone'
            ]);

            // 遍历每一行
            while (($row = fgetcsv($inputFile)) !== false) {
                foreach ($row as $key => $cell) {
                    $cell = removeBOM($cell); // 去除 BOM 字符
                    $row[$key] = $cell;
                }

                // 获取第一列数据
                if (isset($row[0])) {
                    $originalValue = $row[0];

                    // 拆分字符串
                    $parts = explode('-', $originalValue);
                    if (count($parts) == 2) {
                        // 截取前3个字符
                        $part1 = substr($parts[0], 0, 3);
                        $part2 = substr($parts[1], 0, 3);

                        // 判断两个截取的部分是否相同
                        if ($part1 === $part2) {
                            $row[0] = $part1;
                        } else {
                            $row[0] = "$part1-$part2";
                        }
                    }
                }

                // 将处理后的行写回输出文件
                fputcsv($outputFile, $row);
            }

            fclose($outputFile);
        } else {
            echo "无法打开输出文件: $outputFilename\n";
        }

        fclose($inputFile);
    } else {
        echo "无法打开输入文件: $inputFilename\n";
    }
}

$inputFiles = [
    [
      'inputfile' => 'NCPostalZone.csv',
      'outputfile' => '../fedex_zone3.csv',
    ],
    [
        'inputfile' => 'ILPostalZone.csv',
        'outputfile' => '../fedex_zone1.csv',
    ],
    [
        'inputfile' => 'TXPostalZone.csv',
        'outputfile' => '../fedex_zone11.csv',
    ],
    [
        'inputfile' => 'CAPostalZone.csv',
        'outputfile' => '../fedex_zone2.csv',
    ]
];

foreach ($inputFiles as $inputFile) {
    // 调用函数处理文件
    processFile($inputFile['inputfile'], $inputFile['outputfile']);
    echo "CSV文件已创建：{$inputFile['outputfile']}\n";
}
