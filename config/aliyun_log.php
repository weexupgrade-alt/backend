<?php

return [
    'push' => env('PUSH_LOG_TO_ALIYUN', false),
    'access_key_id' => env('ALIYUN_LOG_KEY', null),
    'access_key_secret' => env('ALIYUN_LOG_SECRET', null),
    'endpoint' => env('ALIYUN_LOG_ENDPOINT', null),
    'project' => env('ALIYUN_LOG_PROJECT', null),
    'async_max_cache' => 500 ,  // 最多缓存多少条即推送一次
    'async_max_second' => 60 ,  // 最多缓存多少秒即推送一次
    'async_max_length' => 8388608 ,  // 积累了多少字节的日志即推送一次，当前 8M
];
