<?php

namespace App\Console\Commands\Ones\Release\ClearLabelOss;

use App\Models\MigrationLabelImageUrlLogs;
use Illuminate\Console\Command;
use OSS\Credentials\StaticCredentialsProvider;
use OSS\OssClient;

// @codingStandardsIgnoreStart
class ResetLabelOss extends Command
{
    protected $signature = 'one:release:clear-label-oss:reset-label-oss {--prefix=要恢复的路径前缀} {--sqlDate=实例2025-11-01 - 2025-12-01；数据库里面的日志记录，如果要回滚数据库内信息也要回滚}';

    protected $description = '此脚本主要处理，当label 移动到预删除的路径下之后，发现问题需要恢复，则执行此脚本进行回滚，--prefix填写预删除路径的前缀，比如：ready-to-delete-2022';

    private $ossClient;
    private $ossBucket;

    public function initOssClient()
    {
        // 初始化oss库
        $accessKeyId = config('filesystems.disks.oss.access_key');
        $accessKeySecret = config('filesystems.disks.oss.secret_key');
        $endpoint = config('filesystems.disks.oss.endpoint');
        $region = config('filesystems.disks.oss.region');
        $this->ossBucket = config('filesystems.disks.oss.bucket');

        $this->ossClient = new \OSS\OssClient([
            "provider" => new StaticCredentialsProvider($accessKeyId, $accessKeySecret),
            "endpoint" => $endpoint,
            "signatureVersion" => OssClient::OSS_SIGNATURE_VERSION_V4,
            "region" => $region
        ]);
    }

    public function handle()
    {
        $prefix = $this->option('prefix');
        // 判断下 $prefix 这个字符串中是否携带了 '/' 这个字符，如果有的话，则给出提示
        if (strpos($prefix, '/') !== false) {
            $this->error('要回滚的目录 一定不能携带 / 这个字符， 目录名字是什么这里就填什么，请重新输入');
            return;
        }
        $sqlDate = $this->option('sqlDate');
        if (!isset($prefix) || !isset($sqlDate)) {
            $this->error('请提供参数：--prefix 要恢复的路径前缀，--sqlDate 实例2025-11-01 - 2025-12-01');
            return;
        }

        // 初始化oss库
        $this->initOssClient();

        // 开始查询
        $listObjectInfo = $this->ossClient->listObjectsV2($this->ossBucket, [
            'prefix' => $prefix,
            'delimiter' => ''
        ]);
        $objectList = $listObjectInfo->getObjectList();
        if (count($objectList) == 0) {
            $this->info('没有发现需要恢复的object，提供的前缀目录内是空的');
            return;
        }

        // 开始恢复
        $count = count($objectList);
        $this->info('开始恢复，数据总量：' . $count);
        $bar = $this->output->createProgressBar($count);

        foreach ($objectList as $object) {
            $bar->advance();
            $path = $object->getKey();

            try {
                $result = $this->ossClient->doesObjectExist($this->ossBucket, $path);
                if (!$result) {
                    $this->error('不存在！异常oss路径：' . $path);
                    continue;
                }
            } catch (\Exception $e) {
                $this->error('不存在！异常oss路径：' . $path . ' 错误信息：' . $e->getMessage());
                continue;
            }
            // 接下来拼接一下路径，去除path 里面的 $prefix 内容，拼接出来一个新的路径
            $newPath = str_replace($prefix . '/', '', $path);
            $this->info("从 {$path} 路径 回滚至 {$newPath} 路径");
            try {
                // 首先copy oss
                $this->ossClient->copyObject($this->ossBucket, $path, $this->ossBucket, $newPath);
                // 接下来删除 oss
                $this->ossClient->deleteObject($this->ossBucket, $path);
            } catch (\Exception $e) {
                $this->error('复制删除过程异常！异常oss路径：' . $path . '错误信息：' . $e->getMessage());
            }
        }

        $bar->finish();
        echo PHP_EOL;

        // 开始处理数据库内存储的日志情况
        $this->info('开始处理数据库内存储的日志情况');
        // $sqlData 的值为 2025-11-01 - 2025-12-01，现在要提取出来起始时间，查询数据，之后删除数据
        $startTime = explode(' - ', $sqlDate)[0];
        $endTime = explode(' - ', $sqlDate)[1];
        MigrationLabelImageUrlLogs::query()
            ->where('created_at', '>=', $startTime)
            ->where('created_at', '<=', $endTime)
            ->delete();

        $this->info('数据库记录日志处理完毕');
        echo PHP_EOL;
    }
}
// @codingStandardsIgnoreEnd
