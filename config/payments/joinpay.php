<?php

return [

    /*** 商户号*/
    'MERCHANT_NO' => "888106900005727",

    /*** 报备商户号 */
    "TRADER_MERCHANT_NO" => "777106500239472",

    /*** 商户密钥， md5 加密时使用到 */
    'MERCHANT_KEY' => '3f5e41e478f648f1a3bc5333080f3d3a',

    /*** 支持网银支付的银行 和 编码列表 ，但已经由前端渲染 */
    'bank_list' => [
        ['BOC_NET_B2C','中国银行'],
        ['CCB_NET_B2C','建设银行'],
        ['SPDB_NET_B2C','浦发银行'],
        ['ICBC_NET_B2C','工商银行'],
        ['ECITIC_NET_B2C','中信银行'],
        ['POST_NET_B2C','邮储银行'],
        ['PINGANBANK_NET_B2C','平安银行'],
        ['CEB_NET_B2C','光大银行'],
        ['SHB_NET_B2C','上海银行'],
        ['GRCB_NET_B2C','广州农商银行'],
        ['CMBC_NET_B2C','民生银行'],
    ],

    /**
     * 平台公钥
     */
    'plat_public_key' => "-----BEGIN PUBLIC KEY-----
MIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQCn2IgoajizRzuE16E2r9xhZOXUWHmBKnSstsEhMkGaoWukTF3s5WuBNu0sJx2MwAliXYqaeeDt5Xs4jgdoBjKMvnk9cChDrwV18E+F8kW39Tff873GAS9z/NSuggn8OUOk2qJiyjw91EHovGOik0Ec4YrJU8c87LOvVGcb96RiDQIDAQAB
-----END PUBLIC KEY-----",

    /**
     * rsa 私钥
     */
    'mac_private_key' => "-----BEGIN PRIVATE KEY-----
MIICeAIBADANBgkqhkiG9w0BAQEFAASCAmIwggJeAgEAAoGBANiIMY50zMhA4H3merj3TlU00+eTkK1FTZn7vNLH14pVJXy/NfjQe8/ZLHvaFL0/yX2J3h49apyI/WUE+ajLESN5Ay70s2jFyFxuN1NK9ewIg4lKyCTILTgfH7GX6k1GuD9ifCLw88xe3iTljJlASygh2nC5bmbIsERCw8BcHQq9AgMBAAECgYEAkBli0WkNdx8lxuOBPGLocG/tralYmNcMI7OSH7v6xwaPIgumAWXNX68pmWqybpdqoe8EMJ+yuWW5LGc5NomdZwHJ9RhQXwEE2uJ1umnhCWVtllM9Hlr/83rRhPnFsGIGiXqLR8w84fuIKXVIiH9iIQkOV4qgXGvFRDHFFGkZuYECQQD9JPEEwYy346ya1KdQ67Bixpch8LEHEcbUTEokM70aqPaMquypV4tituEbCeTm+pmlsGJeOc7AhAuXgb1p+3HxAkEA2vmE3WZUZd5rJ5CRSKNdhkJUcsF9f05seYHgIv1Nt6Kawf8raXNvUVhRV24FYtflp4t6OTV32oUurzfhH6rZjQJBAKP+v6meHiSveY2gwHg7CD0lfJl/TaBP0uiMN+f2IMdZuMfun30heupLoc+bfFBq/wkJGOEEQD4WDVBsu6IiRHECQF6siPxsVMsiafPWNmpQb4wvu3FOJONY1d+G/pBCMkrWG9EKcQuLpDJoW+rQH7YHoDxbOoHnkyVAddm98DCP3rUCQQC2eh3scB5ON47xoBFYsNxAL/zqErQYV6YxJV9KFzfPFOwbh5RHcabaX0y2rRPNn3gxYJ0q1u+a3J7sZ1U9Vg5v
-----END PRIVATE KEY-----",

    /**
     * rsa 公钥
     */
    'mac_public_key' => "-----BEGIN PUBLIC KEY-----
MIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDYiDGOdMzIQOB95nq4905VNNPnk5CtRU2Z+7zSx9eKVSV8vzX40HvP2Sx72hS9P8l9id4ePWqciP1lBPmoyxEjeQMu9LNoxchcbjdTSvXsCIOJSsgkyC04Hx+xl+pNRrg/Ynwi8PPMXt4k5YyZQEsoIdpwuW5myLBEQsPAXB0KvQIDAQAB
-----END PUBLIC KEY-----",

    /**
     * 平台签名明文
     */
    'public_sign_origin' => '1662731165694',

    //微信支付相关配置
    'wechat' => [
        //是否启用微信支付
        'enabled' => false,
    ],
    //支付宝支付相关配置
    'alipay' => [
        //是否支付宝微信支付
        'enabled' => false,
    ],
];
