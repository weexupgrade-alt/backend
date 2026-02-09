<?php

// @codingStandardsIgnoreStart
return [
    'disabled'                       => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否禁用',
        'describe_english' => 'Whether it is disabled',
        'refer_chinese'    => '标明渠道是否正在使用',
        'refer_english'    => 'Indicates whether the channel is currently being used'
    ],
    'enabled_parameters'             => [
        'type'             => 'json',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '启用的参数',
        'describe_english' => 'Enabled parameters',
        'refer_chinese'    => '当前渠道正在使用的属性',
        'refer_english'    => 'The current channel is being used attribute'
    ],
    'key'                            => [
        'type'             => 'string',
        'can_edit'         => false,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '渠道唯一标识',
        'describe_english' => 'Unique identifier for the channel',
        'refer_chinese'    => '渠道唯一标识，一般是由字母组成',
        'refer_english'    => 'The current channel is being used attribute, generally composed of letters'
    ],
    'name'                           => [
        'type'             => 'string',
        'can_edit'         => false,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '渠道名称',
        'describe_english' => 'Channel name',
        'refer_chinese'    => '渠道名称',
        'refer_english'    => 'Channel name'
    ],
    'english_name'                   => [
        'type'             => 'string',
        'can_edit'         => false,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '渠道英文名称',
        'describe_english' => 'Channel English name',
        'refer_chinese'    => '渠道英文名称',
        'refer_english'    => 'Channel English name'
    ],
    'chinese_name'                   => [
        'type'             => 'string',
        'can_edit'         => false,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '渠道中文名称',
        'describe_english' => 'Channel Chinese name',
        'refer_chinese'    => '渠道中文名称',
        'refer_english'    => 'Channel Chinese name'
    ],
    'international_channel'          => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否为国际渠道',
        'describe_english' => 'Whether it is an international channel',
        'refer_chinese'    => '如果此渠道是国际发货渠道的话，则选中是',
        'refer_english'    => 'If this channel is an international shipping channel, select yes'
    ],
    'domestic_channel'               => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否为国内渠道',
        'describe_english' => 'Whether it is a domestic channel',
        'refer_chinese'    => '如果此渠道只承担国内发货的话，则选中是',
        'refer_english'    => 'If this channel only carries out domestic shipping, select yes'
    ],
    'need_compliance'                => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否需要合规检查',
        'describe_english' => 'Whether compliance check is needed',
        'refer_chinese'    => '如果此渠道需要合规检查比如需要检查电池，则选中是',
        'refer_english'    => 'If this channel needs compliance check, such as checking batteries, select yes'
    ],
    'outbound_channel'               => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否支持出库',
        'describe_english' => 'Whether it is an outbound channel',
        'refer_chinese'    => '',
        'refer_english'    => ''
    ],
    'return_channel'                 => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否支持退件',
        'describe_english' => 'Whether it is a return channel',
        'refer_chinese'    => '',
        'refer_english'    => ''
    ],
    'can_transform_package'          => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否可以转换渠道',
        'describe_english' => 'Whether the channel can be transformed',
        'refer_chinese'    => '如果在发货的时候，超出渠道限制，那么是否可以转换为同一公司下的其他渠道',
        'refer_english'    => 'If the delivery is exceeded the channel limit, whether it can be converted to another channel under the same company'
    ],
    'can_cancel_confirm'             => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否可以退回草稿',
        'describe_english' => 'Whether it can cancel confirmation',
        'refer_chinese'    => '订单在选择此渠道并且已经和渠道方进行了数据交换之后，是否可以退回草稿',
        'refer_english'    => 'If the order is selected for this channel and has exchanged data with the channel, whether it can be returned to draft'
    ],
    'can_edit_order_manually'        => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否允许手动修改订单',
        'describe_english' => 'Whether manual order editing is allowed',
        'refer_chinese'    => '管理人员是否可以在订单确认之后手动修改订单信息',
        'refer_english'    => 'If the manager can manually modify order information after the order is confirmed'
    ],
    'can_sort_with_other_channel'    => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否可以和其他渠道一起分拣',
        'describe_english' => 'Whether it can be sorted with other channels',
        'refer_chinese'    => '如果选中此项，那么在进行货物分拣的时候，可以和其他渠道一起分拣',
        'refer_english'    => 'If this item is selected, when goods are sorted, they can be sorted with other channels'
    ],
    'tracking_query_company'         => [
        'type'             => 'string',
        'can_edit'         => false,
        'scope'            => [],
        'describe_chinese' => '物流查询公司',
        'describe_english' => 'Tracking query company',
        'refer_chinese'    => '物流查询公司',
        'refer_english'    => 'Tracking query company'
    ],
    'is_user_defined'                => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否为用户自定义渠道',
        'describe_english' => 'Whether it is a user-defined channel',
        'refer_chinese'    => '是否为用户自定义渠道',
        'refer_english'    => 'Whether it is a user-defined channel'
    ],
    'is_osm_channel'                 => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否为 OSM 渠道',
        'describe_english' => 'Whether it is an OSM channel',
        'refer_chinese'    => '如果此渠道属于OSM类型渠道，则选中是',
        'refer_english'    => 'If this channel belongs to an OSM type channel, select yes'
    ],
    'is_dhl'                         => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否为DHL渠道',
        'describe_english' => 'Whether it is a DHL channel',
        'refer_chinese'    => '如果此渠道属于DHL类型渠道，则选中是',
        'refer_english'    => 'If this channel belongs to a DHL type channel, select yes'
    ],
    'api'                            => [
        'type'             => 'string',
        'can_edit'         => false,
        'scope'            => [],
        'describe_chinese' => '渠道API标识',
        'describe_english' => 'Channel API identifier',
        'refer_chinese'    => '渠道API标识',
        'refer_english'    => 'Channel API identifier'
    ],
    'api_params'                     => [
        'type'             => 'json',
        'can_edit'         => false,
        'scope'            => [],
        'describe_chinese' => '渠道API参数',
        'describe_english' => 'Channel API parameters',
        'refer_chinese'    => '渠道API参数',
        'refer_english'    => 'Channel API parameters'
    ],
    'is_set_bill_third_party_in_api' => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否为API设置 bill third party 信息',
        'describe_english' => 'Whether to set bill third party in API',
        'refer_chinese'    => '是否需要设置第三方物流账号',
        'refer_english'    => 'Whether to set third party logistics account'
    ],
    'extra_params'                   => [
        'type'             => 'json',
        'can_edit'         => false,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '渠道附加参数',
        'describe_english' => 'Channel extra parameters',
        'refer_chinese'    => '渠道附加属性，默认为空',
        'refer_english'    => 'Channel extra attribute, default is empty'
    ],
    'weight_limit'                   => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '重量限制',
        'describe_english' => 'Weight limit',
        'refer_chinese'    => '如果超出此属性的值，那么是不能够选择此渠道的',
        'refer_english'    => 'If it exceeds the value of this attribute, it cannot be selected as the channel'
    ],
    'weight_limit_unit'              => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '重量限制单位',
        'describe_english' => 'Weight limit unit',
        'refer_chinese'    => '渠道的重量限制单位，默认为：g',
        'refer_english'    => 'Channel weight limit unit, default is g'
    ],
    'length_limit'                   => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '长度限制',
        'describe_english' => 'Length limit',
        'refer_chinese'    => '如果货物长度超出此属性的值，那么是不能够选择此渠道的。',
        'refer_english'    => 'If the cargo length exceeds the value of this attribute, it cannot be selected as the channel.'
    ],
    'width_limit'                    => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '宽度限制',
        'describe_english' => 'Width limit',
        'refer_chinese'    => '如果货物宽度超出此属性的值，那么是不能够选择此渠道的',
        'refer_english'    => 'If the cargo width exceeds the value of this attribute, it cannot be selected as the channel.'
    ],
    'height_limit'                   => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '高度限制',
        'describe_english' => 'Height limit',
        'refer_chinese'    => '如果货物高度超出此属性的值，那么是不能够选择此渠道的',
        'refer_english'    => 'If the cargo height exceeds the value of this attribute, it cannot be selected as the channel.'
    ],
    'longest_side'                   => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '三边最长',
        'describe_english' => 'Longest side',
        'refer_chinese'    => '如果货物最长的边超过此属性范围内值的话，那么是不能够选择此渠道的。',
        'refer_english'    => 'If the longest side of the cargo exceeds the value within this attribute range, it cannot be selected as the channel.'
    ],
    'second_long_side'               => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '第二长边',
        'describe_english' => 'Second longest side',
        'refer_chinese'    => '如果货物第二长边超过此属性范围内值的话，那么是不能够选择此渠道的。',
        'refer_english'    => 'If the second longest side of the cargo exceeds the value within this attribute range, it cannot be selected as the channel.'
    ],
    'third_long_side'                => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '第三长边',
        'describe_english' => 'Third longest side',
        'refer_chinese'    => '如果货物第三长边超过此属性范围内值的话，那么是不能够选择此渠道的。',
        'refer_english'    => 'If the third longest side of the cargo exceeds the value within this attribute range, it cannot be selected as the channel.'
    ],
    'dimension_equation'             => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '尺寸计算公式',
        'describe_english' => 'Dimension calculation formula',
        'refer_chinese'    => '渠道是如果计算货物尺寸的，默认：L+W+H',
        'refer_english'    => 'The channel is if the calculation of the cargo size is the default: L+W+H'
    ],
    'dimension_limit'                => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '尺寸限制',
        'describe_english' => 'Dimension limit',
        'refer_chinese'    => '货物尺寸计算出来之后，如果超出此属性范围内值，那么是不能够选择此渠道的。',
        'refer_english'    => 'If the cargo size calculation is greater than the value within this attribute range, it cannot be selected as the channel.'
    ],
    'dimension_limit_unit'           => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '尺寸限制单位',
        'describe_english' => 'Dimension limit unit',
        'refer_chinese'    => '渠道的尺寸限制单位；默认为cm',
        'refer_english'    => 'Channel dimension limit unit; default is cm'
    ],
    'volume_equation'                => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '体积计算公式',
        'describe_english' => 'Volume calculation formula',
        'refer_chinese'    => '代表体积的计算公式，默认为L*W*H',
        'refer_english'    => 'Represents the volume calculation formula, default is L*W*H'
    ],
    'volume_limit'                   => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '体积限制',
        'describe_english' => 'Volume limit',
        'refer_chinese'    => '货物体积计算出来之后，如果超出此属性范围内值，那么是不能够选择此渠道的。',
        'refer_english'    => 'If the cargo volume calculation is greater than the value within this attribute range, it cannot be selected as the channel.'
    ],
    'vol_weight_parameter'           => [
        'type'             => 'integer',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '体积重量参数',
        'describe_english' => 'Volumetric weight parameter',
        'refer_chinese'    => '体积重的计算公式为：货物体积（长*宽*高）/ vol_weight_parameter（渠道体积重参数）保留两位小数后 * 1000，体积重默认单位为g',
        'refer_english'    => 'The volumetric weight calculation formula is: cargo volume (length*width*height) / vol_weight_parameter (channel volumetric weight parameter) rounded to two decimal places * 1000, volumetric weight defaults to g'
    ],
    'fule_rate'                      => [
        'type'             => 'numeric(10,3)',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '燃油附加费率',
        'describe_english' => 'Fuel surcharge rate',
        'refer_chinese'    => '拿取基础运费 * 燃油附加费费率，得出需要收取的燃油费。',
        'refer_english'    => 'Take the basic freight * fuel surcharge rate, and get the amount of fuel surcharge needed.'
    ],
    'calc_fuel_surcharge_separate'   => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否单独计算燃油附加费',
        'describe_english' => 'Whether to calculate fuel surcharge separately',
        'refer_chinese'    => '选中此属性则计算燃油附加费，否则则不单独计算',
        'refer_english'    => 'If selected, calculate fuel surcharge, otherwise do not calculate separately'
    ],
    'service_charge_rate'            => [
        'type'             => 'numeric(10,2)',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '服务费率',
        'describe_english' => 'Service charge rate',
        'refer_chinese'    => '按照服务费费率来计算渠道的服务费',
        'refer_english'    => 'Calculate the service fee according to the service charge rate'
    ],
    'zone_table'                     => [
        'type'             => 'string',
        'can_edit'         => false,
        'scope'            => [],
        'describe_chinese' => '区域表',
        'describe_english' => 'Zone table',
        'refer_chinese'    => '区域表',
        'refer_english'    => 'Zone table'
    ],
    'use_warehouse_zone'             => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否支持仓库区域',
        'describe_english' => 'Whether to support warehouse zones',
        'refer_chinese'    => '渠道是否使用不同仓库的分区表需要看渠道属性',
        'refer_english'    => 'Does the channel support different warehouse zones need to look at the channel property'
    ],
    'price_table'                    => [
        'type'             => 'string',
        'can_edit'         => false,
        'scope'            => [],
        'describe_chinese' => '价格表',
        'describe_english' => 'Price table',
        'refer_chinese'    => '价格表',
        'refer_english'    => 'Price table'
    ],
    'price_table_weight_unit'        => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '价格重量单位',
        'describe_english' => 'Price table weight unit',
        'refer_chinese'    => '需要根据此属性值来确定计费的时候最终的计费重使用的是哪种重量单位',
        'refer_english'    => 'The weight unit used to calculate the final weight to be charged needs to be determined based on this attribute value'
    ],
    'use_price_unit'                 => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否价格表每个区间的价格都是单价，需要乘以克数',
        'describe_english' => 'Whether the price in each range of the price table is a unit price that needs to be multiplied by the weight in grams',
        'refer_chinese'    => '如果启用了此参数，那么最终的运费价格要改为：基础运费价格 * 订单重量，这样算出来的才是最终的运费。',
        'refer_english'    => 'If enabled, the final shipping price is changed to: basic shipping price * order weight, and the final shipping price is calculated.'
    ],
    'price'                          => [
        'type'             => 'numeric(10,2)',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '渠道固定价格',
        'describe_english' => 'Price',
        'refer_chinese'    => '启用此参数后，最终的运费价格要为此属性的值。',
        'refer_english'    => 'After enabling this parameter, the final shipping price needs to be this attribute\'s value.'
    ],
    'remote_zone_table'              => [
        'type'             => 'string',
        'can_edit'         => false,
        'scope'            => [],
        'describe_chinese' => '偏远分区表',
        'describe_english' => 'Remote zone table',
        'refer_chinese'    => '偏远分区表',
        'refer_english'    => 'Remote zone table'
    ],
    'use_remote_zone'                => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否支持偏远地区',
        'describe_english' => 'Whether to support remote areas',
        'refer_chinese'    => '此属性则表明当前渠道是否去计算偏远地区附加费',
        'refer_english'    => 'This attribute indicates whether the current channel is to calculate the additional fee for remote areas'
    ],
    'remote_extra_table'             => [
        'type'             => 'string',
        'can_edit'         => false,
        'scope'            => [],
        'describe_chinese' => '偏远区域表',
        'describe_english' => 'Remote area table',
        'refer_chinese'    => '偏远区域表',
        'refer_english'    => 'Remote area table'
    ],
    'remote_extra_price'             => [
        'type'             => 'json',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '偏远区域附加费',
        'describe_english' => 'Remote area extra price',
        'refer_chinese'    => '偏远区域附加费',
        'refer_english'    => 'Remote area extra price'
    ],
    'remote_extra_price_type'        => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '偏远地区附加费类型',
        'describe_english' => 'Remote area extra price type',
        'refer_chinese'    => '此属性会影响偏远区域附加费的计算，谨慎使用',
        'refer_english'    => 'This attribute will affect the calculation of the remote area extra fee, be careful to use'
    ],
    'remote_filter_method'           => [
        'type'             => 'string',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '偏远分区筛选条件',
        'describe_english' => 'Remote zone filter method',
        'refer_chinese'    => '分为两种匹配方式，single单个命中，以及interval区间命中',
        'refer_english'    => 'There are two matching methods, single single hit, and interval interval hit'
    ],
    'residential_extra_price'        => [
        'type'             => 'numeric(10,2)',
        'can_edit'         => false,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '住宅地址附加费',
        'describe_english' => 'Residential address extra price',
        'refer_chinese'    => '如果收货地址是住宅地址，则此属性则表明当前渠道按照此属性计算住宅附加费',
        'refer_english'    => 'If the shipping address is a residential address, this attribute indicates that the current channel calculates the residential extra fee according to this attribute'
    ],
    'is_auto_get_label'              => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '是否自动获取label',
        'describe_english' => 'Whether to automatically get the label',
        'refer_chinese'    => '当前渠道是否自动获取label',
        'refer_english'    => 'Whether the current channel automatically gets the label'
    ],
    'is_resize_when_get_label_image' => [
        'type'             => 'bool',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '获取 label image 时是否裁剪图片',
        'describe_english' => 'Whether to resize when getting label image',
        'refer_chinese'    => '当前渠道获取到label之后是否需要裁剪图片',
        'refer_english'    => 'Whether to resize when getting label image'
    ],
    'label_image_params'             => [
        'type'             => 'json',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '标签图片参数',
        'describe_english' => 'Label image parameters',
        'refer_chinese'    => '当前渠道获取到label之后是否需要进行旋转',
        'refer_english'    => 'Whether to rotate when getting label image'
    ],
    'label_watermark_params'         => [
        'type'             => 'json',
        'can_edit'         => true,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '水印标签参数',
        'describe_english' => 'Label watermark parameters',
        'refer_chinese'    => '渠道获取label之后，在对应位置打印水印',
        'refer_english'    => 'Print watermark in the corresponding position after getting label'
    ],
    'busy_season_time_slot'         => [
        'type'             => 'json',
        'can_edit'         => false,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '旺季附加费日期',
        'describe_english' => 'Busy season time slot',
        'refer_chinese'    => '收取旺季附加费的时间段',
        'refer_english'    => 'Time slot for collecting busy season extra fee',
    ],
    'residential_extra_time'         => [
        'type'             => 'json',
        'can_edit'         => false,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '住宅地址附加费日期',
        'describe_english' => 'Residential address extra time',
        'refer_chinese'    => '收取住宅地址附加费的时间段',
        'refer_english'    => 'Time slot for collecting residential address extra fee'
    ],
    'over_extra_price_and_rules'         => [
        'type'             => 'json',
        'can_edit'         => false,
        'scope'            => ['main', 'userPanel'],
        'describe_chinese' => '渠道附加费计算公式',
        'describe_english' => 'Channel extra price calculation formula',
        'refer_chinese'    => '根据此公式来计算渠道的附加费用',
        'refer_english'    => 'Calculate the extra fee of the channel according to this formula'
    ],
];
// @codingStandardsIgnoreEnd
