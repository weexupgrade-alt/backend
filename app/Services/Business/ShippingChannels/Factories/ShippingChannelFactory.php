<?php

namespace App\Services\Business\ShippingChannels\Factories;

use App\Services\Business\ShippingChannels\ShippingChannels\DhlEcExpChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\DhlEcExpPlusChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\DhlEcMaxChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\DhlPacketIntPkyChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\DhlParcelIntDirectPltChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\DhlParcelIntStandardPlyChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\EPaqPlusChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\EPaqSelectChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\EPaqStandardChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\FedExGrdChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\FedExGrdLargeChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\PacSsChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\PostCadChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\UniUniChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\UniUniPlusChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\Ups2DayAirChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\UpsCadGrdChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\UpsGrdChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\UpsMailInnovationsReturnChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\UspsFcPackageChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\UspsPmChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\UspsPmFrLbChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\ZipToExpChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\ZipToExpPlusChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\ZipToExpPlusSpChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\ZipToHdLtlChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\ZipToLtwtChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\ZipToPsChannel;
use App\Services\Business\ShippingChannels\ShippingChannels\ZipToUspsChannel;
use App\ShippingChannel;
use App\ShippingNewChannel;

class ShippingChannelFactory
{
    /**
     * 根据渠道 key 创建相应的渠道对象
     *
     * @param string $channelKey 渠道的标识符
     * @return ShippingChannel|null 返回渠道对象
     */
    public static function create(string|null $channelKey): ?ShippingChannel
    {
        // 根据渠道 key 返回不同的渠道对象
        return match ($channelKey) {
            'USPS_FC_PACKAGE'               => new UspsFcPackageChannel(),
            'USPS_PM'                       => new UspsPmChannel(),
            'USPS_PM_FR_LB'                 => new UspsPmFrLbChannel(),
            'UPS_GRD'                       => new UpsGrdChannel(),
            'UPS_2_DAY_AIR'                 => new Ups2DayAirChannel(),
            'UPS_Mail_Innovations_Return'   => new UpsMailInnovationsReturnChannel(),
            'DHL_EC_EXP'                    => new DhlEcExpChannel(),
            'DHL_EC_EXP_PLUS'               => new DhlEcExpPlusChannel(),
            'DHL_EC_MAX'                    => new DhlEcMaxChannel(),
            'DHL_PARCEL_INT_DIRECT_PLT'     => new DhlParcelIntDirectPltChannel(),
            'DHL_PARCEL_INT_STANDARD_PLY'   => new DhlParcelIntStandardPlyChannel(),
            'DHL_PACKET_INT_PKY'            => new DhlPacketIntPkyChannel(),
            'E-PAQ-SELECT'                  => new EPaqSelectChannel(),
            'E-PAQ-STANDARD'                => new EPaqStandardChannel(),
            'E-PAQ-PLUS'                    => new EPaqPlusChannel(),
            'PAC_SS'                        => new PacSsChannel(),
            'FedEx_GRD'                     => new FedExGrdChannel(),
            'FedEx_GRD_LARGE'               => new FedExGrdLargeChannel(),
            'ZIPTO_PS'                      => new ZipToPsChannel(),
            'ZIPTO_LTWT'                    => new ZipToLtwtChannel(),
            'ZIPTO_EXP'                     => new ZipToExpChannel(),
            'ZIPTO_EXP_PLUS'                => new ZipToExpPlusChannel(),
            'ZIPTO_EXP_PLUS_SP'             => new ZipToExpPlusSpChannel(),
            'ZIPTO_HD_LTL'                  => new ZipToHdLtlChannel(),
            'ZIPTO_USPS'                    => new ZipToUspsChannel(),
            'POST_CAD'                      => new PostCadChannel(),
            'UPS_CAD_GRD'                   => new UpsCadGrdChannel(),
            'UNIUNI'                        => new UniUniChannel(),
            'UNIUNI_PLUS'                   => new UniUniPlusChannel(),
            null                            => null,
            default                         => new ShippingChannel(),
        };
    }

    /**
     * 根据渠道 key 创建相应的渠道对象  gzy用于并行策略使用的 todo
     *
     * @param string|null $channelKey 渠道的标识符
     * @return ShippingNewChannel|null 返回渠道对象
     */
    public static function createNewChannel(string|null $channelKey): ?ShippingNewChannel
    {
        // 根据渠道 key 返回不同的渠道对象
        return match ($channelKey) {
            'USPS_FC_PACKAGE'               => new \App\Services\Business\ShippingChannels\ShippingNewChannels\UspsFcPackageChannel(),
            'USPS_PM'                       => new \App\Services\Business\ShippingChannels\ShippingNewChannels\UspsPmChannel(),
            'USPS_PM_FR_LB'                 => new \App\Services\Business\ShippingChannels\ShippingNewChannels\UspsPmFrLbChannel(),
            'UPS_GRD'                       => new \App\Services\Business\ShippingChannels\ShippingNewChannels\UpsGrdChannel(),
            'UPS_2_DAY_AIR'                 => new \App\Services\Business\ShippingChannels\ShippingNewChannels\Ups2DayAirChannel(),
            'UPS_Mail_Innovations_Return'   => new \App\Services\Business\ShippingChannels\ShippingNewChannels\UpsMailInnovationsReturnChannel(),
            'DHL_EC_EXP'                    => new \App\Services\Business\ShippingChannels\ShippingNewChannels\DhlEcExpChannel(),
            'DHL_EC_EXP_PLUS'               => new \App\Services\Business\ShippingChannels\ShippingNewChannels\DhlEcExpPlusChannel(),
            'DHL_EC_MAX'                    => new \App\Services\Business\ShippingChannels\ShippingNewChannels\DhlEcMaxChannel(),
            'DHL_PARCEL_INT_DIRECT_PLT'     => new \App\Services\Business\ShippingChannels\ShippingNewChannels\DhlParcelIntDirectPltChannel(),
            'DHL_PARCEL_INT_STANDARD_PLY'   => new \App\Services\Business\ShippingChannels\ShippingNewChannels\DhlParcelIntStandardPlyChannel(),
            'DHL_PACKET_INT_PKY'            => new \App\Services\Business\ShippingChannels\ShippingNewChannels\DhlPacketIntPkyChannel(),
            'E-PAQ-SELECT'                  => new \App\Services\Business\ShippingChannels\ShippingNewChannels\EPaqSelectChannel(),
            'E-PAQ-STANDARD'                => new \App\Services\Business\ShippingChannels\ShippingNewChannels\EPaqStandardChannel(),
            'E-PAQ-PLUS'                    => new \App\Services\Business\ShippingChannels\ShippingNewChannels\EPaqPlusChannel(),
            'PAC_SS'                        => new \App\Services\Business\ShippingChannels\ShippingNewChannels\PacSsChannel(),
            'FedEx_GRD'                     => new \App\Services\Business\ShippingChannels\ShippingNewChannels\FedExGrdChannel(),
            'FedEx_GRD_LARGE'               => new \App\Services\Business\ShippingChannels\ShippingNewChannels\FedExGrdLargeChannel(),
            'ZIPTO_PS'                      => new \App\Services\Business\ShippingChannels\ShippingNewChannels\ZipToPsChannel(),
            'ZIPTO_LTWT'                    => new \App\Services\Business\ShippingChannels\ShippingNewChannels\ZipToLtwtChannel(),
            'ZIPTO_EXP'                     => new \App\Services\Business\ShippingChannels\ShippingNewChannels\ZipToExpChannel(),
            'ZIPTO_EXP_PLUS'                => new \App\Services\Business\ShippingChannels\ShippingNewChannels\ZipToExpPlusChannel(),
            'ZIPTO_EXP_PLUS_SP'             => new \App\Services\Business\ShippingChannels\ShippingNewChannels\ZipToExpPlusSpChannel(),
            'ZIPTO_HD_LTL'                  => new \App\Services\Business\ShippingChannels\ShippingNewChannels\ZipToHdLtlChannel(),
            'ZIPTO_USPS'                    => new \App\Services\Business\ShippingChannels\ShippingNewChannels\ZipToUspsChannel(),
            'POST_CAD'                      => new \App\Services\Business\ShippingChannels\ShippingNewChannels\PostCadChannel(),
            'UPS_CAD_GRD'                   => new \App\Services\Business\ShippingChannels\ShippingNewChannels\UpsCadGrdChannel(),
            'UNIUNI'                        => new \App\Services\Business\ShippingChannels\ShippingNewChannels\UniUniChannel(),
            'UNIUNI_PLUS'                   => new \App\Services\Business\ShippingChannels\ShippingNewChannels\UniUniPlusChannel(),
            null                            => null,
            default                         => new ShippingNewChannel(),
        };
    }
}
