<?php

namespace Database\Seeders;

use App\Exceptions\LogicException;
use App\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class UsersERPNamesSeeder extends Seeder
{

    /**
     * 这个是当前生产环境中使用的 ERP 与用户 ID 映射关系
     * 数据源参考：https://github.com/zipto/backend-app/issues/4091#issuecomment-2879982820
     * @param $environment // 所属环境
     * @return array|array[]
     * @throws LogicException
     */
    public static function userERPList($environment): array
    {
        return match ($environment) {
            'testing', "local" => [
                80000 => [
                    'Other',
                    'Other1',
                    User::ERP_DIANXIAOMI,
                    User::ERP_YICANG,
                    User::ERP_MABANG,
                    User::ERP_SHOPELF,
                    User::ERP_SELLFOX,
                    User::ERP_TONGTU,
                    User::ERP_JHERP,
                    User::ERP_LINGXING_WMS,
                    User::ERP_SOGOODSELLER,
                    User::ERP_YARBO,
                    User::ERP_LINGXING,
                    User::ERP_NETSUITE,
                    User::ERP_HTYWMS,
                    User::ERP_JIJIA,
                    User::ERP_DATACACIQUES,
                    User::ERP_STCTERP,
                    User::ERP_MIAOSHOW,
                    User::ERP_JSTERP,
                ]
            ],
            "develop" => [
                81130 => [User::ERP_JHERP],
                81200 => [User::ERP_MABANG],
                81202 => [User::ERP_DIANXIAOMI],
                81053 => [User::ERP_YICANG],
                81203 => [User::ERP_SHOPELF],
                81205 => [User::ERP_LINGXING_WMS],
                81206 => [User::ERP_TONGTU],
                81204 => [User::ERP_SELLFOX],
                81209 => [User::ERP_MIAOSHOW],
                81208 => [User::ERP_JSTERP],
                81148 => [User::ERP_SOGOODSELLER],
                81212 => [User::ERP_ODOO],
                81172 => [User::ERP_WDT],
                81215 => [User::ERP_JACKYUN],
            ],
            "grey", "production" => [
                80000 => [
                    'Other', 'Other1',
                    User::ERP_DIANXIAOMI,
                    User::ERP_YICANG,
                    User::ERP_MABANG,
                    User::ERP_SHOPELF,
                    User::ERP_SELLFOX,
                ],
                82670 => [User::ERP_MABANG],
                83193 => [User::ERP_MABANG],
                82490 => [User::ERP_MABANG],
                80050 => [User::ERP_MABANG],
                82818 => [User::ERP_MABANG],
                82247 => [User::ERP_MABANG],
                82978 => [User::ERP_MABANG, User::ERP_LINGXING],
                83058 => [User::ERP_MABANG],
                83228 => [User::ERP_MABANG, User::ERP_LINGXING],
                83284 => [User::ERP_MABANG],
                83444 => [User::ERP_MABANG],
                82405 => [User::ERP_MABANG],
                83076 => [User::ERP_MABANG],
                82981 => [User::ERP_MABANG],
                83013 => [User::ERP_MABANG],
                83622 => [User::ERP_DIANXIAOMI],
                83692 => [User::ERP_MABANG],
                83575 => [User::ERP_MABANG],
                81197 => [User::ERP_YICANG],
                83424 => [User::ERP_YICANG],
                83422 => [User::ERP_YICANG],
                83406 => [User::ERP_YICANG],
                83621 => [User::ERP_YICANG],
                83566 => [User::ERP_YICANG],
                83682 => [User::ERP_YICANG],
                83369 => [User::ERP_YICANG],
                83229 => [User::ERP_YICANG],
                82428 => [User::ERP_YICANG],
                82866 => [User::ERP_YICANG],
                83578 => [User::ERP_YICANG, User::ERP_DIANXIAOMI],
                // 店小秘 （2025-05-12）
                82705 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83514 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83147 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                81505 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83177 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83191 => [User::ERP_DIANXIAOMI, User::ERP_WDT, User::ERP_LINGXING],
                83461 => [User::ERP_LINGXING],
                83304 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82368 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                81028 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83523 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                81476 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82946 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83192 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83085 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83356 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83163 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83384 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83084 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83296 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82924 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83442 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83246 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82967 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82870 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83350 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82601 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82911 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83153 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83047 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83375 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83525 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83183 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82872 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82236 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83140 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82227 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                81716 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83200 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83158 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82968 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83298 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82121 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83365 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83370 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82285 => [User::ERP_DIANXIAOMI, User::ERP_ODOO, User::ERP_LINGXING],
                83235 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82945 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83269 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83219 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                82914 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83146 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83232 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83033 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83215 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING, User::ERP_WDT],
                83165 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                81615 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83174 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83441 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83237 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                84152 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83618 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83740 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83773 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83587 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83717 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83733 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                84358 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83276 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                84404 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                83782 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                84166 => [User::ERP_DIANXIAOMI],
                83633 => [User::ERP_DIANXIAOMI],
                84414 => [User::ERP_DIANXIAOMI],
                84353 => [User::ERP_DIANXIAOMI],
                83754 => [User::ERP_DIANXIAOMI],
                83712 => [User::ERP_DIANXIAOMI],
                83534 => [User::ERP_DIANXIAOMI],
                83518 => [User::ERP_DIANXIAOMI],
                83614 => [User::ERP_DIANXIAOMI],
                83732 => [User::ERP_DIANXIAOMI],
                82922 => [User::ERP_DIANXIAOMI],
                83636 => [User::ERP_DIANXIAOMI],
                83673 => [User::ERP_DIANXIAOMI],
                83598 => [User::ERP_DIANXIAOMI],
                // ERP_LINGXING
                82607 => [User::ERP_LINGXING],
                82597 => [User::ERP_LINGXING],
                83388 => [User::ERP_LINGXING],
                83227 => [User::ERP_LINGXING],
                83154 => [User::ERP_LINGXING],
                83034 => [User::ERP_LINGXING],
                83995 => [User::ERP_LINGXING],
                83596 => [User::ERP_LINGXING],
                83668 => [User::ERP_LINGXING],
                83658 => [User::ERP_LINGXING, User::ERP_DIANXIAOMI],
                82780 => [User::ERP_LINGXING],
                83549 => [User::ERP_LINGXING],
                83693 => [User::ERP_LINGXING],
                83557 => [User::ERP_LINGXING],
                84310 => [User::ERP_LINGXING],
                84232 => [User::ERP_LINGXING],
                83478 => [User::ERP_LINGXING],
                83652 => [User::ERP_LINGXING],
                82982 => [User::ERP_LINGXING],
                83573 => [User::ERP_LINGXING],
                83681 => [User::ERP_LINGXING],
                83564 => [User::ERP_LINGXING],
                83226 => [User::ERP_LINGXING],
                83635 => [User::ERP_LINGXING],
                83431 => [User::ERP_LINGXING],
                82735 => [User::ERP_LINGXING],
                82277 => [User::ERP_LINGXING],
                83470 => [User::ERP_LINGXING],
                83766 => [User::ERP_LINGXING],
                83247 => [User::ERP_LINGXING],
                82294 => [User::ERP_LINGXING],
                83642 => [User::ERP_LINGXING],
                83281 => [User::ERP_LINGXING],
                83508 => [User::ERP_LINGXING],
                84386 => [User::ERP_LINGXING],
                82667 => [User::ERP_LINGXING],
                83185 => [User::ERP_LINGXING],
                // ERP_SELLFOX
                83648 => [User::ERP_SELLFOX],
                83593 => [User::ERP_SELLFOX],
                83483 => [User::ERP_SELLFOX],
                83143 => [User::ERP_SELLFOX],
                83340 => [User::ERP_SELLFOX],
                // ShopElf 网店精灵
                82299 => [User::ERP_SHOPELF],
                // ERP_ODOO
                81212 => [User::ERP_ODOO],
                // 通途 TTool
                83346 => [User::ERP_TONGTU],
                82199 => [User::ERP_TONGTU],
                82436 => [User::ERP_TONGTU],
                83645 => [User::ERP_TONGTU],
                // 鲸荟 ERP_JHERP
                83538 => [User::ERP_JHERP],
                83410 => [User::ERP_JHERP],
                81904 => [User::ERP_JHERP, User::ERP_SOGOODSELLER],//Sogoodseller ERP_SOGOODSELLER
                82848 => [User::ERP_JHERP],
                82124 => [User::ERP_JHERP],
                82229 => [User::ERP_JHERP],
                83109 => [User::ERP_JHERP],
                83434 => [User::ERP_JHERP],
                83199 => [User::ERP_JHERP],
                82612 => [User::ERP_JHERP, User::ERP_LINGXING],
                83248 => [User::ERP_JHERP],
                83056 => [User::ERP_JHERP],
                83471 => [User::ERP_JHERP],
                // 领星 WMS
                81672 => [User::ERP_LINGXING_WMS, User::ERP_LINGXING],
                83533 => [User::ERP_LINGXING_WMS],
                // 聚水潭 JSTERP
                83156 => [User::ERP_JSTERP],
                83279 => [User::ERP_JSTERP],
                83742 => [User::ERP_JSTERP],
                // 吉客云 ERP_JACKYUN
                83689 => [User::ERP_JACKYUN, User::ERP_LINGXING],
                84278 => [User::ERP_JACKYUN],
                83589 => [User::ERP_JACKYUN],
                83779 => [User::ERP_JACKYUN],
                // 旺店通 ERP_WDT
                83116 => [User::ERP_WDT],
                83236 => [User::ERP_WDT],
                83196 => [User::ERP_WDT],
                83360 => [User::ERP_WDT],
                81764 => [User::ERP_WDT],
                83537 => [User::ERP_WDT],
                // yarbo
                82949 => [User::ERP_YARBO],
                // ERP_NETSUITE
                84418 => [User::ERP_NETSUITE],
            ],
            default => throw new LogicException('错误环境：' . App::environment()),
        };
    }

    /**
     * v3支持 ERP 与用户 ID 映射 从硬编码迁移至数据库
     *
     * Run the database seeds.
     *
     * @return void
     * @throws LogicException
     */
    public function run()
    {
        // 判断是否有这个字段
        if (!DB::getSchemaBuilder()->hasColumn('users', 'erp_names')) {
            // 提示请先 执行迁移
            echo "！！！请先执行迁移：php artisan migrate --path=2025_07_09_160246_add_erp_names_to_users_table.php\n";
            return;
        }
        // 获取当前所属环境
        $env = App::environment();
        // 获取指定的映射
        $erpNames = $this->userERPList($env);
        $erpNames = collect($erpNames);

        $users = User::query()->whereIn('id', $erpNames->keys())->get();
        \DB::transaction(function () use ($users, $erpNames) {
            $users->each(function (User $user) use ($erpNames) {
                $user->erp_names = $erpNames->get($user->id);
                $user->save();
                // 提示
                echo "用户 {$user->id} 映射成功\n";
            });
            echo "映射成功完成 共计 {$users->count()} 条数据\n 应该映射 {$erpNames->count()} 条数据";
        });
    }
}
// @codingStandardsIgnoreEnd
