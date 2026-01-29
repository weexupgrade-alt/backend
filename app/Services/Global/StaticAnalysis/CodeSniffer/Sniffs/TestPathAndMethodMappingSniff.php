<?php

namespace App\Services\Global\StaticAnalysis\CodeSniffer\Sniffs;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

class TestPathAndMethodMappingSniff implements Sniff
{
    /**
     * 标记是否已经处理过，避免重复执行。
     *
     * @var array<string, bool>
     */
    private array $processed = [];

    public function register()
    {
        return [T_OPEN_TAG];
    }

    public function process(File $phpcsFile, $stackPtr)
    {
        $fileName = $phpcsFile->getFilename();
        if (isset($this->processed[$fileName])) {
            return;
        }
        $this->processed[$fileName] = true;

        $normalizedPath = str_replace('\\', '/', $fileName);
        if (!preg_match('#/tests/(Feature|Unit)/(.+)$#', $normalizedPath, $matches)) {
            return;
        }

        if (pathinfo($fileName, PATHINFO_EXTENSION) !== 'php') {
            return;
        }

        $relativeTestPath = $matches[2];
        $projectRoot = substr($normalizedPath, 0, strpos($normalizedPath, '/tests/'));
        $expectedAppRelative = preg_replace('/Test\.php$/', '.php', $relativeTestPath);
        if ($expectedAppRelative === $relativeTestPath) {
            // 兜底处理未按 *Test.php 命名的测试文件
            if (substr($expectedAppRelative, -4) !== '.php') {
                $expectedAppRelative .= '.php';
            }
        }

        $expectedAppPath = $projectRoot . '/app/' . $expectedAppRelative;

        if (!file_exists($expectedAppPath)) {
            // 若同名文件存在于 app 其他子目录，尝试按文件名兜底匹配
            $basename = basename($expectedAppRelative);
            $candidates = [];
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($projectRoot . '/app/', \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $fileInfo) {
                if ($fileInfo->getFilename() === $basename) {
                    $candidates[] = $fileInfo->getPathname();
                }
            }
            if (count($candidates) === 1) {
                $expectedAppPath = $candidates[0];
                $expectedAppRelative = ltrim(str_replace($projectRoot . '/app/', '', $expectedAppPath), '/');
            } else {
                $error = sprintf('Test file should map to an app file with the same relative path, missing: %s', $expectedAppRelative);
                $phpcsFile->addError($error, $stackPtr, 'AppFileMissing');
                return;
            }
        }

        $appMethods = $this->getAppMethodNames($expectedAppPath);
        $this->checkTestMethods($phpcsFile, $appMethods, $stackPtr, $expectedAppRelative);
    }

    /**
     * 获取被测类中的方法名列表（小写）。
     *
     * @param string $appPath
     * @return array<int, string>
     */
    private function getAppMethodNames(string $appPath): array
    {
        $content = @file_get_contents($appPath);
        if ($content === false) {
            return [];
        }

        $tokens = token_get_all($content);
        $methods = [];

        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (!is_array($token) || $token[0] !== T_FUNCTION) {
                continue;
            }

            $j = $i + 1;
            while ($j < $count && is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $j++;
            }

            if ($j < $count && $tokens[$j] === '&') {
                $j++;
            }

            while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }

            if ($j < $count && is_array($tokens[$j])) {
                $functionName = $tokens[$j][1];
                if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $functionName) === 1) {
                    $methods[] = strtolower($functionName);
                }
            }
        }

        return $methods;
    }

    /**
     * 校验测试方法是否能在对应 app 文件中匹配到方法。
     *
     * @param File   $phpcsFile
     * @param array<int, string> $appMethods
     * @param int    $stackPtr
     * @param string $expectedAppRelative
     * @return void
     */
    private function checkTestMethods(File $phpcsFile, array $appMethods, int $stackPtr, string $expectedAppRelative): void
    {
        if (empty($appMethods)) {
            return;
        }
        $lookup = array_flip($appMethods);

        $tokens = $phpcsFile->getTokens();
        foreach ($tokens as $ptr => $token) {
            if ($token['code'] !== T_FUNCTION) {
                continue;
            }

            $declarationName = $phpcsFile->getDeclarationName($ptr);
            if ($declarationName === null || stripos($declarationName, 'test') !== 0) {
                continue;
            }

            $targetMethod = $this->normalizeTestMethodName($declarationName);
            if ($targetMethod === '') {
                continue;
            }

            $targetMethodLower = strtolower($targetMethod);
            if ($targetMethodLower !== 'handle' && strpos($targetMethodLower, 'handle') === 0 && isset($lookup['handle'])) {
                // allow command tests named testHandleWhenX to map to handle
                $targetMethodLower = 'handle';
            }

            if (!isset($lookup[$targetMethodLower])) {
                $error = sprintf('Test method %s should map to %s::%s after stripping prefixes/suffixes', $declarationName, $expectedAppRelative, $targetMethod);
                $phpcsFile->addError($error, $ptr, 'AppMethodMissing');
            }
        }
    }

    /**
     * 将测试方法名转换为被测方法名：去掉 test 前缀及 Success/Fail/When*\/With* 等后缀，并转为驼峰首字母小写。
     *
     * @param string $testMethod
     * @return string
     */
    private function normalizeTestMethodName(string $testMethod): string
    {
        $name = preg_replace('/^test/', '', $testMethod);
        if ($name === null || $name === '') {
            return '';
        }

        $patterns = [
            '/(Success|Fail|Failure|Error|Request)$/',
            '/(Success|Fail|Failure|Error|Request|When|With)[A-Z].*$/',
        ];

        foreach ($patterns as $pattern) {
            $name = preg_replace($pattern, '', $name);
            if ($name === null) {
                return '';
            }
        }

        $name = strtolower(substr($name, 0, 1)) . substr($name, 1);
        return strtolower($name);
    }
}
