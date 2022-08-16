<?php

namespace App\Jobs;

use App\Helper;
use App\Manifest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CreateManifestsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        Manifest::createManifests();
        Helper::WriteLog('zipto_sales', '[DHL] Manifests Url: 生成成功');
    }

    public function failed($exception)
    {
        if (!($exception instanceof \Exception)) {
            Helper::WriteLog('zipto_sales', "[DHL] Manifests Url: [Not Exception]" . get_class($exception));
        }

        Helper::WriteLog('zipto_sales', '[DHL] Manifests Url: '.$exception->getMessage());
    }
}
