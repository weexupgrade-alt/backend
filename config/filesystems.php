<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => 'local',

    /*
    |--------------------------------------------------------------------------
    | Default Cloud Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Many applications store files both locally and in the cloud. For this
    | reason, you may specify a default "cloud" driver here. This driver
    | will be bound as the Cloud disk implementation in the container.
    |
    */

    'cloud' => 's3',

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been setup for each driver as an example of the required options.
    |
    | Supported Drivers: "local", "ftp", "s3", "rackspace"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL') . '/storage',
            'visibility' => 'public',
        ],

        'labels' => [
            'driver' => 'local',
            'root' => storage_path('labels'),
        ],


        's3' => [
            'driver' => 's3',
            'key' => env('AWS_KEY'),
            'secret' => env('AWS_SECRET'),
            'region' => env('AWS_REGION'),
            'bucket' => env('AWS_BUCKET'),
        ],

        'qiniu' => [
            'driver' => 'qiniu',
            'domains' => [
                'default' => 'cdn-assets.zipto.cn',
                'https' => '',
                'custom' => 'cdn-assets.zipto.cn',
            ],
            'access_key' => 'iIccISIqgg6HhzOSCtsMiEgRWTBDFRtryCPCiWfb',
            'secret_key' => '6UCsPkrJ3t-3zcXZW3x0BFJQ0UuuDCw2OCAoUbEQ',
            'bucket' => 'zipto',
            'notify_url' => '',
            'access' => 'public'
        ],

        'oss' => [
            'driver' => 'oss',
            'access_key' => 'LTAI5tAJMaUXPQRHdQaU345A',
            'secret_key' => 'zeevmDoomzDRCa6v3blY66qCIX8keO',
            'bucket' => env('OSS_BUCKET', 'zipto'),
            'endpoint'   => env('OSS_ENDPOINT', 'oss-cn-hongkong.aliyuncs.com'),
            'isCName'    => true, // 如果 isCname 为 false，endpoint 应配置 oss 提供的域名如：`oss-cn-beijing.aliyuncs.com`，否则为自定义域名，，cname 或 cdn 请自行到阿里 oss 后台配置并绑定 bucket
            'domains' => env('OSS_DOMAINS', 'https://cdn-assets.iannil.net'),
            'access' => 'public'
        ]
    ],

];
