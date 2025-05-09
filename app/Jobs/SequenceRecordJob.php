<?php

namespace App\Jobs;

use App\Models\SequenceRecord;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class SequenceRecordJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private $key;
    private $sequence_value;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($key, $sequence_value)
    {
        $this->key = $key;
        $this->sequence_value = $sequence_value;
        //
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        DB::beginTransaction();

        try {
            // 避免并发写入问题
            $sequence = SequenceRecord::where('key', $this->key)
                ->lockForUpdate()
                ->first();

            if (!$sequence) {
                SequenceRecord::create([
                    'key' => $this->key,
                    'sequence_value' => $this->sequence_value,
                    'persistent' => SequenceRecord::isPersistent($this->key),
                    'expire_days' => SequenceRecord::getDefaultExpireDays(),
                ]);
            } else {
                if ($sequence->sequence_value < $this->sequence_value) {
                    $sequence->sequence_value = $this->sequence_value;
                    $sequence->save();
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Feishu::sendNotifyText("序列同步异步任务出错<br>key => " . $this->key . "<br>value => " . $this->sequence_value . "<br>error => " . $e->getMessage(), Feishu::LEVEL_ERROR);
            throw $e;
        }
    }
}
