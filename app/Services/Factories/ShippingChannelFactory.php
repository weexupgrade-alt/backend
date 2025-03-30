<?php

namespace App\Services\Factories;

use App\Services\ShippingChannels\DhlEcExpChannel;
use App\Services\ShippingChannels\DhlEcExpPlusChannel;
use App\Services\ShippingChannels\DhlEcMaxChannel;
use App\Services\ShippingChannels\DhlPacketIntPkyChannel;
use App\Services\ShippingChannels\DhlParcelIntDirectPltChannel;
use App\Services\ShippingChannels\DhlParcelIntStandardPlyChannel;
use App\Services\ShippingChannels\EPaqPlusChannel;
use App\Services\ShippingChannels\EPaqSelectChannel;
use App\Services\ShippingChannels\EPaqStandardChannel;
use App\Services\ShippingChannels\FedExGrdChannel;
use App\Services\ShippingChannels\FedExGrdLargeChannel;
use App\Services\ShippingChannels\PacSsChannel;
use App\Services\ShippingChannels\PostCadChannel;
use App\Services\ShippingChannels\Ups2DayAirChannel;
use App\Services\ShippingChannels\UpsCadGrdChannel;
use App\Services\ShippingChannels\UpsGrdChannel;
use App\Services\ShippingChannels\UpsMailInnovationsReturnChannel;
use App\Services\ShippingChannels\UspsFcPackageChannel;
use App\Services\ShippingChannels\UspsPmChannel;
use App\Services\ShippingChannels\UspsPmFrLbChannel;
use App\Services\ShippingChannels\ZipToExpChannel;
use App\Services\ShippingChannels\ZipToExpPlusChannel;
use App\Services\ShippingChannels\ZipToExpPlusSpChannel;
use App\Services\ShippingChannels\ZipToHdLtlChannel;
use App\Services\ShippingChannels\ZipToLtwtChannel;
use App\Services\ShippingChannels\ZipToPsChannel;
use App\Services\ShippingChannels\ZipToUspsChannel;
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
            'USPS_FC_PACKAGE'               => new \App\Services\ShippingNewChannels\UspsFcPackageChannel(),
            'USPS_PM'                       => new \App\Services\ShippingNewChannels\UspsPmChannel(),
            'USPS_PM_FR_LB'                 => new \App\Services\ShippingNewChannels\UspsPmFrLbChannel(),
            'UPS_GRD'                       => new \App\Services\ShippingNewChannels\UpsGrdChannel(),
            'UPS_2_DAY_AIR'                 => new \App\Services\ShippingNewChannels\Ups2DayAirChannel(),
            'UPS_Mail_Innovations_Return'   => new \App\Services\ShippingNewChannels\UpsMailInnovationsReturnChannel(),
            'DHL_EC_EXP'                    => new \App\Services\ShippingNewChannels\DhlEcExpChannel(),
            'DHL_EC_EXP_PLUS'               => new \App\Services\ShippingNewChannels\DhlEcExpPlusChannel(),
            'DHL_EC_MAX'                    => new \App\Services\ShippingNewChannels\DhlEcMaxChannel(),
            'DHL_PARCEL_INT_DIRECT_PLT'     => new \App\Services\ShippingNewChannels\DhlParcelIntDirectPltChannel(),
            'DHL_PARCEL_INT_STANDARD_PLY'   => new \App\Services\ShippingNewChannels\DhlParcelIntStandardPlyChannel(),
            'DHL_PACKET_INT_PKY'            => new \App\Services\ShippingNewChannels\DhlPacketIntPkyChannel(),
            'E-PAQ-SELECT'                  => new \App\Services\ShippingNewChannels\EPaqSelectChannel(),
            'E-PAQ-STANDARD'                => new \App\Services\ShippingNewChannels\EPaqStandardChannel(),
            'E-PAQ-PLUS'                    => new \App\Services\ShippingNewChannels\EPaqPlusChannel(),
            'PAC_SS'                        => new \App\Services\ShippingNewChannels\PacSsChannel(),
            'FedEx_GRD'                     => new \App\Services\ShippingNewChannels\FedExGrdChannel(),
            'FedEx_GRD_LARGE'               => new \App\Services\ShippingNewChannels\FedExGrdLargeChannel(),
            'ZIPTO_PS'                      => new \App\Services\ShippingNewChannels\ZipToPsChannel(),
            'ZIPTO_LTWT'                    => new \App\Services\ShippingNewChannels\ZipToLtwtChannel(),
            'ZIPTO_EXP'                     => new \App\Services\ShippingNewChannels\ZipToExpChannel(),
            'ZIPTO_EXP_PLUS'                => new \App\Services\ShippingNewChannels\ZipToExpPlusChannel(),
            'ZIPTO_EXP_PLUS_SP'             => new \App\Services\ShippingNewChannels\ZipToExpPlusSpChannel(),
            'ZIPTO_HD_LTL'                  => new \App\Services\ShippingNewChannels\ZipToHdLtlChannel(),
            'ZIPTO_USPS'                    => new \App\Services\ShippingNewChannels\ZipToUspsChannel(),
            'POST_CAD'                      => new \App\Services\ShippingNewChannels\PostCadChannel(),
            'UPS_CAD_GRD'                   => new \App\Services\ShippingNewChannels\UpsCadGrdChannel(),
            null                            => null,
            default                         => new ShippingNewChannel(),
        };
    }
}
