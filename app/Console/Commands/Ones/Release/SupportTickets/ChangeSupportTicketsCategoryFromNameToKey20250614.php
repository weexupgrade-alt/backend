<?php

namespace App\Console\Commands\Ones\Release\SupportTickets;

use App\Helper;
use App\SupportTicket;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class ChangeSupportTicketsCategoryFromNameToKey20250614 extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:release:supportTickets:change-support-tickets-category-from-name-to-key-20250614 {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    // @codingStandardsIgnoreLine
    protected $description = '将「工单列表」的分类名称从原值改为 key';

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
     * @return void
     */
    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $save = (int)$this->option('save');
        if (1 == $save) {
            $this->handelMsg('save data');
        } else {
            $this->handelMsg('not save data');
        }

        // 查询主工单数量
        $totalTickets = SupportTicket::query()
            ->where('main_ticket', true)
            ->count();

        $this->handelMsg('total ' . $totalTickets . ' records');

        // 初始化进度条
        $this->output->progressStart($totalTickets);

        // 按 ticket_id 分组，查询每个 ticket_id 的工单
        SupportTicket::query()
            ->where('main_ticket', true)
            ->chunkById(500, function ($tickets) use ($save) {
                /** @var SupportTicket $ticket */
                foreach ($tickets as $ticket) {
                    // 匹配主分类
                    if ($originalCategory = $ticket->getRawOriginal('catgory')) {
                        $categoryKey = self::findCategoryKey($originalCategory);
                        if ($categoryKey) {
                            $ticket->catgory = $categoryKey;
                        }
                    }

                    // 匹配子分类
                    if ($originalSubCategory = $ticket->getRawOriginal('subcatgory')) {
                        $subCategoryKey = self::findCategoryKey($originalSubCategory);
                        if ($subCategoryKey) {
                            $ticket->subcatgory = $subCategoryKey;
                        }
                    }

                    $this->handelMsg('ticket_id ' . $ticket->ticket_id . ' catgory: ' . $ticket->catgory . ' subcatgory: ' . $ticket->subcatgory);
                    if (1 == $save) {
                        $ticket->save();
                    }

                    // 更新进度
                    $this->output->progressAdvance();
                }
            });

        // 完成进度条
        $this->output->progressFinish();
        $this->handelMsg('done');
    }

    public static function findCategoryKey(string $name): ?string
    {
        foreach (SupportTicket::categories() as $key => $category) {
            // 匹配主分类
            /** @psalm-suppress InvalidArrayOffset */
            if ($category['name'] === $name || $category['name_en'] === $name) { /** @phpstan-ignore-line */
                return $key;
            }

            // 匹配子分类
            if (isset($category['subCategories'])) {
                foreach ($category['subCategories'] as $subKey => $subCategory) {
                    /** @psalm-suppress InvalidArrayOffset */
                    if ($subCategory['name'] === $name || $subCategory['name_en'] === $name) { /** @phpstan-ignore-line */
                        return $subKey;
                    }
                }
            }
        }

        return null;
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('tmp', $msg);
    }
}
