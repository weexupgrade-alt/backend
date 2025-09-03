<?php

use App\Models\FinancialTransaction;
use App\User;
use App\AdminUser;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(FinancialTransaction::class, function (Faker $faker) {
    $types = FinancialTransaction::getTypes();
    $type = $faker->randomElement($types);

    // 根据类型设置返款类型
    $refundType = null;
    if ($type === FinancialTransaction::TYPE_REFUND) {
        $refundTypes = FinancialTransaction::getRefundTypes();
        $refundType = $faker->randomElement($refundTypes);
    }

    // 生成费用明目数据
    $chargeItems = null;
    if ($type === FinancialTransaction::TYPE_SURCHARGE) {
        $chargeItems = [
            [
                'name' => $faker->word,
                'amount' => $faker->randomFloat(2, 1, 100),
                'currency' => 'USD'
            ],
            [
                'name' => $faker->word,
                'amount' => $faker->randomFloat(2, 1, 50),
                'currency' => 'USD'
            ]
        ];
    }

    // 生成流水列表数据
    $statements = null;
    if ($type === FinancialTransaction::TYPE_REFUND && $refundType === FinancialTransaction::REFUND_TYPE_STATEMENT) {
        $statements = [
            [
                'statement_id' => 'W' . $faker->unique()->numerify('##########'),
                'refund' => $faker->randomFloat(2, 10, 500),
                'currency' => 'USD',
                'remark' => $faker->word
            ]
        ];
    }

    return [
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
        'admin_id' => function () {
            return factory(AdminUser::class)->create()->id;
        },
        'type' => $type,
        'refund_type' => $refundType,
        'state' => $faker->randomElement([
            FinancialTransaction::STATE_DRAFT,
            FinancialTransaction::STATE_PENDING_REVIEW,
            FinancialTransaction::STATE_FINISHED,
            FinancialTransaction::STATE_REJECTED
        ]),
        'currency' => $faker->randomElement(['USD', 'CAD']),
        'amount' => $faker->randomFloat(2, 1, 1000),
        'remark' => $faker->optional()->word,
        'charge_items' => $chargeItems,
        'statements' => $statements,
        'attachments' => null,
        'images' => null,
        'charged_at' => $faker->dateTimeBetween('+1 days', '+30 days')->format('Y-m-d H:i:s'),
        'review_state' => $faker->optional()->randomElement([
            FinancialTransaction::REVIEW_STATE_APPROVE,
            FinancialTransaction::REVIEW_STATE_REJECT
        ]),
        'review_admin_id' => $faker->optional()->numberBetween(1, 10),
        'review_reason' => $faker->optional()->word,
        'reviewed_at' => null,
        'reviewer_roles' => $faker->optional()->randomElements([1, 2, 3], $faker->numberBetween(1, 2)),
        'reviewer_users' => $faker->optional()->randomElements([1, 2, 3, 4, 5], $faker->numberBetween(1, 3)),
        'statementId' => $faker->optional()->word
    ];
});

// 创建草稿状态的财务交易
$factory->state(FinancialTransaction::class, 'draft', function (Faker $faker) {
    return [
        'state' => FinancialTransaction::STATE_DRAFT,
        'review_state' => null,
        'review_admin_id' => null,
        'review_reason' => null,
        'reviewed_at' => null
    ];
});

// 创建等待审核状态的财务交易
$factory->state(FinancialTransaction::class, 'pending_review', function (Faker $faker) {
    return [
        'state' => FinancialTransaction::STATE_PENDING_REVIEW,
        'review_state' => null,
        'review_admin_id' => null,
        'review_reason' => null,
        'reviewed_at' => null
    ];
});

// 创建已完成状态的财务交易
$factory->state(FinancialTransaction::class, 'finished', function (Faker $faker) {
    return [
        'state' => FinancialTransaction::STATE_FINISHED,
        'review_state' => FinancialTransaction::REVIEW_STATE_APPROVE,
        'review_admin_id' => function () {
            return factory(AdminUser::class)->create()->id;
        },
        'review_reason' => $faker->word,
        'reviewed_at' => $faker->dateTimeBetween('-1 week', 'now')->format('Y-m-d H:i:s')
    ];
});

// 创建被拒绝状态的财务交易
$factory->state(FinancialTransaction::class, 'rejected', function (Faker $faker) {
    return [
        'state' => FinancialTransaction::STATE_REJECTED,
        'review_state' => FinancialTransaction::REVIEW_STATE_REJECT,
        'review_admin_id' => function () {
            return factory(AdminUser::class)->create()->id;
        },
        'review_reason' => $faker->word,
        'reviewed_at' => $faker->dateTimeBetween('-1 week', 'now')->format('Y-m-d H:i:s')
    ];
});

// 创建返款类型的财务交易
$factory->state(FinancialTransaction::class, 'refund', function (Faker $faker) {
    $refundTypes = FinancialTransaction::getRefundTypes();
    $refundType = $faker->randomElement($refundTypes);

    $statements = null;
    if ($refundType === FinancialTransaction::REFUND_TYPE_STATEMENT) {
        $statements = [
            [
                'statement_id' => 'S' . $faker->unique()->numerify('##########'),
                'refund' => $faker->randomFloat(2, 10, 500),
                'currency' => 'USD',
                'remark' => $faker->word
            ]
        ];
    }

    return [
        'type' => FinancialTransaction::TYPE_REFUND,
        'refund_type' => $refundType,
        'statements' => $statements,
        'charge_items' => null
    ];
});

// 创建额外扣费类型的财务交易
$factory->state(FinancialTransaction::class, 'surcharge', function (Faker $faker) {
    return [
        'type' => FinancialTransaction::TYPE_SURCHARGE,
        'refund_type' => null,
        'charge_items' => [
            [
                'key' => 'SHIPPING',
                'name' => $faker->word,
                'amount' => $faker->randomFloat(2, 1, 100),
                'currency' => 'USD'
            ],
            [
                'key' => 'HANDLE',
                'name' => $faker->word,
                'amount' => $faker->randomFloat(2, 1, 50),
                'currency' => 'USD'
            ]
        ],
        'statements' => null
    ];
});

// 创建虚拟充值类型的财务交易
$factory->state(FinancialTransaction::class, 'virtual_recharge', function (Faker $faker) {
    return [
        'type' => FinancialTransaction::TYPE_VIRTUAL_RECHARGE,
        'refund_type' => null,
        'charge_items' => null,
        'statements' => null,
        'charged_at' => $faker->dateTimeBetween('-1 week', 'now')->format('Y-m-d H:i:s')
    ];
});
