<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Horizon Domain
    |--------------------------------------------------------------------------
    |
    | This is the subdomain where Horizon will be accessible from. If this
    | setting is null, Horizon will reside under the same domain as the
    | application. Otherwise, this value will serve as the subdomain.
    |
    */

    'domain' => null,

    /*
    |--------------------------------------------------------------------------
    | Horizon Path
    |--------------------------------------------------------------------------
    |
    | This is the URI path where Horizon will be accessible from. Feel free
    | to change this path to anything you like. Note that the URI will not
    | affect the paths of its internal API that aren't exposed to users.
    |
    */

    'path' => 'horizon',

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Connection
    |--------------------------------------------------------------------------
    |
    | This is the name of the Redis connection where Horizon will store the
    | meta information required for it to function. It includes the list
    | of supervisors, failed jobs, job metrics, and other information.
    |
    */

    'use' => 'default',

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Prefix
    |--------------------------------------------------------------------------
    |
    | This prefix will be used when storing all Horizon data in Redis. You
    | may modify the prefix when you are running multiple installations
    | of Horizon on the same server so that they don't have problems.
    |
    */

    'prefix' => env('HORIZON_PREFIX', 'horizon:'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Route Middleware
    |--------------------------------------------------------------------------
    |
    | These middleware will get attached onto each Horizon route, giving you
    | the chance to add your own middleware to this list or change any of
    | the existing middleware. Or, you can simply stick with this list.
    |
    */

    'middleware' => ['web', 'auth.basic'],

    /*
    |--------------------------------------------------------------------------
    | Queue Wait Time Thresholds
    |--------------------------------------------------------------------------
    |
    | This option allows you to configure when the LongWaitDetected event
    | will be fired. Every connection / queue combination may have its
    | own, unique threshold (in seconds) before this event is fired.
    |
    */

    'waits' => [
        'redis:default' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Job Trimming Times
    |--------------------------------------------------------------------------
    |
    | Here you can configure for how long (in minutes) you desire Horizon to
    | persist the recent and failed jobs. Typically, recent jobs are kept
    | for one hour while all failed jobs are stored for an entire week.
    |
    */

    'trim' => [
        'recent' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    /*
    |--------------------------------------------------------------------------
    | Fast Termination
    |--------------------------------------------------------------------------
    |
    | When this option is enabled, Horizon's "terminate" command will not
    | wait on all of the workers to terminate unless the --wait option
    | is provided. Fast termination can shorten deployment delay by
    | allowing a new instance of Horizon to start while the last
    | instance will continue to terminate each of its workers.
    |
    */

    'fast_termination' => false,

    /*
    |--------------------------------------------------------------------------
    | Memory Limit (MB)
    |--------------------------------------------------------------------------
    |
    | This value describes the maximum amount of memory the Horizon worker
    | may consume before it is terminated and restarted. You should set
    | this value according to the resources available to your server.
    |
    */

    'memory_limit' => 2048,

    /*
    |--------------------------------------------------------------------------
    | Queue Worker Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may define the queue worker settings used by your application
    | in all environments. These supervisors and settings handle all your
    | queued jobs and will be provisioned by Horizon during deployment.
    |
    */

    'environments' => [
        'production' => [
            'supervisor-1' => [
                'connection' => 'redis',
                'queue' => ['default', 'charge'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-2' => [
                'connection' => 'redis',
                'queue' => ['message'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-3' => [
                'connection' => 'redis',
                'queue' => ['charge_schedule'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 2,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'sleep' => 3,
            ],
            'supervisor-4' => [
                'connection' => 'redis',
                'queue' => ['charge_schedule_make1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 2,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'sleep' => 2,
            ],
            'supervisor-5' => [
                'connection' => 'redis',
                'queue' => ['backend_task'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
            'supervisor-6' => [
                'connection' => 'redis',
                'queue' => ['backend_task_second'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
            'supervisor-7' => [
                'connection' => 'redis',
                'queue' => ['backend_task_osm'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 1800,
                'sleep' => 3,
            ],
            'supervisor-8' => [
                'connection' => 'redis',
                'queue' => ['inventory_1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-9' => [
                'connection' => 'redis',
                'queue' => ['inventory_2'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-10' => [
                'connection' => 'redis',
                'queue' => ['robot'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 3,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-11' => [
                'connection' => 'redis',
                'queue' => ['commodity_merge'],
                'balance' => 'false',
                'processes' => 8, // 同时8个查询
                'tries' => 1,
                'backoff' => 3,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-12' => [
                'connection' => 'redis',
                'queue' => [
                    'temu:warehouse-stock-apply-received',
                    'temu:sku-info-change',
                    'temu:warehouse-inventory-change',
                    'temu:warehouse-stock-apply-change-status',
                    'temu:order-shipping-info-push',
                    'temu:order-cancel-status',
                    'temu:order-confirm-status',
                    'temu:order-status-change',
                    'temu:bulk-order-status-change',
                    'temu:bulk-order-cancel-status',
                    'temu:cooperation-change-push',
                    'temu:delivery-fee-calc',
                    'temu:bulk-order-confirm-status',
                    'temu:bulk-order-admin-delete-status',
                    'temu:order-admin-delete-status',
                    'temu:outbound-order-info-push',
                    'temu:bulk-outbound-order-info-push',
                    'temu:time-out-retry',
                    'temu:scan-form-apply',
                    'temu:scan-form-query',
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-13' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_83177'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-14' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82911'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-15' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82299'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-16' => [
                'connection' => 'redis',
                'queue' => ['backend_task_massive_confirm'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-17' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82978'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-18' => [
                'connection' => 'redis',
                'queue' => ['sequence'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-19' => [
                'connection' => 'redis',
                'queue' => ['unpaid-orders'],
                'balance' => 'false',
                'processes' => 10, // 为了提高效率 10个进程
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
            ],
            'supervisor-20' => [
                'connection' => 'redis',
                'queue' => ['compare-charge'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-21' => [
                'connection' => 'redis',
                'queue' => ['sync_order_logistics_status'],
                'balance' => 'auto',
                'processes' => 15, // 为了提高效率 15个进程
                'tries' => 1,
                'backoff' => 30,
                'timeout' => 60,
                'sleep' => 1,
            ],
            'supervisor-22' => [
                'connection' => 'redis',
                'queue' => ['charge-0'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-23' => [
                'connection' => 'redis',
                'queue' => ['charge-1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-24' => [
                'connection' => 'redis',
                'queue' => [
                    'tiktok:order-shipping-info-push',
                    'tiktok:order-exception-status',
                    'tiktok:order-info-push',
                    'tiktok:order-confirm-status',
                    'tiktok:order-request-cancel',
                    'tiktok:order-cancel-status',
                    'tiktok:order-check-status',
                    'tiktok:bulk-order-confirm-status',
                    'tiktok:bulk-order-exception-status',
                    'tiktok:bulk-order-info-push',
                    'tiktok:bulk-order-request-cancel',
                    'tiktok:bulk-order-cancel-status',
                    'tiktok:bulk-order-check-status'
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-25' => [
                'connection' => 'redis',
                'queue' => ['backend_task_v3_api'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-26' => [
                'connection' => 'redis',
                'queue' => ['backend_task_osm_v3_api'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-27' => [
                'connection' => 'redis',
                'queue' => ['backend_task_1'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-28' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_1'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-29' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_2'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-30' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_3'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-31' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_4'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-32' => [
                'connection' => 'redis',
                'queue' => [
                    'sf-express:sku-info-change',
                    'sf-express:bulk-order-confirm-status',
                    'sf-express:customer-label-order-cancel-status',
                    'sf-express:customer-label-order-status-change',
                    'sf-express:customer-label-order-detail-push',
                    'sf-express:inventory-change',
                    'sf-express:inbound-order-confirm-status',
                    'sf-express:customer-inbound-order-detail-push',
                    'sf-express:inbound-order-status-change',
                    'sf-express:customer-label-order-admin-delete-status',
                    'sf-express:transfer-order-confirm-status',
                    'sf-express:transfer-order-admin-delete-status',
                    'sf-express:transfer-order-status-change',
                    'sf-express:transfer-order-detail-push',
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-33' => [
                'connection' => 'redis',
                'queue' => ['validate_label_consistency'],
                'balance' => 'auto',
                'processes' => 15,
                'tries' => 1,
                'backoff' => 30,
                'timeout' => 60,
                'sleep' => 1,
            ],
            'supervisor-34' => [
                'connection' => 'redis',
                'queue' => ['backend_task_daily_task'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
        ],
        'grey' => [
            'supervisor-1' => [
                'connection' => 'redis',
                'queue' => ['default', 'charge'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-2' => [
                'connection' => 'redis',
                'queue' => ['message'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-3' => [
                'connection' => 'redis',
                'queue' => ['charge_schedule'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 2,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'sleep' => 3,
            ],
            'supervisor-4' => [
                'connection' => 'redis',
                'queue' => ['charge_schedule_make1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 2,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'sleep' => 2,
            ],
            'supervisor-5' => [
                'connection' => 'redis',
                'queue' => ['backend_task'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
            'supervisor-6' => [
                'connection' => 'redis',
                'queue' => ['backend_task_second'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
            'supervisor-7' => [
                'connection' => 'redis',
                'queue' => ['backend_task_osm'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 1800,
                'sleep' => 3,
            ],
            'supervisor-8' => [
                'connection' => 'redis',
                'queue' => ['inventory_1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-9' => [
                'connection' => 'redis',
                'queue' => ['inventory_2'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-10' => [
                'connection' => 'redis',
                'queue' => ['robot'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-11' => [
                'connection' => 'redis',
                'queue' => ['commodity_merge'],
                'balance' => 'false',
                'processes' => 8, // 同时8个查询
                'tries' => 1,
                'backoff' => 3,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-12' => [
                'connection' => 'redis',
                'queue' => [
                    'temu:warehouse-stock-apply-received',
                    'temu:sku-info-change',
                    'temu:warehouse-inventory-change',
                    'temu:warehouse-stock-apply-change-status',
                    'temu:order-shipping-info-push',
                    'temu:order-cancel-status',
                    'temu:order-confirm-status',
                    'temu:order-status-change',
                    'temu:bulk-order-status-change',
                    'temu:bulk-order-cancel-status',
                    'temu:cooperation-change-push',
                    'temu:delivery-fee-calc',
                    'temu:bulk-order-confirm-status',
                    'temu:bulk-order-admin-delete-status',
                    'temu:order-admin-delete-status',
                    'temu:outbound-order-info-push',
                    'temu:bulk-outbound-order-info-push',
                    'temu:time-out-retry',
                    'temu:scan-form-apply',
                    'temu:scan-form-query',
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-13' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_83177'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-14' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82911'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-15' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82299'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-16' => [
                'connection' => 'redis',
                'queue' => ['backend_task_massive_confirm'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-17' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82978'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-18' => [
                'connection' => 'redis',
                'queue' => ['sequence'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-19' => [
                'connection' => 'redis',
                'queue' => ['unpaid-orders'],
                'balance' => 'false',
                'processes' => 10, // 为了提高效率 10个进程
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
            ],
            'supervisor-20' => [
                'connection' => 'redis',
                'queue' => ['compare-charge'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-21' => [
                'connection' => 'redis',
                'queue' => ['sync_order_logistics_status'],
                'balance' => 'auto',
                'processes' => 15, // 为了提高效率 15个进程
                'tries' => 1,
                'backoff' => 30,
                'timeout' => 60,
                'sleep' => 1,
            ],
            'supervisor-22' => [
                'connection' => 'redis',
                'queue' => ['charge-0'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-23' => [
                'connection' => 'redis',
                'queue' => ['charge-1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-24' => [
                'connection' => 'redis',
                'queue' => [
                    'tiktok:order-shipping-info-push',
                    'tiktok:order-exception-status',
                    'tiktok:order-info-push',
                    'tiktok:order-confirm-status',
                    'tiktok:order-request-cancel',
                    'tiktok:order-cancel-status',
                    'tiktok:order-check-status',
                    'tiktok:bulk-order-confirm-status',
                    'tiktok:bulk-order-exception-status',
                    'tiktok:bulk-order-info-push',
                    'tiktok:bulk-order-request-cancel',
                    'tiktok:bulk-order-cancel-status',
                    'tiktok:bulk-order-check-status'
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-25' => [
                'connection' => 'redis',
                'queue' => ['backend_task_v3_api'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-26' => [
                'connection' => 'redis',
                'queue' => ['backend_task_osm_v3_api'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-27' => [
                'connection' => 'redis',
                'queue' => ['backend_task_1'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-28' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_1'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-29' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_2'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-30' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_3'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-31' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_4'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-32' => [
                'connection' => 'redis',
                'queue' => [
                    'sf-express:sku-info-change',
                    'sf-express:bulk-order-confirm-status',
                    'sf-express:customer-label-order-cancel-status',
                    'sf-express:customer-label-order-status-change',
                    'sf-express:customer-label-order-detail-push',
                    'sf-express:inventory-change',
                    'sf-express:inbound-order-confirm-status',
                    'sf-express:customer-inbound-order-detail-push',
                    'sf-express:inbound-order-status-change',
                    'sf-express:customer-label-order-admin-delete-status',
                    'sf-express:transfer-order-confirm-status',
                    'sf-express:transfer-order-admin-delete-status',
                    'sf-express:transfer-order-status-change',
                    'sf-express:transfer-order-detail-push',
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-33' => [
                'connection' => 'redis',
                'queue' => ['validate_label_consistency'],
                'balance' => 'auto',
                'processes' => 15,
                'tries' => 1,
                'backoff' => 30,
                'timeout' => 60,
                'sleep' => 1,
            ],
            'supervisor-34' => [
                'connection' => 'redis',
                'queue' => ['backend_task_daily_task'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
        ],
        'develop' => [
            'supervisor-1' => [
                'connection' => 'redis',
                'queue' => ['default', 'charge'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-2' => [
                'connection' => 'redis',
                'queue' => ['message'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-3' => [
                'connection' => 'redis',
                'queue' => ['charge_schedule'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 2,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'sleep' => 3,
            ],
            'supervisor-4' => [
                'connection' => 'redis',
                'queue' => ['charge_schedule_make1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 2,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'sleep' => 2,
            ],
            'supervisor-5' => [
                'connection' => 'redis',
                'queue' => ['backend_task'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
            'supervisor-6' => [
                'connection' => 'redis',
                'queue' => ['backend_task_second'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
            'supervisor-7' => [
                'connection' => 'redis',
                'queue' => ['backend_task_osm'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 1800,
                'sleep' => 3,
            ],
            'supervisor-8' => [
                'connection' => 'redis',
                'queue' => ['inventory_1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-9' => [
                'connection' => 'redis',
                'queue' => ['inventory_2'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-10' => [
                'connection' => 'redis',
                'queue' => ['robot'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-11' => [
                'connection' => 'redis',
                'queue' => ['commodity_merge'],
                'balance' => 'false',
                'processes' => 8, // 同时8个查询
                'tries' => 1,
                'backoff' => 3,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-12' => [
                'connection' => 'redis',
                'queue' => [
                    'temu:warehouse-stock-apply-received',
                    'temu:sku-info-change',
                    'temu:warehouse-inventory-change',
                    'temu:warehouse-stock-apply-change-status',
                    'temu:order-shipping-info-push',
                    'temu:order-cancel-status',
                    'temu:order-confirm-status',
                    'temu:order-status-change',
                    'temu:bulk-order-status-change',
                    'temu:bulk-order-cancel-status',
                    'temu:cooperation-change-push',
                    'temu:delivery-fee-calc',
                    'temu:bulk-order-confirm-status',
                    'temu:bulk-order-admin-delete-status',
                    'temu:order-admin-delete-status',
                    'temu:outbound-order-info-push',
                    'temu:bulk-outbound-order-info-push',
                    'temu:time-out-retry',
                    'temu:scan-form-apply',
                    'temu:scan-form-query',
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-13' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_83177'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-14' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82911'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-15' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82299'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-16' => [
                'connection' => 'redis',
                'queue' => ['backend_task_massive_confirm'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-17' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82978'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-18' => [
                'connection' => 'redis',
                'queue' => ['sequence'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-19' => [
                'connection' => 'redis',
                'queue' => ['unpaid-orders'],
                'balance' => 'false',
                'processes' => 10, // 为了提高效率 10个进程
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
            ],
            'supervisor-20' => [
                'connection' => 'redis',
                'queue' => ['compare-charge'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-21' => [
                'connection' => 'redis',
                'queue' => ['sync_order_logistics_status'],
                'balance' => 'auto',
                'processes' => 15, // 为了提高效率 15个进程
                'tries' => 1,
                'backoff' => 30,
                'timeout' => 60,
                'sleep' => 1,
            ],
            'supervisor-22' => [
                'connection' => 'redis',
                'queue' => ['charge-0'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-23' => [
                'connection' => 'redis',
                'queue' => ['charge-1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-24' => [
                'connection' => 'redis',
                'queue' => [
                    'tiktok:order-shipping-info-push',
                    'tiktok:order-exception-status',
                    'tiktok:order-info-push',
                    'tiktok:order-confirm-status',
                    'tiktok:order-request-cancel',
                    'tiktok:order-cancel-status',
                    'tiktok:order-check-status',
                    'tiktok:bulk-order-confirm-status',
                    'tiktok:bulk-order-exception-status',
                    'tiktok:bulk-order-info-push',
                    'tiktok:bulk-order-request-cancel',
                    'tiktok:bulk-order-cancel-status',
                    'tiktok:bulk-order-check-status'
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-25' => [
                'connection' => 'redis',
                'queue' => ['backend_task_v3_api'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-26' => [
                'connection' => 'redis',
                'queue' => ['backend_task_osm_v3_api'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-27' => [
                'connection' => 'redis',
                'queue' => ['backend_task_1'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-28' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_1'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-29' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_2'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-30' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_3'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-31' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_4'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-32' => [
                'connection' => 'redis',
                'queue' => [
                    'sf-express:sku-info-change',
                    'sf-express:bulk-order-confirm-status',
                    'sf-express:customer-label-order-cancel-status',
                    'sf-express:customer-label-order-status-change',
                    'sf-express:customer-label-order-detail-push',
                    'sf-express:inventory-change',
                    'sf-express:inbound-order-confirm-status',
                    'sf-express:customer-inbound-order-detail-push',
                    'sf-express:inbound-order-status-change',
                    'sf-express:customer-label-order-admin-delete-status',
                    'sf-express:transfer-order-confirm-status',
                    'sf-express:transfer-order-admin-delete-status',
                    'sf-express:transfer-order-status-change',
                    'sf-express:transfer-order-detail-push',
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-33' => [
                'connection' => 'redis',
                'queue' => ['validate_label_consistency'],
                'balance' => 'auto',
                'processes' => 15,
                'tries' => 1,
                'backoff' => 30,
                'timeout' => 60,
                'sleep' => 1,
            ],
            'supervisor-34' => [
                'connection' => 'redis',
                'queue' => ['backend_task_daily_task'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
        ],

        'local' => [
            'supervisor-1' => [
                'connection' => 'redis',
                'queue' => ['default', 'charge'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-2' => [
                'connection' => 'redis',
                'queue' => ['message'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-3' => [
                'connection' => 'redis',
                'queue' => ['charge_schedule'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 2,
                'backoff' => 10,
                'timeout' => 60,
                'sleep' => 3,
            ],
            'supervisor-4' => [
                'connection' => 'redis',
                'queue' => ['charge_schedule_make1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 2,
                'backoff' => 10,
                'timeout' => 60,
                'sleep' => 2,
            ],
            'supervisor-5' => [
                'connection' => 'redis',
                'queue' => ['backend_task'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
            'supervisor-6' => [
                'connection' => 'redis',
                'queue' => ['backend_task_second'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
            'supervisor-7' => [
                'connection' => 'redis',
                'queue' => ['backend_task_osm'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 1800,
                'sleep' => 3,
            ],
            'supervisor-8' => [
                'connection' => 'redis',
                'queue' => ['inventory_1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => 60,
            ],
            'supervisor-9' => [
                'connection' => 'redis',
                'queue' => ['inventory_2'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => 60,
            ],
            'supervisor-10' => [
                'connection' => 'redis',
                'queue' => ['robot'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => 60,
            ],
            'supervisor-11' => [
                'connection' => 'redis',
                'queue' => ['commodity_merge'],
                'balance' => 'false',
                'processes' => 8, // 同时8个查询
                'tries' => 1,
                'backoff' => 3,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-12' => [
                'connection' => 'redis',
                'queue' => [
                    'temu:warehouse-stock-apply-received',
                    'temu:sku-info-change',
                    'temu:warehouse-inventory-change',
                    'temu:warehouse-stock-apply-change-status',
                    'temu:order-shipping-info-push',
                    'temu:order-cancel-status',
                    'temu:order-confirm-status',
                    'temu:order-status-change',
                    'temu:bulk-order-status-change',
                    'temu:bulk-order-cancel-status',
                    'temu:cooperation-change-push',
                    'temu:delivery-fee-calc',
                    'temu:bulk-order-confirm-status',
                    'temu:bulk-order-admin-delete-status',
                    'temu:order-admin-delete-status',
                    'temu:outbound-order-info-push',
                    'temu:bulk-outbound-order-info-push',
                    'temu:time-out-retry',
                    'temu:scan-form-apply',
                    'temu:scan-form-query',
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-13' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_83177'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-14' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82911'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-15' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82299'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-16' => [
                'connection' => 'redis',
                'queue' => ['backend_task_massive_confirm'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-17' => [
                'connection' => 'redis',
                'queue' => ['backend_task_user_82978'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-18' => [
                'connection' => 'redis',
                'queue' => ['sequence'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-19' => [
                'connection' => 'redis',
                'queue' => ['unpaid-orders'],
                'balance' => 'false',
                'processes' => 10, // 为了提高效率 10个进程
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
            ],
            'supervisor-20' => [
                'connection' => 'redis',
                'queue' => ['compare-charge'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-21' => [
                'connection' => 'redis',
                'queue' => ['sync_order_logistics_status'],
                'balance' => 'auto',
                'processes' => 15, // 为了提高效率 15个进程
                'tries' => 1,
                'backoff' => 30,
                'timeout' => 60,
                'sleep' => 1,
            ],
            'supervisor-22' => [
                'connection' => 'redis',
                'queue' => ['charge-0'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-23' => [
                'connection' => 'redis',
                'queue' => ['charge-1'],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
            ],
            'supervisor-24' => [
                'connection' => 'redis',
                'queue' => [
                    'tiktok:order-shipping-info-push',
                    'tiktok:order-exception-status',
                    'tiktok:order-info-push',
                    'tiktok:order-confirm-status',
                    'tiktok:order-request-cancel',
                    'tiktok:order-cancel-status',
                    'tiktok:order-check-status',
                    'tiktok:bulk-order-confirm-status',
                    'tiktok:bulk-order-exception-status',
                    'tiktok:bulk-order-info-push',
                    'tiktok:bulk-order-request-cancel',
                    'tiktok:bulk-order-cancel-status',
                    'tiktok:bulk-order-check-status'
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-25' => [
                'connection' => 'redis',
                'queue' => ['backend_task_v3_api'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-26' => [
                'connection' => 'redis',
                'queue' => ['backend_task_osm_v3_api'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => env('QUEUE_TIMEOUT', 70),
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-27' => [
                'connection' => 'redis',
                'queue' => ['backend_task_1'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-28' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_1'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-29' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_2'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-30' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_3'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-31' => [
                'connection' => 'redis',
                'queue' => ['backend_task_vip_4'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 60,
                'retry_after' => 90,
                'sleep' => 3,
            ],
            'supervisor-32' => [
                'connection' => 'redis',
                'queue' => [
                    'sf-express:sku-info-change',
                    'sf-express:bulk-order-confirm-status',
                    'sf-express:customer-label-order-cancel-status',
                    'sf-express:customer-label-order-status-change',
                    'sf-express:customer-label-order-detail-push',
                    'sf-express:inventory-change',
                    'sf-express:inbound-order-confirm-status',
                    'sf-express:customer-inbound-order-detail-push',
                    'sf-express:inbound-order-status-change',
                    'sf-express:customer-label-order-admin-delete-status',
                    'sf-express:transfer-order-confirm-status',
                    'sf-express:transfer-order-admin-delete-status',
                    'sf-express:transfer-order-status-change',
                    'sf-express:transfer-order-detail-push',
                ],
                'balance' => 'false',
                'processes' => 1,
                'tries' => 1,
                'backoff' => 10,
                'timeout' => env('QUEUE_TIMEOUT', 70),
            ],
            'supervisor-33' => [
                'connection' => 'redis',
                'queue' => ['validate_label_consistency'],
                'balance' => 'auto',
                'processes' => 15,
                'tries' => 1,
                'backoff' => 30,
                'timeout' => 60,
                'sleep' => 1,
            ],
            'supervisor-34' => [
                'connection' => 'redis',
                'queue' => ['backend_task_daily_task'],
                'balance' => 'false',
                'processes' => 1,   //注意！一定只能是单一线程。不能是复数线程。并发有风险。
                'tries' => 1,   //注意！不重试,因为有危险,而且目前进度也是按成功数+失败数来计算的。
                'backoff' => 30,
                'timeout' => 120,
                'retry_after' => 130,
                'sleep' => 3,
            ],
        ],
    ],
];
