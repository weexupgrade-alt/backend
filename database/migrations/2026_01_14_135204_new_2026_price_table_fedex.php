<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class New2026PriceTableFedex extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //FedEx_GRD_LARGE 超长、超大、超重附加费调整
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update([
            'over_extra_price_and_rules' => json_encode([
                'over_long_price' => [
                    'range' => [
                        '2-4' => 6,
                        '5-6' => 6.5,
                        '7-8' => 7
                    ],
                    'params' => 'shipping_zone'
                ],
                'over_weight_price' => [
                    'range' => [
                        '2-4' => 8.5,
                        '5-6' => 9,
                        '7-8' => 9.5
                    ],
                    'params' => 'shipping_zone'
                ],
                'over_large_price' => [
                    'range' => [
                        '2-4' => 75,
                        '5-6' => 85,
                        '7-8' => 90
                    ],
                    'params' => 'shipping_zone'
                ],
                //超长附加费：或 长宽高＞156000CM³（立方厘米）
                'over_long_rule' => [
                    'or' => [
                        ['and' => ['Length >= 121', 'Length <= 243']],
                        'Width > 76',
                        ['and' => ['Length+(Width+Height)*2 >= 266']],
                        'Length*Width*Height > 156000'
                    ]
                ],
                //超重附加费：包裹实重＞22500G， 新增 且 实重≤49500G
                'over_weight_rule' => [
                    'or' => [
                        ['and' => ['Length > 243', 'Length < 272']],
                        ['and' => ['Weight > 22500', 'Weight <= 49500']],
                        ['and' => ['Length+(Width+Height)*2 > 330', 'Length+(Width+Height)*2 < 407']]
                    ]
                ],
                //新增 或 实重＞49500G≤67500G；或 长宽高＞260000CM³（立方厘米）
                'over_large_rule' => [
                    'or' => [
                        ['and' => ['Length > 243', 'Length < 272']],
                        ['and' => ['Length+(Width+Height)*2 > 330', 'Length+(Width+Height)*2 < 407']],
                        ['and' => ['Weight > 49500', 'Weight <= 67500']],
                        ['Length*Width*Height > 260000']
                    ],
                ],
                'over_large_weight' => 40500,
                'over_long_weight' => 18450,
            ])
        ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update([
            'over_extra_price_and_rules' => json_encode([
                'over_long_price' => [
                    'range' => [
                        '2-4' => 6,
                        '5-6' => 6.5,
                        '7-8' => 7
                    ],
                    'params' => 'shipping_zone'
                ],
                'over_weight_price' => [
                    'range' => [
                        '2-4' => 8.5,
                        '5-6' => 9,
                        '7-8' => 9.5
                    ],
                    'params' => 'shipping_zone'
                ],
                'over_large_price' => [
                    'range' => [
                        '2-4' => 75,
                        '5-6' => 85,
                        '7-8' => 90
                    ],
                    'params' => 'shipping_zone'
                ],
                'over_long_rule' => ['or' => [['and' => ['Length >= 121', 'Length <= 243']], 'Width > 76', ['and' => ['Length+(Width+Height)*2 >= 266', 'Length+(Width+Height)*2 <= 330']]]],
                'over_weight_rule' => ['or' => ['Length > 243', 'Weight > 22500', ['and' => ['Length+(Width+Height)*2 > 330', 'Length+(Width+Height)*2 <= 407']]]],
                'over_large_rule' => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330', 'Length+(Width+Height)*2 <= 407']]]],
                'over_large_weight' => 40500,
                'over_long_weight' => 18450,
            ])
        ]);
    }
}
