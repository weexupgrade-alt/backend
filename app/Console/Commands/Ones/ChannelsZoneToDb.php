<?php

namespace App\Console\Commands\Ones;

use App\ShippingChannel;
use Illuminate\Console\Command;
use App\Models\ChannelsZoneTable;
use Illuminate\Console\ConfirmableTrait;

// @codingStandardsIgnoreStart
class ChannelsZoneToDb extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:channels-zone-to-db {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动把指定渠道分区表csv数据表更到数据库表channels_zone_table';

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
        // 生产环境时会进行确认询问
        if (!$this->confirmToProceed()) {
            return 0;
        }
        $save = (int)$this->option('save');
        $isSave = 1 == $save;
        $path = config_path() . '/shipping/zone_tables/';
        $files = [
            'uniuni_zone1.csv' => [
                [
                    'key' => 'UNIUNI',
                    'warehouse_id' => 1,
                ],
            ],
            'uniuni_zone2.csv' => [
                [
                    'key' => 'UNIUNI',
                    'warehouse_id' => 2,
                ],
            ],
            'uniuni_zone11.csv' => [
                [
                    'key' => 'UNIUNI',
                    'warehouse_id' => 11,
                ],
            ],
        ];
        foreach ($files as $f => $v) {
            $newFile = $path . $f;
            $csvZoneTables = ShippingChannel::readCsv($newFile);
            if ($csvZoneTables) {
                foreach ($v as $channel ) {
                    $zoneTableInfo = ChannelsZoneTable::query()->where([
                        'key' => $channel['key'],
                        'warehouse_id' => $channel['warehouse_id'],
                    ])->first();
                    if ($zoneTableInfo) {
                        $this->line($channel['key'] . ',warehouse_id=' . $channel['warehouse_id'] . ',需要更新最新zone_table');
                        if ($isSave) {
                            $zoneTableInfo->zone_table = $csvZoneTables;
                            $zoneTableInfo->save();
                            $this->line($channel['key'] . ',warehouse_id=' . $channel['warehouse_id'] . ',zone_table 已更新到最新数据');
                        }
                    }
                }
            }
        }
        return 1;
    }
}
// @codingStandardsIgnoreEnd
