<?php

namespace App\Console\Commands\Ones;

use App\BackendTask;
use App\InboundOrder;
use App\Manifest;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\Models\RobotOrderJobTask;
use App\Models\RobotPutawayJobTask;
use App\Models\TruckDeliveryOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderPickingBatch;
use Carbon\Carbon;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\AuditableObserver;

class TranslateDataAbsolutePathToRelativePath extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:translate-data-absolute-path-to-relative-path
                            {--type= : deal 处理, rollback 回滚, check 检查}
                            {--model= : 指定处理的模型}
                            {--month= : 指定处理的月数}
                            {--mtype= :  before 处理之前的数据, after 处理之后的数据}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '处理数据库中的绝对路径，将其转换为相对路径';

    protected array $dealModels = [
        'outbound_order_delivery_boxes' => 'dealOutboundOrderDeliveryBoxes',
        'robot_order_job_tasks' => 'dealRobotOrderJobTasks',
        'robot_putaway_job_tasks' => 'dealRobotPutAwayJobTasks',
        'inbound_orders' => 'dealInboundOrders',
        'truck_delivery_orders' => 'dealTruckDeliveryOrders',
        'backend_task' => 'dealBackendTask',
        'outbound_order_deliveries' => 'dealOutboundOrderDeliveries',
        'outbound_order_picking_batches' => 'dealOutboundOrderPickingBatches',
        'manifests' => 'dealManifests',
        'outbound_order_delivery_item_new_barcodes' => 'dealOutboundOrderDeliveryItemNewBarcodes',
    ];

    protected array $rollbackModels = [
        'outbound_order_delivery_boxes' => 'rollbackOutboundOrderDeliveryBoxes',
        'robot_order_job_tasks' => 'rollbackRobotOrderJobTasks',
        'robot_putaway_job_tasks' => 'rollBackRobotPutAwayJobTasks',
        'inbound_orders' => 'rollbackInboundOrders',
        'truck_delivery_orders' => 'rollbackTruckDeliveryOrders',
        'backend_task' => 'rollbackBackendTask',
        'outbound_order_deliveries' => 'rollbackOutboundOrderDeliveries',
        'outbound_order_picking_batches' => 'rollbackOutboundOrderPickingBatches',
        'manifests' => 'rollbackManifests',
        'outbound_order_delivery_item_new_barcodes' => 'rollbackOutboundOrderDeliveryItemNewBarcodes',
    ];

    protected array $checkModels = [
        'outbound_order_delivery_boxes' => 'checkOutboundOrderDeliveryBoxes',
        'robot_order_job_tasks' => 'checkRobotOrderJobTasks',
        'robot_putaway_job_tasks' => 'checkRobotPutAwayJobTasks',
        'inbound_orders' => 'checkInboundOrders',
        'truck_delivery_orders' => 'checkTruckDeliveryOrders',
        'backend_task' => 'checkBackendTask',
        'outbound_order_deliveries' => 'checkOutboundOrderDeliveries',
        'outbound_order_picking_batches' => 'checkOutboundOrderPickingBatches',
        'manifests' => 'checkManifests',
        'outbound_order_delivery_item_new_barcodes' => 'checkOutboundOrderDeliveryItemNewBarcodes',
    ];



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
    public function handle(): void
    {
        $type = $this->option('type');
        $model = $this->option('model');
        $month = $this->option('month');
        $mtype = $this->option('mtype');
        if (empty($type) || empty($model)) {
            $this->error('请指定操作类型和模型');
        }

        if ($type === 'deal') {
            try {
                DB::beginTransaction();
                if ($month) {
                    $this->{$this->dealModels[$model]}($month, $mtype);
                } else {
                    $this->{$this->dealModels[$model]}();
                }
                DB::commit();
            } catch (Exception $e) {
                DB::rollBack();
                $this->error($e->getMessage());
            }
        } elseif ($type === 'rollback') {
            try {
                DB::beginTransaction();
                if ($month) {
                    $this->{$this->rollbackModels[$model]}($month, $mtype);
                } else {
                    $this->{$this->rollbackModels[$model]}();
                }
                DB::commit();
            } catch (Exception $e) {
                DB::rollBack();
                $this->error($e->getMessage());
            }
        } elseif ($type === 'check') {
            try {
                if ($month) {
                    $this->{$this->checkModels[$model]}($month, $mtype);
                } else {
                    $this->{$this->checkModels[$model]}();
                }
            } catch (Exception $e) {
                $this->error($e->getMessage());
            }
        } else {
            $this->error('请指定操作类型');
        }
    }

    private function ossPath(?string $originUrl): ?string
    {
        // 兼容处理null值以及空值
        if (empty($originUrl)) {
            return $originUrl;
        }
        // 定义当前环境允许的oss域名 标准化处理配置文件中的oss域名
        $configDomains = config('filesystems.disks.oss.domains');
        $acceptDomains = [parse_url($configDomains, PHP_URL_SCHEME) . '://' . parse_url($configDomains, PHP_URL_HOST)];
        // 判断是否为http开头
        if (starts_with($originUrl, 'http')) {
            $domain = parse_url($originUrl, PHP_URL_SCHEME) . '://' . parse_url($originUrl, PHP_URL_HOST);
            if (in_array($domain, $acceptDomains)) {
                // 解析url，去除域名部分
                $originUrl = ltrim(str_replace($domain, '', $originUrl), '/');
            } else {
                return $originUrl;
            }
        } else {
            // 去掉前面的/
            $originUrl = ltrim($originUrl, '/');
        }

        return $originUrl;
    }

    /**
     * @desc 处理backend_task数据 37 条
     * @return void
     */
    public function dealOutboundOrderDeliveryBoxes(): void
    {
        // https://api.zipto.cn/images-to-pdf?image-urls[]=label-of-images/2021/10/label-image-of-7293-B819272110200002?x-oss-process=image/rotate,90/resize,w_1200,limit_0/crop,w_1200,h_1800
        $this->info('开始处理outbound_order_delivery_boxes数据');
        // 开始处理label_image_url
        $this->info('处理label_image_url字段');
        OutboundOrderDeliveryBox::flushEventListeners();
        OutboundOrderDeliveryBox::observe(AuditableObserver::class);
        $progressBar = $this->output->createProgressBar(OutboundOrderDeliveryBox::withTrashed()->where('label_image_url', 'like', 'https://api.zipto.cn%')->count());
        $progressBar->start();
        $outboundOrderDeliveryBoxesLog = [];
        OutboundOrderDeliveryBox::withTrashed()->where('label_image_url', 'like', 'https://api.zipto.cn%')->orderBy('id', 'desc')->get()->chunk(1000)->each(function ($outboundOrderDeliveryBoxes) use ($progressBar, &$outboundOrderDeliveryBoxesLog) {
            /** @var OutboundOrderDeliveryBox $outboundOrderDeliveryBox */
            foreach ($outboundOrderDeliveryBoxes as $outboundOrderDeliveryBox) {
                $oldLabelImageUrl = $outboundOrderDeliveryBox->getAttributes()['label_image_url'];
                $pattern = '/label-image-of-\d+-B\d+/';
                preg_match($pattern, $oldLabelImageUrl, $matches);
                if (empty($matches)) {
                    $this->error('匹配失败');
                    die;
                }
                $newLabelImageUrl = $matches[0];
                $outboundOrderDeliveryBoxesLog[] = [
                    'old_value' => $oldLabelImageUrl,
                    'new_value' => $newLabelImageUrl,
                    'id' => $outboundOrderDeliveryBox->id
                ];
                $outboundOrderDeliveryBox->label_image_url = $newLabelImageUrl;
                $outboundOrderDeliveryBox->save();
                $progressBar->advance();
            }
        });
        // 如果文件存在删除文件
        $outboundOrderDeliveryBoxesLabelImageUrl = storage_path('logs/translate_outbound_order_delivery_boxes_label_image_url.json');
        if (file_exists($outboundOrderDeliveryBoxesLabelImageUrl)) {
            unlink($outboundOrderDeliveryBoxesLabelImageUrl);
        }
        file_put_contents($outboundOrderDeliveryBoxesLabelImageUrl, json_encode($outboundOrderDeliveryBoxesLog, JSON_UNESCAPED_UNICODE));
        $progressBar->finish();
        $this->info('label_image_url字段处理完成');
        // 结束处理label_image_url
        $this->info('outbound_order_delivery_boxes数据处理完成');
    }

    public function rollbackOutboundOrderDeliveryBoxes(): void
    {
        $this->info('开始回滚outbound_order_delivery_boxes数据');
        $outboundOrderDeliveryBoxesLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_delivery_boxes_label_image_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($outboundOrderDeliveryBoxesLog));
        $progressBar->start();
        OutboundOrderDeliveryBox::flushEventListeners();
        OutboundOrderDeliveryBox::observe(AuditableObserver::class);
        foreach ($outboundOrderDeliveryBoxesLog as $outboundOrderDeliveryBoxLog) {
            $outboundOrderDeliveryBox = OutboundOrderDeliveryBox::withTrashed()->find($outboundOrderDeliveryBoxLog['id']);
            $outboundOrderDeliveryBox->label_image_url = $outboundOrderDeliveryBoxLog['old_value'];
            $outboundOrderDeliveryBox->save();
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('outbound_order_delivery_boxes数据回滚完成');
    }

    public function checkOutboundOrderDeliveryBoxes(): void
    {
        $this->info('开始检查outbound_order_delivery_boxes数据');
        $outboundOrderDeliveryBoxesLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_delivery_boxes_label_image_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($outboundOrderDeliveryBoxesLog));
        $progressBar->start();
        OutboundOrderDeliveryBox::flushEventListeners();
        OutboundOrderDeliveryBox::observe(AuditableObserver::class);
        foreach ($outboundOrderDeliveryBoxesLog as $outboundOrderDeliveryBoxLog) {
            $outboundOrderDeliveryBox = OutboundOrderDeliveryBox::withTrashed()->find($outboundOrderDeliveryBoxLog['id']);
            if ($outboundOrderDeliveryBox->getAttributes()['label_image_url'] !== $outboundOrderDeliveryBoxLog['new_value']) {
                $this->error('label_image_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        // 检查还有没有未处理的数据
        $unDealCount = OutboundOrderDeliveryBox::withTrashed()->where('label_image_url', 'like', 'https://api.zipto.cn%')->count();
        if ($unDealCount > 0) {
            $this->error('还有未处理的数据' . OutboundOrderDeliveryBox::withTrashed()->where('label_image_url', 'like', 'https://api.zipto.cn%')->pluck('id')->toJson());
            die;
        }
        $progressBar->finish();
        $this->info('outbound_order_delivery_boxes数据检查完成');
    }

    /**
     * @desc 处理backend_task数据 19w 条
     *
     * @param $month
     * @param $mtype
     *
     * @return void
     */
    public function dealRobotOrderJobTasks($month, $mtype): void
    {
        ini_set('memory_limit', '-1');
        $this->info('开始处理robot_order_job_tasks数据');
        // 开始处理item_image_url
        $this->info('处理item_image_url字段');
        RobotOrderJobTask::flushEventListeners();
        RobotOrderJobTask::observe(AuditableObserver::class);
        if ($mtype === 'before') {
            // 查询最近三分月的数据
            $robotOrderJobTasks = RobotOrderJobTask::withTrashed()->where('item_image_url', 'like', 'https://cdn-assets.iannil.net%')->where('created_at', '>=', Carbon::now()->endOfDay()->subMonths($month))->orderBy('id', 'desc')->get();
        } else {
            // 查询三个月以前的所有数据
            $robotOrderJobTasks = RobotOrderJobTask::withTrashed()->where('item_image_url', 'like', 'https://cdn-assets.iannil.net%')->where('created_at', '<', Carbon::now()->endOfDay()->subMonths($month))->orderBy('id', 'desc')->get();
        }
        $progressBar = $this->output->createProgressBar($robotOrderJobTasks->count());
        $progressBar->start();
        $robotOrderJobTasksLog = [];
        $robotOrderJobTasks->chunk(1000)->each(function ($robotOrderJobTasks) use ($progressBar, &$robotOrderJobTasksLog) {
            foreach ($robotOrderJobTasks as $robotOrderJobTask) {
                $oldItemImageUrl = $robotOrderJobTask->getAttributes()['item_image_url'];
                if (empty($oldItemImageUrl)) {
                    continue;
                }
                $newItemImageUrl = $this->ossPath($oldItemImageUrl);
                $robotOrderJobTasksLog[] = [
                    'old_value' => $oldItemImageUrl,
                    'new_value' => $newItemImageUrl,
                    'id' => $robotOrderJobTask->id
                ];
                $robotOrderJobTask->item_image_url = $newItemImageUrl;
                $robotOrderJobTask->save();
            }
            $progressBar->advance(1000);
        });
        // 如果文件存在删除文件
        $robotOrderJobTasksItemImageUrl = storage_path('logs/translate_robot_order_job_tasks_item_image_url' . '_' . $mtype . '_' . $month . '.json');
        if (file_exists($robotOrderJobTasksItemImageUrl)) {
            unlink($robotOrderJobTasksItemImageUrl);
        }
        file_put_contents($robotOrderJobTasksItemImageUrl, json_encode($robotOrderJobTasksLog, JSON_UNESCAPED_UNICODE));
        $progressBar->finish();
        $this->info('item_image_url字段处理完成');
        // 结束处理item_image_url
        $this->info('robot_order_job_tasks数据处理完成');
    }

    public function rollbackRobotOrderJobTasks($month, $mtype): void
    {
        $this->info('开始回滚robot_order_job_tasks数据');
        if (!file_exists(storage_path('logs/translate_robot_order_job_tasks_item_image_url' . '_' . $mtype . '_' . $month . '.json'))) {
            $this->error('没有需要回滚的数据');
            return;
        }
        $robotOrderJobTasksLog = json_decode(file_get_contents(storage_path('logs/translate_robot_order_job_tasks_item_image_url' . '_' . $mtype . '_' . $month . '.json')), true);
        $progressBar = $this->output->createProgressBar(count($robotOrderJobTasksLog));
        $progressBar->start();
        RobotOrderJobTask::flushEventListeners();
        RobotOrderJobTask::observe(AuditableObserver::class);
        collect($robotOrderJobTasksLog)->chunk(1000)->each(function ($robotOrderJobTasksLog) use ($progressBar) {
            foreach ($robotOrderJobTasksLog as $robotOrderJobTaskLog) {
                $robotOrderJobTask = RobotOrderJobTask::withTrashed()->find($robotOrderJobTaskLog['id']);
                $robotOrderJobTask->item_image_url = $robotOrderJobTaskLog['old_value'];
                $robotOrderJobTask->save();
            }
            $progressBar->advance(1000);
        });
        $progressBar->finish();
        $this->info('robot_order_job_tasks数据回滚完成');
    }

    public function checkRobotOrderJobTasks($month, $mtype): void
    {
        $this->info('开始检查robot_order_job_tasks数据');
        if (!file_exists(storage_path('logs/translate_robot_order_job_tasks_item_image_url' . '_' . $mtype . '_' . $month . '.json'))) {
            $this->error('没有需要检查的数据');
            return;
        }
        $robotOrderJobTasksLog = json_decode(file_get_contents(storage_path('logs/translate_robot_order_job_tasks_item_image_url' . '_' . $mtype . '_' . $month . '.json')), true);
        $progressBar = $this->output->createProgressBar(count($robotOrderJobTasksLog));
        $progressBar->start();
        RobotOrderJobTask::flushEventListeners();
        RobotOrderJobTask::observe(AuditableObserver::class);
        collect($robotOrderJobTasksLog)->chunk(1000)->each(function ($robotOrderJobTasksLog) use ($progressBar) {
            foreach ($robotOrderJobTasksLog as $robotOrderJobTaskLog) {
                $robotOrderJobTask = RobotOrderJobTask::withTrashed()->find($robotOrderJobTaskLog['id']);
                if ($robotOrderJobTask->getAttributes()['item_image_url'] !== $robotOrderJobTaskLog['new_value']) {
                    $this->error('item_image_url数据不一致');
                    die;
                }
            }
            $progressBar->advance(1000);
        });
        // 检查还有没有未处理的数据有可能是刚新增的数据
        if ($mtype === 'before') {
            $unDealCount = RobotOrderJobTask::withTrashed()->where('item_image_url', 'like', 'https://cdn-assets.iannil.net%')->where('created_at', '>=', Carbon::now()->endOfDay()->subMonths($month))->count();
        } else {
            $unDealCount = RobotOrderJobTask::withTrashed()->where('item_image_url', 'like', 'https://cdn-assets.iannil.net%')->where('created_at', '<', Carbon::now()->endOfDay()->subMonths($month))->count();
        }
        if ($unDealCount > 0) {
            if ($mtype === 'before') {
                $this->error('还有未处理的数据' . RobotOrderJobTask::withTrashed()->where('item_image_url', 'like', 'https://cdn-assets.iannil.net%')->where('created_at', '>=', Carbon::now()->endOfDay()->subMonths($month))->pluck('id')->toJson());
            } else {
                $this->error('还有未处理的数据' . RobotOrderJobTask::withTrashed()->where('item_image_url', 'like', 'https://cdn-assets.iannil.net%')->where('created_at', '<', Carbon::now()->endOfDay()->subMonths($month))->pluck('id')->toJson());
            }
            die;
        }
        $progressBar->finish();
        $this->info('robot_order_job_tasks数据检查完成');
    }

    /**
     * @desc 处理 robot_putaway_job_tasks 16 条
     * @return void
     */
    public function dealRobotPutAwayJobTasks(): void
    {
        // https://cdn-assets.iannil.net//https://cdn-assets.iannil.net/commodities/2024/06/a2aa5951-632c-435b-a568-d1c07ebac2bb
        // https://cdn-assets.iannil.net//commodities/2021/12/e39beeb6-b46f-492c-9c2e-cab7de819b4b
        // https://cdn-assets.iannil.net//FgSqKy-D183zb3HH-mAMrcLZTq8h
        $this->info('开始处理robot_putaway_job_tasks数据');
        // 开始处理item_image_url
        $this->info('处理item_image_url字段');
        RobotPutawayJobTask::flushEventListeners();
        RobotPutawayJobTask::observe(AuditableObserver::class);
        $robotPutAwayJobTasks = RobotPutawayJobTask::withTrashed()->where('item_image_url', 'like', 'https://cdn-assets.iannil.net%')->orderBy('id', 'desc')->get();
        $progressBar = $this->output->createProgressBar($robotPutAwayJobTasks->count());
        $progressBar->start();
        $robotPutAwayJobTasksLog = [];
        $robotPutAwayJobTasks->chunk(1000)->each(function ($robotPutAwayJobTasks) use ($progressBar, &$robotPutAwayJobTasksLog) {
            foreach ($robotPutAwayJobTasks as $robotPutAwayJobTask) {
                $oldItemImageUrl = $robotPutAwayJobTask->getAttributes()['item_image_url'];
                if (empty($oldItemImageUrl)) {
                    continue;
                }
                $newItemImageUrl = $this->ossPath($oldItemImageUrl);
                $robotPutAwayJobTasksLog[] = [
                    'old_value' => $oldItemImageUrl,
                    'new_value' => $newItemImageUrl,
                    'id' => $robotPutAwayJobTask->id
                ];
                $robotPutAwayJobTask->item_image_url = $newItemImageUrl;
                $robotPutAwayJobTask->save();
                $progressBar->advance();
            }
        });
        // 如果文件存在删除文件
        $robotPutAwayJobTasksItemImageUrl = storage_path('logs/translate_robot_putaway_job_tasks_item_image_url.json');
        if (file_exists($robotPutAwayJobTasksItemImageUrl)) {
            unlink($robotPutAwayJobTasksItemImageUrl);
        }
        file_put_contents($robotPutAwayJobTasksItemImageUrl, json_encode($robotPutAwayJobTasksLog, JSON_UNESCAPED_UNICODE));
        $progressBar->finish();
        $this->info('item_image_url字段处理完成');
        $this->info('robot_putaway_job_tasks数据处理完成');
    }

    public function rollBackRobotPutAwayJobTasks(): void
    {
        $this->info('开始回滚robot_putaway_job_tasks数据');
        $robotPutAwayJobTasksLog = json_decode(file_get_contents(storage_path('logs/translate_robot_putaway_job_tasks_item_image_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($robotPutAwayJobTasksLog));
        $progressBar->start();
        RobotPutawayJobTask::flushEventListeners();
        RobotPutawayJobTask::observe(AuditableObserver::class);
        foreach ($robotPutAwayJobTasksLog as $robotPutAwayJobTaskLog) {
            $robotPutAwayJobTask = RobotPutawayJobTask::withTrashed()->find($robotPutAwayJobTaskLog['id']);
            $robotPutAwayJobTask->item_image_url = $robotPutAwayJobTaskLog['old_value'];
            $robotPutAwayJobTask->save();
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('robot_putaway_job_tasks数据回滚完成');
    }

    public function checkRobotPutAwayJobTasks(): void
    {
        $this->info('开始检查robot_putaway_job_tasks数据');
        $robotPutAwayJobTasksLog = json_decode(file_get_contents(storage_path('logs/translate_robot_putaway_job_tasks_item_image_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($robotPutAwayJobTasksLog));
        $progressBar->start();
        RobotPutawayJobTask::flushEventListeners();
        RobotPutawayJobTask::observe(AuditableObserver::class);
        foreach ($robotPutAwayJobTasksLog as $robotPutAwayJobTaskLog) {
            $robotPutAwayJobTask = RobotPutawayJobTask::withTrashed()->find($robotPutAwayJobTaskLog['id']);
            if ($robotPutAwayJobTask->getAttributes()['item_image_url'] !== $robotPutAwayJobTaskLog['new_value']) {
                $this->error('item_image_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        // 检查还有没有未处理的数据
        $unDealCount = RobotPutawayJobTask::withTrashed()->where('item_image_url', 'like', 'https://cdn-assets.iannil.net%')->count();
        if ($unDealCount > 0) {
            $this->error('还有未处理的数据' . RobotPutawayJobTask::withTrashed()->where('item_image_url', 'like', 'https://cdn-assets.iannil.net%')->pluck('id')->toJson());
            die;
        }
        $progressBar->finish();
        $this->info('robot_putaway_job_tasks数据检查完成');
    }

    /**
     * @desc 处理inbound_orders数据 256 条
     * @return void
     */
    public function dealInboundOrders(): void
    {
        $this->info('开始处理inbound_orders数据');
        // 处理customs_file_url开始
        $this->info('处理customs_file_url');
        InboundOrder::flushEventListeners();
        InboundOrder::observe(AuditableObserver::class);
        $customsFileUrlLog = [];
        $customsFileUrlBar = $this->output->createProgressBar(InboundOrder::withTrashed()->whereNotNull('customs_file_url')->count());
        InboundOrder::withTrashed()->whereNotNull('customs_file_url')->orderBy('id', 'desc')->get()->chunk(1000)->each(function ($inboundOrders) use ($customsFileUrlBar, &$customsFileUrlLog) {
            foreach ($inboundOrders as $inboundOrder) {
                // https://cdn-assets.iannil.net/commercial-invoices/2024/11/下单模板-a7d0c9f2.xlsx 避免触发 getCustomsFileUrlAttribute
                $oldCustomsFileUrl = $inboundOrder->getAttributes()['customs_file_url'];
                if (empty($oldCustomsFileUrl)) {
                    continue;
                }
                $newCustomsFileUrl = ltrim(parse_url($oldCustomsFileUrl, PHP_URL_PATH), '/');
                $customsFileUrlLog[] = [
                    'old_value' => $oldCustomsFileUrl,
                    'new_value' => $newCustomsFileUrl,
                    'id' => $inboundOrder->id
                ];
                $inboundOrder->customs_file_url = $newCustomsFileUrl;
                $inboundOrder->save();
                $customsFileUrlBar->advance();
            }
        });
        // 如果文件存在删除文件
        $customsFileUrl = storage_path('logs/translate_inbound_orders_customs_file_url.json');
        if (file_exists($customsFileUrl)) {
            unlink($customsFileUrl);
        }
        file_put_contents($customsFileUrl, json_encode($customsFileUrlLog, JSON_UNESCAPED_UNICODE));
        $customsFileUrlBar->finish();
        $this->info('customs_file_url处理完成');
        // 处理customs_file_url结束
        // 处理packing_list_url开始
        $this->info('处理packing_list_url');
        $packingListUrlLog = [];
        $packingListUrlBar = $this->output->createProgressBar(InboundOrder::withTrashed()->whereNotNull('packing_list_url')->count());
        InboundOrder::withTrashed()->whereNotNull('packing_list_url')->orderBy('id', 'desc')->get()->chunk(1000)->each(function ($inboundOrders) use ($packingListUrlBar, &$packingListUrlLog) {
            foreach ($inboundOrders as $inboundOrder) {
                $oldPackingListUrl = $inboundOrder->getAttributes()['packing_list_url'];
                if (empty($oldPackingListUrl)) {
                    continue;
                }
                $newPackingListUrl = ltrim(parse_url($oldPackingListUrl, PHP_URL_PATH), '/');
                $packingListUrlLog[] = [
                    'old_value' => $oldPackingListUrl,
                    'new_value' => $newPackingListUrl,
                    'id' => $inboundOrder->id
                ];
                $inboundOrder->packing_list_url = $newPackingListUrl;
                $inboundOrder->save();
                $packingListUrlBar->advance();
            }
        });
        // 如果文件存在删除文件
        $packingListUrl = storage_path('logs/translate_inbound_orders_packing_list_url.json');
        if (file_exists($packingListUrl)) {
            unlink($packingListUrl);
        }
        file_put_contents($packingListUrl, json_encode($packingListUrlLog, JSON_UNESCAPED_UNICODE));
        $packingListUrlBar->finish();
        $this->info('packing_list_url处理完成');
        // 处理packing_list_url结束
        // 处理commercial_invoice_url开始
        $this->info('处理commercial_invoice_url');
        $commercialInvoiceUrlLog = [];
        $commercialInvoiceUrlBar = $this->output->createProgressBar(InboundOrder::withTrashed()->whereNotNull('commercial_invoice_url')->count());
        InboundOrder::withTrashed()->whereNotNull('commercial_invoice_url')->orderBy('id', 'desc')->get()->chunk(1000)->each(function ($inboundOrders) use ($commercialInvoiceUrlBar, &$commercialInvoiceUrlLog) {
            foreach ($inboundOrders as $inboundOrder) {
                $oldCommercialInvoiceUrl = $inboundOrder->getAttributes()['commercial_invoice_url'];
                if (empty($oldCommercialInvoiceUrl)) {
                    continue;
                }
                $newCommercialInvoiceUrl = ltrim(parse_url($oldCommercialInvoiceUrl, PHP_URL_PATH), '/');
                $commercialInvoiceUrlLog[] = [
                    'old_value' => $oldCommercialInvoiceUrl,
                    'new_value' => $newCommercialInvoiceUrl,
                    'id' => $inboundOrder->id
                ];
                $inboundOrder->commercial_invoice_url = $newCommercialInvoiceUrl;
                $inboundOrder->save();
                $commercialInvoiceUrlBar->advance();
            }
        });
        // 如果文件存在删除文件
        $commercialInvoiceUrl = storage_path('logs/translate_inbound_orders_commercial_invoice_url.json');
        if (file_exists($commercialInvoiceUrl)) {
            unlink($commercialInvoiceUrl);
        }
        file_put_contents($commercialInvoiceUrl, json_encode($commercialInvoiceUrlLog, JSON_UNESCAPED_UNICODE));
        $commercialInvoiceUrlBar->finish();
        $this->info('commercial_invoice_url处理完成');
        // 处理commercial_invoice_url结束
        $this->info('inbound_orders数据处理完成');
    }

    public function rollbackInboundOrders(): void
    {
        $this->info('开始回滚inbound_orders数据');
        $customsFileUrlLog = json_decode(file_get_contents(storage_path('logs/translate_inbound_orders_customs_file_url.json')), true);
        $packingListUrlLog = json_decode(file_get_contents(storage_path('logs/translate_inbound_orders_packing_list_url.json')), true);
        $commercialInvoiceUrlLog = json_decode(file_get_contents(storage_path('logs/translate_inbound_orders_commercial_invoice_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($customsFileUrlLog) + count($packingListUrlLog) + count($commercialInvoiceUrlLog));
        $progressBar->start();
        InboundOrder::flushEventListeners();
        InboundOrder::observe(AuditableObserver::class);
        foreach ($customsFileUrlLog as $customsFileUrl) {
            $inboundOrder = InboundOrder::withTrashed()->find($customsFileUrl['id']);
            $inboundOrder->customs_file_url = $customsFileUrl['old_value'];
            $inboundOrder->save();
            $progressBar->advance();
        }
        foreach ($packingListUrlLog as $packingListUrl) {
            $inboundOrder = InboundOrder::withTrashed()->find($packingListUrl['id']);
            $inboundOrder->packing_list_url = $packingListUrl['old_value'];
            $inboundOrder->save();
            $progressBar->advance();
        }
        foreach ($commercialInvoiceUrlLog as $commercialInvoiceUrl) {
            $inboundOrder = InboundOrder::withTrashed()->find($commercialInvoiceUrl['id']);
            $inboundOrder->commercial_invoice_url = $commercialInvoiceUrl['old_value'];
            $inboundOrder->save();
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('inbound_orders数据回滚完成');
    }

    public function checkInboundOrders(): void
    {
        $this->info('开始检查inbound_orders数据');
        $customsFileUrlLog = json_decode(file_get_contents(storage_path('logs/translate_inbound_orders_customs_file_url.json')), true);
        $packingListUrlLog = json_decode(file_get_contents(storage_path('logs/translate_inbound_orders_packing_list_url.json')), true);
        $commercialInvoiceUrlLog = json_decode(file_get_contents(storage_path('logs/translate_inbound_orders_commercial_invoice_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($customsFileUrlLog) + count($packingListUrlLog) + count($commercialInvoiceUrlLog));
        $progressBar->start();
        InboundOrder::flushEventListeners();
        InboundOrder::observe(AuditableObserver::class);
        foreach ($customsFileUrlLog as $customsFileUrl) {
            $inboundOrder = InboundOrder::withTrashed()->find($customsFileUrl['id']);
            if ($inboundOrder->getAttributes()['customs_file_url'] !== $customsFileUrl['new_value']) {
                $this->error('customs_file_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        foreach ($packingListUrlLog as $packingListUrl) {
            $inboundOrder = InboundOrder::withTrashed()->find($packingListUrl['id']);
            if ($inboundOrder->getAttributes()['packing_list_url'] !== $packingListUrl['new_value']) {
                $this->error('packing_list_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        foreach ($commercialInvoiceUrlLog as $commercialInvoiceUrl) {
            $inboundOrder = InboundOrder::withTrashed()->find($commercialInvoiceUrl['id']);
            if ($inboundOrder->getAttributes()['commercial_invoice_url'] !== $commercialInvoiceUrl['new_value']) {
                $this->error('commercial_invoice_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('inbound_orders数据检查完成');
    }

    /**
     * @desc 处理 truck_delivery_orders 数据 9 条
     * @return void
     */
    public function dealTruckDeliveryOrders(): void
    {
        $this->info('开始处理truck_delivery_orders数据');
        // 处理eir开始
        $this->info('处理eir字段');
        TruckDeliveryOrder::flushEventListeners();
        TruckDeliveryOrder::observe(AuditableObserver::class);
        $eirLog = [];
        $eirBar = $this->output->createProgressBar(TruckDeliveryOrder::withTrashed()->whereNotNull('eir')->count());
        // https://cdn-assets.iannil.net/eir/2023/02/b2d65120-9db8-49ab-84ab-4eec18be7962
        TruckDeliveryOrder::whereNotNull('eir')->orderBy('id', 'desc')->get()->chunk(1000)->each(function ($truckDeliveryOrders) use ($eirBar, &$eirLog) {
            foreach ($truckDeliveryOrders as $truckDeliveryOrder) {
                $oldEir = $truckDeliveryOrder->getAttributes()['eir'];
                if (empty($oldEir)) {
                    continue;
                }
                $newEir = ltrim(parse_url($oldEir, PHP_URL_PATH), '/');
                $eirLog[] = [
                    'old_value' => $oldEir,
                    'new_value' => $newEir,
                    'id' => $truckDeliveryOrder->id
                ];
                $truckDeliveryOrder->eir = $newEir;
                $truckDeliveryOrder->save();
                $eirBar->advance();
            }
        });
        // 如果文件存在删除文件
        $eir = storage_path('logs/translate_truck_delivery_orders_eir.json');
        if (file_exists($eir)) {
            unlink($eir);
        }
        file_put_contents($eir, json_encode($eirLog, JSON_UNESCAPED_UNICODE));
        $eirBar->finish();
        $this->info('eir字段处理完成');
        // 处理eir结束
        $this->info('truck_delivery_orders数据处理完成');
    }

    public function rollbackTruckDeliveryOrders(): void
    {
        $this->info('开始回滚truck_delivery_orders数据');
        $eirLog = json_decode(file_get_contents(storage_path('logs/translate_truck_delivery_orders_eir.json')), true);
        $progressBar = $this->output->createProgressBar(count($eirLog));
        $progressBar->start();
        TruckDeliveryOrder::flushEventListeners();
        TruckDeliveryOrder::observe(AuditableObserver::class);
        foreach ($eirLog as $eir) {
            $truckDeliveryOrder = TruckDeliveryOrder::withTrashed()->find($eir['id']);
            $truckDeliveryOrder->eir = $eir['old_value'];
            $truckDeliveryOrder->save();
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('truck_delivery_orders数据回滚完成');
    }

    public function checkTruckDeliveryOrders(): void
    {
        $this->info('开始检查truck_delivery_orders数据');
        $eirLog = json_decode(file_get_contents(storage_path('logs/translate_truck_delivery_orders_eir.json')), true);
        $progressBar = $this->output->createProgressBar(count($eirLog));
        $progressBar->start();
        TruckDeliveryOrder::flushEventListeners();
        TruckDeliveryOrder::observe(AuditableObserver::class);
        foreach ($eirLog as $eir) {
            $truckDeliveryOrder = TruckDeliveryOrder::withTrashed()->find($eir['id']);
            if ($truckDeliveryOrder->getAttributes()['eir'] !== $eir['new_value']) {
                $this->error('eir数据不一致');
                die;
            }
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('truck_delivery_orders数据检查完成');
    }

    /**
     * @desc 处理backend_task数据 1.3w 条
     * @return void
     */
    public function dealBackendTask(): void
    {
        $this->info('开始处理backend_task数据');
        // 处理download_url开始
        $this->info('处理download_url字段');
        BackendTask::flushEventListeners();
        BackendTask::observe(AuditableObserver::class);
        $downloadUrlLog = [];
        $downloadUrlBar = $this->output->createProgressBar(BackendTask::withTrashed()->whereNotNull('download_url')->count());
        // https://zipto.oss-cn-hongkong.aliyuncs.com/excelWriterImport/2024-09-09/1725875447%E5%A4%A7%E5%AE%97%E5%87%BA%E5%BA%93%E8%AE%A2%E5%8D%95%E5%AF%BC%E5%87%BA.csv
        BackendTask::withTrashed()->whereNotNull('download_url')->orderBy('id', 'desc')->get()->chunk(1000)->each(function ($backendTasks) use ($downloadUrlBar, &$downloadUrlLog) {
            foreach ($backendTasks as $backendTask) {
                $oldDownloadUrl = $backendTask->getAttributes()['download_url'];
                if (empty($oldDownloadUrl)) {
                    continue;
                }
                $newDownloadUrl = ltrim(parse_url(urldecode($oldDownloadUrl), PHP_URL_PATH), '/');
                $downloadUrlLog[] = [
                    'old_value' => $oldDownloadUrl,
                    'new_value' => $newDownloadUrl,
                    'id' => $backendTask->id
                ];
                $backendTask->download_url = $newDownloadUrl;
                $backendTask->save();
                $downloadUrlBar->advance();
            }
        });
        // 如果文件存在删除文件
        $downloadUrl = storage_path('logs/translate_backend_task_download_url.json');
        if (file_exists($downloadUrl)) {
            unlink($downloadUrl);
        }
        file_put_contents($downloadUrl, json_encode($downloadUrlLog, JSON_UNESCAPED_UNICODE));
        $downloadUrlBar->finish();
        $this->info('download_url字段处理完成');
        // 处理download_url结束
        // 处理error_log_download_url开始
        $this->info('处理error_log_download_url字段');
        $errorLogDownloadUrlLog = [];
        $errorLogDownloadUrlBar = $this->output->createProgressBar(BackendTask::withTrashed()->whereNotNull('error_log_download_url')->count());
        BackendTask::withTrashed()->whereNotNull('error_log_download_url')->orderBy('id', 'desc')->get()->chunk(1000)->each(function ($backendTasks) use ($errorLogDownloadUrlBar, &$errorLogDownloadUrlLog) {
            foreach ($backendTasks as $backendTask) {
                $oldErrorLogDownloadUrl = $backendTask->getAttributes()['error_log_download_url'];
                if (empty($oldErrorLogDownloadUrl) || $backendTask->id == 689420904383516672) {
                    continue;
                }
                $newErrorLogDownloadUrl = ltrim(parse_url(urldecode($oldErrorLogDownloadUrl), PHP_URL_PATH), '/');
                $errorLogDownloadUrlLog[] = [
                    'old_value' => $oldErrorLogDownloadUrl,
                    'new_value' => $newErrorLogDownloadUrl,
                    'id' => $backendTask->id
                ];
                $backendTask->error_log_download_url = $newErrorLogDownloadUrl;
                $backendTask->save();
                $errorLogDownloadUrlBar->advance();
            }
        });
        // 如果文件存在删除文件
        $errorLogDownloadUrl = storage_path('logs/translate_backend_task_error_log_download_url.json');
        if (file_exists($errorLogDownloadUrl)) {
            unlink($errorLogDownloadUrl);
        }
        file_put_contents($errorLogDownloadUrl, json_encode($errorLogDownloadUrlLog, JSON_UNESCAPED_UNICODE));
        $errorLogDownloadUrlBar->finish();
        $this->info('error_log_download_url字段处理完成');
        // 特殊处理一下这条数据 689420904383516672 Tracking 1ZGH12630395671369 已存在于以下订单: O832292410220115
        $specialBackendTaskLog = [];
        $specialBackendTask = BackendTask::withTrashed()->where('id', 689420904383516672)->first();
        $specialBackendTaskLog[] = [
            'old_value' => $specialBackendTask->getAttributes()['error_log_download_url'],
            'new_value' => null,
            'id' => $specialBackendTask->id
        ];
        $specialBackendTask->error_log_download_url = null;
        $specialBackendTask->save();
        file_put_contents(storage_path('logs/translate_backend_task_special_error_log_download_url.json'), json_encode($specialBackendTaskLog, JSON_UNESCAPED_UNICODE));
        $this->info('backend_task数据处理完成');
    }

    public function rollbackBackendTask(): void
    {
        $this->info('开始回滚backend_task数据');
        $downloadUrlLog = json_decode(file_get_contents(storage_path('logs/translate_backend_task_download_url.json')), true);
        $errorLogDownloadUrlLog = json_decode(file_get_contents(storage_path('logs/translate_backend_task_error_log_download_url.json')), true);
        $specialErrorLogDownloadUrlLog = json_decode(file_get_contents(storage_path('logs/translate_backend_task_special_error_log_download_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($downloadUrlLog) + count($errorLogDownloadUrlLog) + count($specialErrorLogDownloadUrlLog));
        $progressBar->start();
        BackendTask::flushEventListeners();
        BackendTask::observe(AuditableObserver::class);
        foreach ($downloadUrlLog as $downloadUrl) {
            $backendTask = BackendTask::withTrashed()->find($downloadUrl['id']);
            $backendTask->download_url = $downloadUrl['old_value'];
            $backendTask->save();
            $progressBar->advance();
        }
        foreach ($errorLogDownloadUrlLog as $errorLogDownloadUrl) {
            $backendTask = BackendTask::withTrashed()->find($errorLogDownloadUrl['id']);
            $backendTask->error_log_download_url = $errorLogDownloadUrl['old_value'];
            $backendTask->save();
            $progressBar->advance();
        }
        foreach ($specialErrorLogDownloadUrlLog as $specialErrorLogDownloadUrl) {
            $backendTask = BackendTask::withTrashed()->find($specialErrorLogDownloadUrl['id']);
            $backendTask->error_log_download_url = $specialErrorLogDownloadUrl['old_value'];
            $backendTask->save();
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('backend_task数据回滚完成');
    }

    public function checkBackendTask(): void
    {
        $this->info('开始检查backend_task数据');
        $downloadUrlLog = json_decode(file_get_contents(storage_path('logs/translate_backend_task_download_url.json')), true);
        $errorLogDownloadUrlLog = json_decode(file_get_contents(storage_path('logs/translate_backend_task_error_log_download_url.json')), true);
        $specialErrorLogDownloadUrlLog = json_decode(file_get_contents(storage_path('logs/translate_backend_task_special_error_log_download_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($downloadUrlLog) + count($errorLogDownloadUrlLog) + count($specialErrorLogDownloadUrlLog));
        $progressBar->start();
        BackendTask::flushEventListeners();
        BackendTask::observe(AuditableObserver::class);
        foreach ($downloadUrlLog as $downloadUrl) {
            $backendTask = BackendTask::withTrashed()->find($downloadUrl['id']);
            if ($backendTask->getAttributes()['download_url'] !== $downloadUrl['new_value']) {
                $this->error('download_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        foreach ($errorLogDownloadUrlLog as $errorLogDownloadUrl) {
            $backendTask = BackendTask::withTrashed()->find($errorLogDownloadUrl['id']);
            if ($backendTask->getAttributes()['error_log_download_url'] !== $errorLogDownloadUrl['new_value']) {
                $this->error('error_log_download_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        foreach ($specialErrorLogDownloadUrlLog as $specialErrorLogDownloadUrl) {
            $backendTask = BackendTask::withTrashed()->find($specialErrorLogDownloadUrl['id']);
            if ($backendTask->getAttributes()['error_log_download_url'] !== $specialErrorLogDownloadUrl['new_value']) {
                $this->error('special_error_log_download_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('backend_task数据检查完成');
    }

    /**
     * @desc 处理outbound_order_deliveries数据 1000 条
     * @return void
     */
    public function dealOutboundOrderDeliveries(): void
    {
        $this->info('开始处理outbound_order_deliveries数据');
        // 特殊处理一下这条数据 540691096221650944 https://zipto-stage.oss-cn-hongkong.aliyuncs.com/packing-slips/2023/09/7eaeb84d-16ab-4440-b256-68ac2ef367eb
        OutboundOrderDelivery::flushEventListeners();
        OutboundOrderDelivery::observe(AuditableObserver::class);
        $specialOutboundOrderDeliveryLog = [];
        $specialOutboundOrderDelivery = OutboundOrderDelivery::withTrashed()->where('id', 540691096221650944)->first();
        $oldSpecialPackingSlipUrl = $specialOutboundOrderDelivery->getAttributes()['packing_slip_url'];
        $newSpecialPackingSlipUrl = ltrim(parse_url($oldSpecialPackingSlipUrl, PHP_URL_PATH), '/');
        $specialOutboundOrderDeliveryLog[] = [
            'old_value' => $oldSpecialPackingSlipUrl,
            'new_value' => $newSpecialPackingSlipUrl,
            'id' => $specialOutboundOrderDelivery->id
        ];
        $specialOutboundOrderDelivery->packing_slip_url = $newSpecialPackingSlipUrl;
        $specialOutboundOrderDelivery->save();
        // 如果文件存在删除文件
        $specialPackingSlipUrl = storage_path('logs/translate_outbound_order_deliveries_special_packing_slip_url.json');
        if (file_exists($specialPackingSlipUrl)) {
            unlink($specialPackingSlipUrl);
        }
        file_put_contents($specialPackingSlipUrl, json_encode($specialOutboundOrderDeliveryLog, JSON_UNESCAPED_UNICODE));
        // 特殊处理结束
        // 开始处理packing_slip_url
        $this->info('处理packing_slip_url字段');
        $packingSlipUrlLog = [];
        $packingSlipUrlBar = $this->output->createProgressBar(OutboundOrderDelivery::withTrashed()->where('packing_slip_url', 'like', '/packing-slips%')->count());

        OutboundOrderDelivery::where('packing_slip_url', 'like', '/packing-slips%')->orderBy('id', 'desc')->get()->chunk(1000)->each(function ($outboundOrderDeliveries) use ($packingSlipUrlBar, &$packingSlipUrlLog) {
            foreach ($outboundOrderDeliveries as $outboundOrderDelivery) {
                $oldPackingSlipUrl = $outboundOrderDelivery->getAttributes()['packing_slip_url'];
                if (empty($oldPackingSlipUrl)) {
                    continue;
                }
                $newPackingSlipUrl = ltrim(parse_url($oldPackingSlipUrl, PHP_URL_PATH), '/');
                $packingSlipUrlLog[] = [
                    'old_value' => $oldPackingSlipUrl,
                    'new_value' => $newPackingSlipUrl,
                    'id' => $outboundOrderDelivery->id
                ];
                $outboundOrderDelivery->packing_slip_url = $newPackingSlipUrl;
                $outboundOrderDelivery->save();
                $packingSlipUrlBar->advance();
            }
        });
        // 如果文件存在删除文件
        $packingSlipUrl = storage_path('logs/translate_outbound_order_deliveries_packing_slip_url.json');
        if (file_exists($packingSlipUrl)) {
            unlink($packingSlipUrl);
        }
        file_put_contents($packingSlipUrl, json_encode($packingSlipUrlLog, JSON_UNESCAPED_UNICODE));
        $packingSlipUrlBar->finish();
        $this->info('packing_slip_url字段处理完成');
        // 处理packing_slip_url结束
        // 开始处理bill_of_landing
        $this->info('处理bill_of_landing字段');
        $billOfLandingLog = [];
        $billOfLandingBar = $this->output->createProgressBar(OutboundOrderDelivery::withTrashed()->where('bill_of_landing', 'like', '/bill-of-landings%')->count());
        // /bill-of-landings/2024/02/3b0aa90c-9264-4a10-9ac3-6c24ad0d0d2c
        OutboundOrderDelivery::where('bill_of_landing', 'like', '/bill-of-landings%')->orderBy('id', 'desc')->get()->chunk(1000)->each(function ($outboundOrderDeliveries) use ($billOfLandingBar, &$billOfLandingLog) {
            foreach ($outboundOrderDeliveries as $outboundOrderDelivery) {
                $oldBillOfLanding = $outboundOrderDelivery->getAttributes()['bill_of_landing'];
                if (empty($oldBillOfLanding)) {
                    continue;
                }
                $newBillOfLanding = ltrim(parse_url($oldBillOfLanding, PHP_URL_PATH), '/');
                $billOfLandingLog[] = [
                    'old_value' => $oldBillOfLanding,
                    'new_value' => $newBillOfLanding,
                    'id' => $outboundOrderDelivery->id
                ];
                $outboundOrderDelivery->bill_of_landing = $newBillOfLanding;
                $outboundOrderDelivery->save();
                $billOfLandingBar->advance();
            }
        });
        // 如果文件存在删除文件
        $billOfLanding = storage_path('logs/translate_outbound_order_deliveries_bill_of_landing.json');
        if (file_exists($billOfLanding)) {
            unlink($billOfLanding);
        }
        file_put_contents($billOfLanding, json_encode($billOfLandingLog, JSON_UNESCAPED_UNICODE));
        $billOfLandingBar->finish();
        $this->info('bill_of_landing字段处理完成');
        // 处理bill_of_landing结束
        $this->info('outbound_order_deliveries数据处理完成');
    }
    public function rollbackOutboundOrderDeliveries(): void
    {
        $this->info('开始回滚outbound_order_deliveries数据');
        $packingSlipUrlLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_deliveries_packing_slip_url.json')), true);
        $billOfLandingLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_deliveries_bill_of_landing.json')), true);
        $specialPackingSlipUrlLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_deliveries_special_packing_slip_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($packingSlipUrlLog) + count($billOfLandingLog) + count($specialPackingSlipUrlLog));
        $progressBar->start();
        OutboundOrderDelivery::flushEventListeners();
        OutboundOrderDelivery::observe(AuditableObserver::class);
        foreach ($packingSlipUrlLog as $packingSlipUrl) {
            $outboundOrderDelivery = OutboundOrderDelivery::withTrashed()->find($packingSlipUrl['id']);
            $outboundOrderDelivery->packing_slip_url = $packingSlipUrl['old_value'];
            $outboundOrderDelivery->save();
            $progressBar->advance();
        }
        foreach ($billOfLandingLog as $billOfLanding) {
            $outboundOrderDelivery = OutboundOrderDelivery::withTrashed()->find($billOfLanding['id']);
            $outboundOrderDelivery->bill_of_landing = $billOfLanding['old_value'];
            $outboundOrderDelivery->save();
            $progressBar->advance();
        }
        foreach ($specialPackingSlipUrlLog as $specialPackingSlipUrl) {
            $outboundOrderDelivery = OutboundOrderDelivery::withTrashed()->find($specialPackingSlipUrl['id']);
            $outboundOrderDelivery->packing_slip_url = $specialPackingSlipUrl['old_value'];
            $outboundOrderDelivery->save();
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('outbound_order_deliveries数据回滚完成');
    }

    public function checkOutboundOrderDeliveries(): void
    {
        $this->info('开始检查outbound_order_deliveries数据');
        $packingSlipUrlLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_deliveries_packing_slip_url.json')), true);
        $billOfLandingLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_deliveries_bill_of_landing.json')), true);
        $specialPackingSlipUrlLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_deliveries_special_packing_slip_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($packingSlipUrlLog) + count($billOfLandingLog) + count($specialPackingSlipUrlLog));
        $progressBar->start();
        OutboundOrderDelivery::flushEventListeners();
        OutboundOrderDelivery::observe(AuditableObserver::class);
        foreach ($packingSlipUrlLog as $packingSlipUrl) {
            $outboundOrderDelivery = OutboundOrderDelivery::withTrashed()->find($packingSlipUrl['id']);
            if ($outboundOrderDelivery->getAttributes()['packing_slip_url'] !== $packingSlipUrl['new_value']) {
                $this->error('packing_slip_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        foreach ($billOfLandingLog as $billOfLanding) {
            $outboundOrderDelivery = OutboundOrderDelivery::withTrashed()->find($billOfLanding['id']);
            if ($outboundOrderDelivery->getAttributes()['bill_of_landing'] !== $billOfLanding['new_value']) {
                $this->error('bill_of_landing数据不一致');
                die;
            }
            $progressBar->advance();
        }
        foreach ($specialPackingSlipUrlLog as $specialPackingSlipUrl) {
            $outboundOrderDelivery = OutboundOrderDelivery::withTrashed()->find($specialPackingSlipUrl['id']);
            if ($outboundOrderDelivery->getAttributes()['packing_slip_url'] !== $specialPackingSlipUrl['new_value']) {
                $this->error('special_packing_slip_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('outbound_order_deliveries数据检查完成');
    }

    /**
     * @desc 处理outbound_order_picking_batches数据 11w 条
     *
     * @param $month
     * @param $mtype
     *
     * @return void
     */
    public function dealOutboundOrderPickingBatches($month, $mtype): void
    {
        ini_set('memory_limit', '-1');
        $this->info('开始处理outbound_order_picking_batches数据');
        // 处理label_url开始
        $this->info('处理label_url字段');
        OutboundOrderPickingBatch::flushEventListeners();
        OutboundOrderPickingBatch::observe(AuditableObserver::class);
        $labelUrlLog = [];
        if ($mtype == 'before') {
            // 处理最近三个月的数据
            $outboundOrderPickingBatches = OutboundOrderPickingBatch::withTrashed()->whereNotNull('label_url')->where('created_at', '>=', Carbon::now()->endOfDay()->subMonths($month))->orderBy('id', 'desc')->get();
        } else {
            // 处理三个月之前的数据
            $outboundOrderPickingBatches = OutboundOrderPickingBatch::withTrashed()->whereNotNull('label_url')->where('created_at', '<', Carbon::now()->endOfDay()->subMonths($month))->orderBy('id', 'desc')->get();
        }
        $labelUrlBar = $this->output->createProgressBar($outboundOrderPickingBatches->count());
        $outboundOrderPickingBatches->chunk(1000)->each(function ($outboundOrderPickingBatches) use ($labelUrlBar, &$labelUrlLog) {
            foreach ($outboundOrderPickingBatches as $outboundOrderPickingBatch) {
                $oldLabelUrl = $outboundOrderPickingBatch->getAttributes()['label_url'];
                if (empty($oldLabelUrl)) {
                    continue;
                }
                $newLabelUrl = ltrim(parse_url($oldLabelUrl, PHP_URL_PATH), '/');
                $labelUrlLog[] = [
                    'old_value' => $oldLabelUrl,
                    'new_value' => $newLabelUrl,
                    'id' => $outboundOrderPickingBatch->id
                ];
                $outboundOrderPickingBatch->label_url = $newLabelUrl;
                $outboundOrderPickingBatch->save();
            }
            $labelUrlBar->advance(1000);
        });
        // 如果文件存在删除文件
        $labelUrl = storage_path('logs/translate_outbound_order_picking_batches_label_url' . '_' . $mtype . '_' . $month . '.json');
        if (file_exists($labelUrl)) {
            unlink($labelUrl);
        }
        file_put_contents($labelUrl, json_encode($labelUrlLog, JSON_UNESCAPED_UNICODE));
        $labelUrlBar->finish();
        $this->info('label_url字段处理完成');
        // 处理label_url结束
        $this->info('outbound_order_picking_batches数据处理完成');
    }

    public function rollbackOutboundOrderPickingBatches($month, $mtype): void
    {
        $this->info('开始回滚outbound_order_picking_batches数据');
        if (!file_exists(storage_path('logs/translate_outbound_order_picking_batches_label_url' . '_' . $mtype . '_' . $month . '.json'))) {
            $this->info('没有需要回滚的数据');
            return;
        }
        $labelUrlLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_picking_batches_label_url' . '_' . $mtype . '_' . $month . '.json')), true);
        $progressBar = $this->output->createProgressBar(count($labelUrlLog));
        $progressBar->start();
        OutboundOrderPickingBatch::flushEventListeners();
        OutboundOrderPickingBatch::observe(AuditableObserver::class);
        collect($labelUrlLog)->chunk(1000)->each(function ($labelUrlLog) use ($progressBar) {
            foreach ($labelUrlLog as $labelUrl) {
                $outboundOrderPickingBatch = OutboundOrderPickingBatch::withTrashed()->find($labelUrl['id']);
                $outboundOrderPickingBatch->label_url = $labelUrl['old_value'];
                $outboundOrderPickingBatch->save();
            }
            $progressBar->advance(1000);
        });
        $progressBar->finish();
        $this->info('outbound_order_picking_batches数据回滚完成');
    }

    public function checkOutboundOrderPickingBatches($month, $mtype): void
    {
        $this->info('开始检查outbound_order_picking_batches数据');
        if (!file_exists(storage_path('logs/translate_outbound_order_picking_batches_label_url' . '_' . $mtype . '_' . $month . '.json'))) {
            $this->info('没有需要检查的数据');
            return;
        }
        $labelUrlLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_picking_batches_label_url' . '_' . $mtype . '_' . $month . '.json')), true);
        $progressBar = $this->output->createProgressBar(count($labelUrlLog));
        $progressBar->start();
        OutboundOrderPickingBatch::flushEventListeners();
        OutboundOrderPickingBatch::observe(AuditableObserver::class);
        collect($labelUrlLog)->chunk(1000)->each(function ($labelUrlLog) use ($progressBar) {
            foreach ($labelUrlLog as $labelUrl) {
                $outboundOrderPickingBatch = OutboundOrderPickingBatch::withTrashed()->find($labelUrl['id']);
                if ($outboundOrderPickingBatch->getAttributes()['label_url'] !== $labelUrl['new_value']) {
                    $this->error('label_url数据不一致');
                    die;
                }
            }
            $progressBar->advance(1000);
        });
        $progressBar->finish();
        $this->info('outbound_order_picking_batches数据检查完成');
    }

    /**
     * @desc 处理manifests数据 140 条
     * @return void
     */
    public function dealManifests(): void
    {
        $this->info('开始处理manifests数据');
        // 处理osm_url开始
        $this->info('处理osm_url字段');
        Manifest::flushEventListeners();
        Manifest::observe(AuditableObserver::class);
        $osmUrlLog = [];
        $osmUrlBar = $this->output->createProgressBar(Manifest::withTrashed()->whereNotNull('osm_url')->count());
        Manifest::whereNotNull('osm_url')->orderBy('id', 'desc')->get()->chunk(1000)->each(function ($manifests) use ($osmUrlBar, &$osmUrlLog) {
            foreach ($manifests as $manifest) {
                $oldOsmUrl = $manifest->getAttributes()['osm_url'];
                if (empty($oldOsmUrl)) {
                    continue;
                }
                $newOsmUrl = ltrim(parse_url($oldOsmUrl, PHP_URL_PATH), '/');
                $osmUrlLog[] = [
                    'old_value' => $oldOsmUrl,
                    'new_value' => $newOsmUrl,
                    'id' => $manifest->id
                ];
                $manifest->osm_url = $newOsmUrl;
                $manifest->save();
                $osmUrlBar->advance();
            }
        });
        // 如果文件存在删除文件
        $osmUrl = storage_path('logs/translate_manifests_osm_url.json');
        if (file_exists($osmUrl)) {
            unlink($osmUrl);
        }
        file_put_contents($osmUrl, json_encode($osmUrlLog, JSON_UNESCAPED_UNICODE));
        $osmUrlBar->finish();
        $this->info('osm_url字段处理完成');
        // 处理osm_url结束
        $this->info('manifests数据处理完成');
    }

    public function rollbackManifests(): void
    {
        $this->info('开始回滚manifests数据');
        $osmUrlLog = json_decode(file_get_contents(storage_path('logs/translate_manifests_osm_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($osmUrlLog));
        $progressBar->start();
        Manifest::flushEventListeners();
        Manifest::observe(AuditableObserver::class);
        foreach ($osmUrlLog as $osmUrl) {
            $manifest = Manifest::withTrashed()->find($osmUrl['id']);
            $manifest->osm_url = $osmUrl['old_value'];
            $manifest->save();
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('manifests数据回滚完成');
    }

    public function checkManifests(): void
    {
        $this->info('开始检查manifests数据');
        $osmUrlLog = json_decode(file_get_contents(storage_path('logs/translate_manifests_osm_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($osmUrlLog));
        $progressBar->start();
        Manifest::flushEventListeners();
        Manifest::observe(AuditableObserver::class);
        foreach ($osmUrlLog as $osmUrl) {
            $manifest = Manifest::withTrashed()->find($osmUrl['id']);
            if ($manifest->getAttributes()['osm_url'] !== $osmUrl['new_value']) {
                $this->error('osm_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('manifests数据检查完成');
    }

    /**
     * @desc 处理outbound_order_delivery_items数据 53 条
     * @return void
     */
    public function dealOutboundOrderDeliveryItemNewBarcodes(): void
    {
        $this->info('开始处理outbound_order_delivery_item_new_barcodes数据');
        // 处理new_barcode_image_url开始
        $this->info('处理new_barcode_image_url字段');
        OutboundOrderDeliveryItemNewBarcode::flushEventListeners();
        OutboundOrderDeliveryItemNewBarcode::observe(AuditableObserver::class);
        $newBarcodeImageUrlLog = [];
        $newBarcodeImageUrlBar = $this->output->createProgressBar(OutboundOrderDeliveryItemNewBarcode::withTrashed()->whereNotNull('new_barcode_image_url')->count());
        OutboundOrderDeliveryItemNewBarcode::withTrashed()->whereNotNull('new_barcode_image_url')->orderBy('id', 'desc')->get()->chunk(1000)->each(function ($outboundOrderDeliveryItemNewBarcodes) use ($newBarcodeImageUrlBar, &$newBarcodeImageUrlLog) {
            foreach ($outboundOrderDeliveryItemNewBarcodes as $outboundOrderDeliveryItemNewBarcode) {
                $oldNewBarcodeImageUrl = $outboundOrderDeliveryItemNewBarcode->getAttributes()['new_barcode_image_url'];
                if (empty($oldNewBarcodeImageUrl)) {
                    continue;
                }
                $newNewBarcodeImageUrl = ltrim(parse_url($oldNewBarcodeImageUrl, PHP_URL_PATH), '/');
                $newBarcodeImageUrlLog[] = [
                    'old_value' => $oldNewBarcodeImageUrl,
                    'new_value' => $newNewBarcodeImageUrl,
                    'id' => $outboundOrderDeliveryItemNewBarcode->id
                ];
                $outboundOrderDeliveryItemNewBarcode->new_barcode_image_url = $newNewBarcodeImageUrl;
                $outboundOrderDeliveryItemNewBarcode->save();
                $newBarcodeImageUrlBar->advance();
            }
        });
        // 如果文件存在删除文件
        $newBarcodeImageUrl = storage_path('logs/translate_outbound_order_delivery_item_new_barcodes_new_barcode_image_url.json');
        if (file_exists($newBarcodeImageUrl)) {
            unlink($newBarcodeImageUrl);
        }
        file_put_contents($newBarcodeImageUrl, json_encode($newBarcodeImageUrlLog, JSON_UNESCAPED_UNICODE));
        $newBarcodeImageUrlBar->finish();
        $this->info('new_barcode_image_url字段处理完成');
        // 处理new_barcode_image_url结束
        $this->info('outbound_order_delivery_item_new_barcodes数据处理完成');
    }

    public function rollbackOutboundOrderDeliveryItemNewBarcodes(): void
    {
        $this->info('开始回滚outbound_order_delivery_item_new_barcodes数据');
        $newBarcodeImageUrlLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_delivery_item_new_barcodes_new_barcode_image_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($newBarcodeImageUrlLog));
        $progressBar->start();
        OutboundOrderDeliveryItemNewBarcode::flushEventListeners();
        OutboundOrderDeliveryItemNewBarcode::observe(AuditableObserver::class);
        foreach ($newBarcodeImageUrlLog as $newBarcodeImageUrl) {
            $outboundOrderDeliveryItemNewBarcode = OutboundOrderDeliveryItemNewBarcode::withTrashed()->find($newBarcodeImageUrl['id']);
            $outboundOrderDeliveryItemNewBarcode->new_barcode_image_url = $newBarcodeImageUrl['old_value'];
            $outboundOrderDeliveryItemNewBarcode->save();
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('outbound_order_delivery_item_new_barcodes数据回滚完成');
    }

    public function checkOutboundOrderDeliveryItemNewBarcodes(): void
    {
        $this->info('开始检查outbound_order_delivery_item_new_barcodes数据');
        $newBarcodeImageUrlLog = json_decode(file_get_contents(storage_path('logs/translate_outbound_order_delivery_item_new_barcodes_new_barcode_image_url.json')), true);
        $progressBar = $this->output->createProgressBar(count($newBarcodeImageUrlLog));
        $progressBar->start();
        OutboundOrderDeliveryItemNewBarcode::flushEventListeners();
        OutboundOrderDeliveryItemNewBarcode::observe(AuditableObserver::class);
        foreach ($newBarcodeImageUrlLog as $newBarcodeImageUrl) {
            $outboundOrderDeliveryItemNewBarcode = OutboundOrderDeliveryItemNewBarcode::withTrashed()->find($newBarcodeImageUrl['id']);
            if ($outboundOrderDeliveryItemNewBarcode->getAttributes()['new_barcode_image_url'] !== $newBarcodeImageUrl['new_value']) {
                $this->error('new_barcode_image_url数据不一致');
                die;
            }
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->info('outbound_order_delivery_item_new_barcodes数据检查完成');
    }
}
