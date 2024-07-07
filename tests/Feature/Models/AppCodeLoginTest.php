<?php

namespace App\Models {
    /**
     * Override uniqid() in theApp\Models namespace when testing
     *
     * @return int
     */
    function uniqid($prefix = '', $more_entropy = false)
    {
        if ($prefix == '1') {
            return $prefix . 'low_entropy' .  mt_rand(1, 3);
        }
        // 模拟重复情况
        return $prefix . 'repeat_self';
    }
}

namespace Tests\Feature\Models {

    use App\Models\AppCodeLogin;
    use Tests\FeatureTestCase;

    class AppCodeLoginTest extends FeatureTestCase
    {
        /**
         * 测试重复生成唯一CODE
         */
        public function testGenerateCode()
        {
            $admin_id = 1;
            $arr = [];
            for ($i = 0; $i < 2; $i++) {
                $generated = factory(AppCodeLogin::class) ->create([
                    'admin_id' => $admin_id,
                    'code' => AppCodeLogin::genCode($admin_id),
                ]);
                $arr[] = $generated->code;
            }
            $code = AppCodeLogin::genCode($admin_id);
            $this->assertNotContains($code, $arr);
        }
        /**
         * 测试重复生成唯一CODE失败
         */
        public function testGenerateCodeFail()
        {
            $admin_id = 1111;
            factory(AppCodeLogin::class) ->create([
                'admin_id' => $admin_id,
                'code' => AppCodeLogin::genCode($admin_id),
            ]);
            $this->expectExceptionMessage("生成唯一Code失败");
            AppCodeLogin::genCode($admin_id);
        }
    }
}
