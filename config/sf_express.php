<?php

return [
    'env'  => env('APP_ENV', 'local'),
    'test' => [
        'sign_key'    => '123456',
        'access_code' => 'TEST123456',
        'check_word'  => 'TEST123456',
        'user_id'     => '80000',
    ],
    'prod' => [
        'sign_key'    => '123456',
        'access_code' => 'PROD123456',
        'check_word'  => 'PROD123456',
        'user_id'     => '80000',
    ],
];
