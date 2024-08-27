<?php

namespace App\Console\Commands\Sys\Scan;

use App\BulkCommodity;
use App\Commodity;
use App\Helper;
use Illuminate\Console\Command;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use App\Services\Notify\Feishu;

class VerifyOssFileUrl extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:scan:ossFileUrl {--setNull}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检测是否有失效的oss文件链接';

    protected $notFound = [];

    protected $setNull = false;

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        $this->setNull = $this->option('setNull');
        // 小包产品
        Commodity::whereNotNull('image')->chunk(500, function ($commodities) {
            foreach ($commodities as $commodity) {
                $this->verifyUrl($commodity);
            }
        });
        // 大宗产品
        BulkCommodity::whereNotNull('image')->chunk(500, function ($commodities) {
            foreach ($commodities as $commodity) {
                $this->verifyUrl($commodity);
            }
        });

        $count = count($this->notFound);
        if ($count > 0) {
            foreach ($this->notFound as $item) {
                Helper::writeLog('oss-file-not-found', $item);
            }
            $message = "大宗、小包产品图片OSS文件找到{$count}个无效地址，";
            if ($this->setNull) {
                $message .= "并已置空，";
            }
            $message .= "请到日志中查看";
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, [Feishu::TAG_BULK_OUTBOUND_ORDER, Feishu::TAG_OUTBOUND_ORDER]);
        } else {
            Feishu::sendNotifyText('大宗、小包产品图片OSS文件未检测到无效地址', Feishu::LEVEL_INFO, [
                Feishu::TAG_OUTBOUND_ORDER, Feishu::TAG_BULK_OUTBOUND_ORDER
            ]);
        }
    }

    public function verifyUrl($item, $field = 'image')
    {
        $urlfield = $item->getRawOriginal($field);
        if (empty($urlfield)) {
            return;
        }
        $client = new Client(['verify' => false]);
        $originUrl = config('filesystems.disks.oss.domains') . '/' . ltrim($urlfield, '/');
        try {
            $client->get($originUrl);
        } catch (GuzzleException $e) {
            $this->addNotFound($item, $field);
        }
    }

    public function addNotFound($item, $field)
    {
        $data = [
            'class' => get_class($item),
            'id' => $item['id'],
            'created_at' => $item['created_at'],
            'user_id' => $item['user_id'] ?? 0,
            'field' => $field,
            'url' => $item->getRawOriginal($field)
        ];
        $this->notFound[] = $data;
        if ($this->setNull) {
            // 尝试置空不能访问的地址
            try {
                $item[$field] = '';
                $item->save();
            } catch (\Exception $e) {
                $error = [
                    'trace' => $e->getTraceAsString(),
                    'item' => $item
                ];
                Helper::writeLog('oss-file-not-found', $error, 'error');
            }
        }
    }
}
