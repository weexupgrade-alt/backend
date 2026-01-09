<?php
// @phpcs:ignoreFile
namespace Database\Seeders;

use App\BankAccount;
use Illuminate\Database\Seeder;

class BankAccountSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        BankAccount::truncate();
        $bankAccounts = [
            [
                'channel_name' => BankAccount::CHANNEL_PUFA,
                'account_info' => json_encode([
                    'account' => '79180078801800000171',
                    'account_name' => '至美通供应链管理（深圳）有限公司',
                    'bank_name' => '上海浦东发展银行深圳沙井支行',
                    'bank_code' => '310584000178',
                ], JSON_UNESCAPED_UNICODE),
                'supported_currencies' => ['CNY'],
                'is_active' => true,
            ],
            [
                'channel_name' => BankAccount::CHANNEL_NONGSHANG,
                'account_info' => json_encode([
                    'account' => '000297810181',
                    'account_name' => '至美通供应链管理（深圳）有限公司',
                    'bank_name' => '深圳农村商业银行沙井支行',
                    'bank_code' => '402584000646',
                ], JSON_UNESCAPED_UNICODE),
                'supported_currencies' => ['CNY'],
                'is_active' => true,
            ],
            [
                'channel_name' => BankAccount::CHANNEL_BOC,
                'account_info' => json_encode([
                    'account' => '774476428511',
                    'account_name' => '至美通供应链管理（深圳）有限公司',
                    'bank_name' => '中国银行深圳坂田支行',
                    'bank_code' => '104584002620',
                ], JSON_UNESCAPED_UNICODE),
                'supported_currencies' => ['CNY'],
                'is_active' => true,
            ],
            [
                'channel_name' => BankAccount::CHANNEL_CIB,
                'account_info' => json_encode([
                    'account' => '337160100100287173',
                    'account_name' => '至美通供应链管理（深圳）有限公司',
                    'bank_name' => '兴业银行深圳华富支行',
                    'bank_code' => '309584007165',
                ], JSON_UNESCAPED_UNICODE),
                'supported_currencies' => ['CNY'],
                'is_active' => true,
            ],
            [
                'channel_name' => BankAccount::CHANNEL_PUFA_USD,
                'account_info' => json_encode([
                    'account' => '79180078814900000183',
                    'account_name' => 'Zipto supply ChainManagement(Shenzhen)Co.,Ltd, 至美通供应链管理（深圳）有限公司',
                    'account_address' => '3207, Block 6, Tian\'an Yungu Park 2nd(Area 02-07),Gangtou,Bantian,Longgang.Shenzhen 深圳市龙岗区坂田街道岗头社区天安云谷产业园二期(02-07地块)6栋3207',
                    'bank_name' => 'Shajing sub branch,ShenzhenBranch.Shanghai Pudong Development BankCo.,Ltd. 上海浦东发展银行深圳沙井支行',
                    'bank_address' => '1ST FLOOR, SHENGGAO HOTLE ZHONGXINRD.SHAJING BAO\'AN DISTRICT.SHENZHEN. CHINA 深圳市宝安区沙井街道中心路新二体育中心综合楼一楼',
                    'swift_code' => 'SPDBCNSHO30',
                ], JSON_UNESCAPED_UNICODE),
                'supported_currencies' => ['USD'],
                'is_active' => true,
            ],
            [
                'channel_name' => BankAccount::CHANNEL_PAYONEER,
                'account_info' => json_encode([
                    'account' => '709223609@qq.com',
                    'account_name' => 'PACIFIC ASIANA LLC',
                    'bank_name' => 'Payoneer Inc.',
                ], JSON_UNESCAPED_UNICODE),
                'supported_currencies' => ['USD', 'CAD'],
                'is_active' => false,
            ],
            [
                'channel_name' => BankAccount::CHANNEL_OCBC,
                'account_info' => json_encode([
                    'account' => '035802653043831',
                    'account_name' => 'HK Portloong International Logistics Limited 香港港龍國際物流有限公司',
                    'account_address' => 'Unit 03, 12/F, Blk B, Veristrong Industrial Centre, N0. 34-36 Au Pui Wan St, Shatin Nt,HongKong',
                    'bank_name' => '0CBC WING HANG BANK LIMITED（华侨银行）',
                    'bank_address' => '161 QUEEN\'S ROAD CENTRAL HONG KONG',
                    'swift_code' => 'WIHBHKHH',
                    'bank_code' => '035',
                    'branch_code' => '802',
                ], JSON_UNESCAPED_UNICODE),
                'supported_currencies' => ['USD', 'CAD'],
                'is_active' => true,
            ],
            [
                'channel_name' => BankAccount::CHANNEL_JPMORGAN,
                'account_info' => json_encode([
                    'account' => '716893933',
                    'bank_name' => 'JPMORGAN CHASE BANK, NATIONALASSOCIATION',
                    'bank_address' => '1934 S.State st, Chicago, IL, USA',
                    'swift_code' => 'CHASUS33',
                    'aba_routing_number' => '071000013',
                    'account_type' => 'Checking',
                    'account_name' => 'PACIFIC ASIANA LLC',
                    'company_address' => '1111 w 35th St, Chicago, IL, 60609',
                ], JSON_UNESCAPED_UNICODE),
                'supported_currencies' => ['USD', 'CAD'],
                'is_active' => true,
            ],
        ];

        foreach ($bankAccounts as $account) {
            BankAccount::create($account);
        }
    }
}
