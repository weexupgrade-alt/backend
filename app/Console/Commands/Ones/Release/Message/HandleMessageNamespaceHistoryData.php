<?php

namespace App\Console\Commands\Ones\Release\Message;

use App\Message;
use Illuminate\Console\Command;

class HandleMessageNamespaceHistoryData extends Command
{
    protected $signature = 'one:release:message:handle-message-namespace-history-data {--type=1}';

    protected $description = '处理站内信数据库字段，修改历史数据的 namespace 字段';

    public function handle()
    {
        // 要处理多个历史字段，首先来进行一个筛选
        // 此处不包含事务了，每次的数据处理都能实时的写入到数据库内
        // 先处理最近一年的数据，一年之前以及更久的数据，慢慢来跑
        $type = $this->option('type');

        if (!in_array($type, ["1", "2"])) {
            $this->error('请传递正确的 type');
            return 0;
        }
        $query = Message::query();
        if ($type == '1') {
            // 拿出来近一月的数据
            $query->where('created_at', '>=', now()->subMonth()->startOfDay());
        } else {
            $query->where('created_at', '<=', now()->subMonth()->startOfDay());
        }
        $count = $query->count();

        $bar = $this->output->createProgressBar($count);
        $query->chunkById(1500, function ($items) use (&$bar) {
            foreach ($items as $item) {
                $template = $item->template;
                // 拿取对应模版的 group
                $config = config('message_template.' . $template);
                if (!empty($config['group'])) {
                    $item->namespace = $config['group'];
                } else {
                    $item->namespace = 'main';
                }
                // 如果模型值有变动，那么则进行保存
                if ($item->isDirty()) {
                    $item->save();
                }
                $bar->advance();
            }
        });

        $bar->finish();
        echo PHP_EOL;
        return 1;
    }
}
