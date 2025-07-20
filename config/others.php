<?php

/**
 * 存放一些不好归类的配置文件
 */

return [
    "split_log_name" => "split_log_name",
    "migrate_log_file" => "migrate_log",
    "migrate_user_file" => "migrate_user.txt",
    "migrate_time" => env("MIGRATE_TIME", "2022-03-26 00:00:00"),
    "validate_source" => env('VALIDATE_SOURCE', true),
];
