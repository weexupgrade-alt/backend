<?php

namespace App\Services\Global\StaticAnalysis\CodeSniffer\Sniffs;

use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Files\File;

class NoChineseHardcodingSniff implements Sniff
{
    public function register()
    {
        return [T_CONSTANT_ENCAPSED_STRING, T_INLINE_HTML];
    }

    public function process(File $phpcsFile, $stackPtr)
    {
        $tokens = $phpcsFile->getTokens();
        $content = $tokens[$stackPtr]['content'];

        // 跳过 tests/ 目录下的文件
        $fileName = $phpcsFile->getFileName();
        if (strpos($fileName, 'tests/') !== false || strpos($fileName, DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR) !== false) {
            return;
        }

        // 跳过注释中的中文
        if ($tokens[$stackPtr]['code'] === T_COMMENT) {
            return;
        }

        // 匹配中文字符（Unicode 范围）
        if (preg_match('/[\x{4e00}-\x{9fa5}]/u', $content)) {
            // 如果是必要性的硬编码，可以使用下面这行方法忽略警告
            // @codingStandardsIgnoreLine
            $error = '检测到中文硬编码，请使用 Helper::trans 翻译多语言';
            $phpcsFile->addError($error, $stackPtr, 'ChineseHardcoding');
        }
    }
}
