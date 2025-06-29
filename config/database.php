<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for all database work. Of course
    | you may use many connections at once using the Database library.
    |
    */

    'default' => env('DB_CONNECTION', 'mysql'),

    //主从库默认DB连接配置
    'master_slave_connection' => [
        //是否开启主从读写分离
        'enabled' => env('DB_MASTER_SLAVE_ENABLED', false),
        //是否开启请求主从读写分离
        'request_get_enabled' => env('DB_MASTER_SLAVE_REQUEST_GET_ENABLED', false),
        //主从读写分离使用的DB配置
        'default' => env('DB_MASTER_SLAVE_CONNECTION', 'pgsql-master-slave'),
        //主从读数据负载均衡
        'read_db_load_balancer' => [
            //开关
            'enabled' => env('READ_DB_LOAD_BALANCER_ENABLED', false),
            //算法，支持：weighted_random（加权随机），smooth_weighted（平滑加权轮询），consistent_hash（一致性哈希）
            'type' => env('READ_DB_LOAD_BALANCER_TYPE', 'weighted_random'), // 负载均衡类型

            //服务器，host暂只支持read和write，代表读切换到read（从库）和write（主库）
            'servers' => [
                ['host' => 'read', 'weight' => 10],
                ['host' => 'write', 'weight' => 0],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Here are each of the database connections setup for your application.
    | Of course, examples of configuring each database platform that is
    | supported by Laravel is shown below to make development simple.
    |
    |
    | All database work in Laravel is done through the PHP PDO facilities
    | so make sure you have the driver for your particular database of
    | choice installed on your machine before you begin development.
    |
    */

    'connections' => [
        'sqlite' => [
            'driver' => 'sqlite',
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'schema' => 'public',
            'sslmode' => 'prefer',
        ],

        //增加pgsql-master-slave配置。检查脚本等后续需要切换读写分离的地方使用此配置
        'pgsql-master-slave' => [
            //读操作连接db库
            'read' => [
                'host' => env('DB_READ_HOST', '127.0.0.1'),
                'port' => env('DB_READ_PORT', '5432'),
            ],
            //写操作连接db库
            'write' => [
                'host' => env('DB_HOST', '127.0.0.1'),
                'port' => env('DB_PORT', '5432'),
            ],
            //设置为 true 的话，在写入操作后的同一个请求生命周期中，写入后的数据会被立刻读取到，底层原理其实就是读操作也从写数据库读取，因为写数据库始终是最新数据，从而避免主从同步延迟导致的数据不一致
            'sticky' => true,
            'driver' => 'pgsql',
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'schema' => 'public',
            'sslmode' => 'prefer',
        ],

        # 主服务
        'pgsql_main' => [
            'driver' => 'pgsql',
            'host' => env('DB_MAIN_HOST', '127.0.0.1'),
            'port' => env('DB_MAIN_PORT', '5432'),
            'database' => env('DB_MAIN_DATABASE', 'forge'),
            'username' => env('DB_MAIN_USERNAME', 'forge'),
            'password' => env('DB_MAIN_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'schema' => 'public',
            'sslmode' => 'prefer',
        ],

        'pg_grey' => [
            'driver' => 'pgsql',
            'host' => env('DB_GREY_HOST', '127.0.0.1'),
            'port' => env('DB_GREY_PORT', '5432'),
            'database' => env('DB_GREY_DATABASE', 'forge'),
            'username' => env('DB_GREY_USERNAME', 'forge'),
            'password' => env('DB_GREY_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'schema' => 'public',
            'sslmode' => 'prefer',
        ]

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run in the database.
    |
    */

    'migrations' => 'migrations',

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer set of commands than a typical key-value systems
    | such as APC or Memcached. Laravel makes it easy to dig right in.
    |
    */

    'redis' => [
        'client' => 'predis',
        'default' => [
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'password' => env('REDIS_PASSWORD', null),
            'port' => env('REDIS_PORT', 6379),
            'database' => env('REDIS_DB', 0),
        ],
        'sequence' => [
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'password' => env('REDIS_PASSWORD', null),
            'port' => env('REDIS_PORT', 6379),
            'database' => env('REDIS_DB_SEQUENCE', 7),
        ],
    ],
];
