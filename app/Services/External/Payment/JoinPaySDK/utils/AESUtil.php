<?php

namespace App\Services\External\Payment\JoinPaySDK\utils;

use App\Services\External\Payment\JoinPaySDK\exceptions\SDKException;

/**
 * AES加解密工具类
 * Class AESUtil
 * @package utils
 */
class AESUtil
{
    public const EBC_MODE = "AES-128-ECB";

    /**
     * AES加密，模式为：AES/ECB/PKCK7Padding
     * @param string $data
     * @param string $secKey
     * @return string
     * @throws SDKException
     */
    public static function encryptECB(string $data, string $secKey)
    {
        $encrypted = openssl_encrypt($data, self::EBC_MODE, $secKey, OPENSSL_RAW_DATA);
        if ($encrypted === false) {
            throw new SDKException(SDKException::BIZ_ERROR, "aes加密失败");
        }
        return base64_encode($encrypted);
    }

    /**
     * AES解密，模式为：AES/ECB/PKCK7Padding
     * @param string $data
     * @param string $secKey
     * @return string
     * @throws SDKException
     */
    public static function decryptECB(string $data, string $secKey)
    {
        $decrypted = openssl_decrypt(base64_decode($data), self::EBC_MODE, $secKey, OPENSSL_RAW_DATA);
        if ($decrypted === false) {
            throw new SDKException(SDKException::BIZ_ERROR, "aes解密失败");
        }
        return $decrypted;
    }
}
