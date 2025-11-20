<?php

namespace Tests\old\Traits;

use Illuminate\Foundation\Testing\WithFaker;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Facades\Excel;

// @codingStandardsIgnoreStart
trait MockData
{
    use WithFaker;

    public function getChargeNamesMockData()
    {
        return [
            [
                "key"          => "CHARGE_NAME_SHIPPING",
                "chinese_name" => "运费",
                "english_name" => "Shipping Fee",
                "name"         => "SHIPPING"
            ],
            [
                "key"          => "CHARGE_NAME_SHIPPING_ADDITIONAL",
                "chinese_name" => "运费附加费",
                "english_name" => "Freight Surcharge",
                "name"         => "SHIPPING_ADDITIONAL"
            ],
            [
                "key"          => "CHARGE_NAME_SIGCON",
                "chinese_name" => "签收费",
                "english_name" => "Signature Fee",
                "name"         => "SIGCON"
            ],
            [
                "key"          => "CHARGE_NAME_HANDLE",
                "chinese_name" => "处理费",
                "english_name" => "Processing Fee",
                "name"         => "HANDLE"
            ],
            [
                "key"          => "CHARGE_NAME_PACKING",
                "chinese_name" => "包材费",
                "english_name" => "Packaging Fee",
                "name"         => "PACKING"
            ],
            [
                "key"          => "CHARGE_NAME_SERVICE",
                "chinese_name" => "服务费",
                "english_name" => "Service Fee",
                "name"         => "SERVICE"
            ],
            [
                "key"          => "CHARGE_NAME_FUEL",
                "chinese_name" => "燃油费",
                "english_name" => "Fuel Surcharge",
                "name"         => "FUEL"
            ],
            [
                "key"          => "CHARGE_NAME_CHANGE_BARCODE",
                "chinese_name" => "换标费",
                "english_name" => "Label Replacement Fee",
                "name"         => "CHANGE_BARCODE"
            ],
            [
                "key"          => "CHARGE_NAME_LATE_PAYMENT",
                "chinese_name" => "滞纳金",
                "english_name" => "Late Payment Fee",
                "name"         => "LATE_PAYMENT"
            ],
            [
                "key"          => "CHARGE_NAME_CATEGORY",
                "chinese_name" => "品类费",
                "english_name" => "Category Fee",
                "name"         => "CATEGORY"
            ],
            [
                "key"          => "CHARGE_NAME_STORAGE",
                "chinese_name" => "仓储费",
                "english_name" => "Storage Fee",
                "name"         => "STORAGE"
            ],
            [
                "key"          => "CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL",
                "chinese_name" => "仓储旺季附加费",
                "english_name" => "Peak Season Storage Surcharge",
                "name"         => "STORAGE_BUSY_SEASON_ADDITIONAL"
            ],
            [
                "key"          => "CHARGE_NAME_DISCARD",
                "chinese_name" => "弃置费",
                "english_name" => "Disposal Fee",
                "name"         => "DISCARD"
            ],
            [
                "key"          => "CHARGE_NAME_TAKE_PHOTO",
                "chinese_name" => "拍照费",
                "english_name" => "Photography Fee",
                "name"         => "TAKE_PHOTO"
            ],
            [
                "key"          => "CHARGE_NAME_PICKUP_SELF",
                "chinese_name" => "自提费",
                "english_name" => "Pickup Fee",
                "name"         => "PICKUP_SELF"
            ],
            [
                "key"          => "CHARGE_NAME_CHECK",
                "chinese_name" => "清点费",
                "english_name" => "Inventory Counting Fee",
                "name"         => "CHECK"
            ],
            [
                "key"          => "CHARGE_NAME_INBOUND_FIRST",
                "chinese_name" => "优先入库费",
                "english_name" => "Priority Inbound Fee",
                "name"         => "INBOUND_FIRST"
            ],
            [
                "key"          => "CHARGE_NAME_OUTBOUND_FIRST",
                "chinese_name" => "优先出库费",
                "english_name" => "Priority Outbound Fee",
                "name"         => "OUTBOUND_FIRST"
            ],
            [
                "key"          => "CHARGE_NAME_HANDLE_TIMEOUT",
                "chinese_name" => "延迟处理费",
                "english_name" => "Delay Processing Fee",
                "name"         => "HANDLE_TIMEOUT"
            ],
            [
                "key"          => "CHARGE_NAME_UNLOADING",
                "chinese_name" => "卸柜费",
                "english_name" => "Container Unloading Fee",
                "name"         => "UNLOADING"
            ],
            [
                "key"          => "CHARGE_NAME_LIVE_UNLOADING",
                "chinese_name" => "当场卸柜费",
                "english_name" => "On-Site Container Unloading Fee",
                "name"         => "LIVE_UNLOADING"
            ],
            [
                "key"          => "CHARGE_NAME_UNLOADING_BOXES",
                "chinese_name" => "卸柜箱数附加费",
                "english_name" => "Container Unloading Quantity Surcharge",
                "name"         => "UNLOADING_BOXES"
            ],
            [
                "key"          => "CHARGE_NAME_UNLOADING_SKUS",
                "chinese_name" => "卸柜SKU附加费",
                "english_name" => "SKU-Based Container Unloading Surcharge",
                "name"         => "UNLOADING_SKUS"
            ],
            [
                "key"          => "CHARGE_NAME_RESIDENCE",
                "chinese_name" => "住宅地址附加费",
                "english_name" => "Residential Address Surcharge",
                "name"         => "RESIDENCE"
            ],
            [
                "key"          => "CHARGE_NAME_OVER_LONG",
                "chinese_name" => "超长附加费",
                "english_name" => "Overlength Surcharge",
                "name"         => "OVER_LONG"
            ],
            [
                "key"          => "CHARGE_NAME_OVER_WEIGHT",
                "chinese_name" => "超重附加费",
                "english_name" => "Overweight Surcharge",
                "name"         => "OVER_WEIGHT"
            ],
            [
                "key"          => "CHARGE_NAME_OVER_LARGE",
                "chinese_name" => "超大件附加费",
                "english_name" => "Oversized Item Surcharge",
                "name"         => "OVER_LARGE"
            ],
            [
                "key"          => "CHARGE_NAME_ADDRESS_REMOTE",
                "chinese_name" => "偏远地址附加费",
                "english_name" => "Remote Area Surcharge",
                "name"         => "ADDRESS_REMOTE"
            ],
            [
                "key"          => "CHARGE_NAME_OVER_CHANNEL",
                "chinese_name" => "超渠道附加费",
                "english_name" => "Out-of-Channel Surcharge",
                "name"         => "OVER_CHANNEL"
            ],
            [
                "key"          => "CHARGE_NAME_ABNORMITY",
                "chinese_name" => "异形附加费",
                "english_name" => "Irregular Packaging Surcharge",
                "name"         => "ABNORMITY"
            ],
            [
                "key"          => "CHARGE_NAME_DANGER",
                "chinese_name" => "危险品附加费",
                "english_name" => "Hazardous Materials Surcharge",
                "name"         => "DANGER"
            ],
            [
                "key"          => "CHARGE_NAME_BUSY_SEASON",
                "chinese_name" => "旺季附加费",
                "english_name" => "Peak Season Surcharge",
                "name"         => "BUSY_SEASON"
            ],
            [
                "key"          => "CHARGE_NAME_REFUSE_BACK",
                "chinese_name" => "拒收/召回费",
                "english_name" => "Return/Recall Fee",
                "name"         => "REFUSE_BACK"
            ],
            [
                "key"          => "CHARGE_NAME_RETURN_BACK",
                "chinese_name" => "无法派送退回费",
                "english_name" => "Failed Delivery Return Fee",
                "name"         => "RETURN_BACK"
            ],
            [
                "key"          => "CHARGE_NAME_ADDRESS_CHARGE",
                "chinese_name" => "地址校验更改费",
                "english_name" => "Address Validation Fee",
                "name"         => "ADDRESS_CHARGE"
            ],
            [
                "key"          => "CHARGE_NAME_CALSUR",
                "chinese_name" => "加州地区附加费",
                "english_name" => "California Area Surcharge",
                "name"         => "CALSUR"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_DRAYAGE",
                "chinese_name" => "卡车/拖车费",
                "english_name" => "Truck/Trailer Fee",
                "name"         => "TRUCK/DRAYAGE"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_CHASSIS",
                "chinese_name" => "卡车/车架费",
                "english_name" => "Truck/Chassis Fee",
                "name"         => "TRUCK/CHASSIS"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_TRI_AXLE",
                "chinese_name" => "卡车/车架费(三轴)",
                "english_name" => "Truck/Chassis Fee (Tri-Axle)",
                "name"         => "TRUCK/TRI_AXLE"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_CHASSIS_SPLIT",
                "chinese_name" => "卡车/车架分离费",
                "english_name" => "Truck/Chassis Detachment Fee",
                "name"         => "TRUCK/CHASSIS_SPLIT"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_PIER_PASS",
                "chinese_name" => "卡车/疏港费",
                "english_name" => "Truck/Demurrage Fee",
                "name"         => "TRUCK/PIER_PASS"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_PRE_PULL",
                "chinese_name" => "卡车/预提费",
                "english_name" => "Truck/Pre-Pull Fee",
                "name"         => "TRUCK/PRE_PULL"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_DRY_RUN",
                "chinese_name" => "卡车/空跑费",
                "english_name" => "Truck/Deadhead Fee",
                "name"         => "TRUCK/DRY_RUN"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_YARD_STORAGE",
                "chinese_name" => "卡车/存柜费",
                "english_name" => "Truck/Storage Fee",
                "name"         => "TRUCK/YARD_STORAGE"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_DETENTION",
                "chinese_name" => "卡车/等时费",
                "english_name" => "Truck/Detention Fee",
                "name"         => "TRUCK/DETENTION"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_OVERWEIGHT",
                "chinese_name" => "卡车/超重费",
                "english_name" => "Truck/Overweight Fee",
                "name"         => "TRUCK/OVERWEIGHT"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_PORT_CONGESTION",
                "chinese_name" => "卡车/码头拥堵费",
                "english_name" => "Truck/Port Congestion Fee",
                "name"         => "TRUCK/PORT_CONGESTION"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_RUSH",
                "chinese_name" => "卡车/加急费",
                "english_name" => "Truck/Expedite Fee",
                "name"         => "TRUCK/RUSH"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_SERVICE_DEMURRAGE",
                "chinese_name" => "卡车/代缴Demurrage",
                "english_name" => "Truck/Proxy Demurrage Fee",
                "name"         => "TRUCK/SERVICE_DEMURRAGE"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_SERVICE_DETENTION",
                "chinese_name" => "卡车/代缴Detention",
                "english_name" => "Truck/Proxy Detention Fee",
                "name"         => "TRUCK/SERVICE_DETENTION"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_HAZMATSURCHARGE",
                "chinese_name" => "卡车/危险品附加费",
                "english_name" => "Truck/Hazardous Materials Surcharge",
                "name"         => "TRUCK/HAZMATSURCHARGE"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_SCALE_CHARGE",
                "chinese_name" => "卡车/称重费",
                "english_name" => "Truck/Weighing Fee",
                "name"         => "TRUCK/SCALE_CHARGE"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_CLEANING",
                "chinese_name" => "卡车/清洁费",
                "english_name" => "Truck/Cleaning Fee",
                "name"         => "TRUCK/CLEANING"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_CANCEL",
                "chinese_name" => "卡车/取消费",
                "english_name" => "Truck/Cancellation Fee",
                "name"         => "TRUCK/CANCEL"
            ],
            [
                "key"          => "CHARGE_NAME_TRUCK_SPECIAL_LOCATION_RETURN_CHARGE",
                "chinese_name" => "卡车/特殊地点还柜费",
                "english_name" => "Truck/Special Location Return Fee",
                "name"         => "TRUCK/SPECIAL_LOCATION_RETURN_CHARGE"
            ],
            [
                "key"          => "CHARGE_NAME_USERBILL_TRANSFER",
                "chinese_name" => "转移汇总",
                "english_name" => "User Bill Transfer",
                "name"         => "USERBILL_TRANSFER"
            ],
            [
                "key"          => "CHARGE_NAME_USER_TRANSFER",
                "chinese_name" => "转移汇总",
                "english_name" => "User Transfer",
                "name"         => "USER_TRANSFER"
            ],
            [
                "key"          => "CHARGE_NAME_CHARGING_ONLINE",
                "chinese_name" => "在线充值",
                "english_name" => "Online charge",
                "name"         => "CHARGING_ONLINE"
            ],
            [
                "key"          => "CHARGE_NAME_CHARGING_MANUAL",
                "chinese_name" => "人工充值",
                "english_name" => "Manual Recharge",
                "name"         => "CHARGING_MANUAL"
            ],
            [
                "key"          => "CHARGE_NAME_UNKNOWN",
                "chinese_name" => "未知费用",
                "english_name" => "Unknown",
                "name"         => "UNKNOWN"
            ],
        ];
    }
    public function getTruckDeliveryChargesMockData()
    {
        return [
        [
        'name' => 'TRUCK/DRAYAGE',
        'chinese_name' => '卡车/拖车费',
        'price' => 0,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => [],
        'note' => '',
        ],
        [
        'name' => 'TRUCK/CHASSIS',
        'chinese_name' => '卡车/车架费',
        'price' => 888,
        'amount' => 0,
        'unit' => '天',
        'final_price' => 0,
        'mutex' => ['TRUCK/TRI_AXLE'],
        'note' => '最低收费2天',
        ],
        [
        'name' => 'TRUCK/TRI_AXLE',
        'chinese_name' => '卡车/车架费(三轴)',
        'price' => 80,
        'amount' => 0,
        'unit' => '天',
        'final_price' => 0,
        'mutex' => ['TRUCK/CHASSIS'],
        'note' => '超重柜(48,000lb+)必须使用三轴车架',
        ],
        [
        'name' => 'TRUCK/CHASSISS_PLIT',
        'chinese_name' => '卡车/车架分离费',
        'price' => 120,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => [],
        'note' => '',
        ],
        [
        'name' => 'TRUCK/PIER_PASS',
        'chinese_name' => '卡车/疏港费',
        'price' => 75,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => [],
        'note' => '',
        ],
        [
        'name' => 'TRUCK/PRE_PULL',
        'chinese_name' => '卡车/预提费',
        'price' => 200,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => [],
        'note' => '',
        ],
        [
        'name' => 'TRUCK/DRY_RUN',
        'chinese_name' => '卡车/空跑费',
        'price' => 150,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => [],
        'note' => '$150起',
        ],
        [
        'name' => 'TRUCK/YARD_STORAGE',
        'chinese_name' => '卡车/存柜费',
        'price' => 35,
        'amount' => 0,
        'unit' => '天',
        'final_price' => 0,
        'mutex' => [],
        'note' => '',
        ],
        [
        'name' => 'TRUCK/DETENTION',
        'chinese_name' => '卡车/卸货等待费',
        'price' => 80,
        'amount' => 0,
        'unit' => '小时',
        'final_price' => 0,
        'mutex' => [],
        'note' => 'LIVE 卸柜等时费',
        ],
        [
        'name' => 'TRUCK/OVERWEIGHT_20GP38-40',
        'chinese_name' => '卡车/超重(38,000-40,000lb)',
        'price' => 100,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => ['TRUCK/OVERWEIGHT_20GP40-42','TRUCK/OVERWEIGHT_20GP42-44','TRUCK/OVERWEIGHT_20GP44-48'],
        'note' => "20'GP 超重费",
        ],
        [
        'name' => 'TRUCK/OVERWEIGHT_20GP40-42',
        'chinese_name' => '卡车/超重(40,000-42,000lb)',
        'price' => 250,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => ['TRUCK/OVERWEIGHT_20GP38-40','TRUCK/OVERWEIGHT_20GP42-44','TRUCK/OVERWEIGHT_20GP44-48'],
        'note' => "20'GP 超重费",
        ],
        [
        'name' => 'TRUCK/OVERWEIGHT_20GP42-44',
        'chinese_name' => '卡车/超重(42,000-44,000lb)',
        'price' => 350,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => ['TRUCK/OVERWEIGHT_20GP38-40','TRUCK/OVERWEIGHT_20GP40-42','TRUCK/OVERWEIGHT_20GP44-48'],
        'note' => "20'GP 超重费",
        ],
        [
        'name' => 'TRUCK/OVERWEIGHT_20GP44-48',
        'chinese_name' => '卡车/超重(44,000-48,000lb)',
        'price' => 500,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => ['TRUCK/OVERWEIGHT_20GP38-40','TRUCK/OVERWEIGHT_20GP40-42','TRUCK/OVERWEIGHT_20GP42-44'],
        'note' => "20'GP 超重费",
        ],
        [
        'name' => 'TRUCK/OVERWEIGHT_40GP40-42',
        'chinese_name' => '卡车/超重(40,000-42,000lb)',
        'price' => 100,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => ['TRUCK/OVERWEIGHT_40GP42-46','TRUCK/OVERWEIGHT_40GP46-48'],
        'note' => "40'GP & 40'HQ 超重费",
        ],
        [
        'name' => 'TRUCK/OVERWEIGHT_40GP42-46',
        'chinese_name' => '卡车/超重(42,000-46,000lb)',
        'price' => 250,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => ['TRUCK/OVERWEIGHT_40GP40-42','TRUCK/OVERWEIGHT_40GP46-48'],
        'note' => "40'GP & 40'HQ 超重费",
        ],
        [
        'name' => 'TRUCK/OVERWEIGHT_40GP46-48',
        'chinese_name' => '卡车/超重(46,000-48,000lb)',
        'price' => 350,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => ['TRUCK/OVERWEIGHT_40GP40-42','TRUCK/OVERWEIGHT_40GP42-46'],
        'note' => "40'GP & 40'HQ 超重费",
        ],
        [
        'name' => 'TRUCK/PORT_CONGESTION',
        'chinese_name' => '卡车/拥堵费',
        'price' => 150,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => [],
        'note' => '',
        ],
        [
        'name' => 'TRUCK/RUSH',
        'chinese_name' => '卡车/加急费',
        'price' => 100,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => [],
        'note' => '根据LFD日期收取，$100起',
        ],
        [
        'name' => 'TRUCK/SCALE_CHARGE',
        'chinese_name' => '卡车/称重费',
        'price' => 75,
        'amount' => 0,
        'unit' => '柜',
        'final_price' => 0,
        'mutex' => [],
        'note' => '',
        ],
        [
        'name' => 'TRUCK/CLEANING',
        'chinese_name' => '卡车/清洁费',
        'price' => 20,
        'amount' => 0,
        'unit' => '柜',
        'final_price' => 0,
        'mutex' => [],
        'note' => '',
        ],
        [
        'name' => 'TRUCK/CANCEL',
        'chinese_name' => '卡车/取消费',
        'price' => 50,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => [],
        'note' => '',
        ],
        [
        'name' => 'TRUCK/SPECIAL_LOCATION_RETURN_CHARGE',
        'chinese_name' => '卡车/特殊地点还柜费',
        'price' => 0,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => [],
        'note' => '实报实收',
        ],
        [
        'name' => 'TRUCK/SERVICE_DEMURRAGE',
        'chinese_name' => '卡车/代缴Demurrage',
        'price' => 0,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => [],
        'note' => '实报实收',
        ],
        [
        'name' => 'TRUCK/SERVICE_DETENTION',
        'chinese_name' => '卡车/代缴Detention',
        'price' => 0,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => [],
        'note' => '实报实收',
        ],
        [
        'name' => 'TRUCK/HAZMATSURCHARGE20',
        'chinese_name' => '卡车/9类危险品附加费',
        'price' => 125,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => ['TRUCK/HAZMATSURCHARGE40'],
        'note' => '20GP',
        ],
        [
        'name' => 'TRUCK/HAZMATSURCHARGE40',
        'chinese_name' => '卡车/9类危险品附加费',
        'price' => 225,
        'amount' => 0,
        'unit' => '次',
        'final_price' => 0,
        'mutex' => ['TRUCK/HAZMATSURCHARGE20'],
        'note' => '40GP&40HQ',
        ]];
    }
    public function getTruckOutboundChargesMockData()
    {
        return [
        [
            'name' => 'UNLOADING',
            'chinese_name' => '卸柜费',
            'price' => 0,
            'amount' => 1,
            'unit' => '次',
            'final_price' => 0,
            'note' => '根据柜型确定',
        ],
        [
            'name' => 'SHIPPING',
            'chinese_name' => '运费',
            'price' => 0,
            'amount' => 0,
            'unit' => '次',
            'final_price' => 0,
            'note' => '',
        ],
        [
            'name' => 'PICKUP_SELF',
            'chinese_name' => '自提费',
            'price' => 0,
            'amount' => 0,
            'unit' => '次',
            'final_price' => 0,
            'note' => '',
        ],
        [
            'name' => 'CHANGE_BARCODE',
            'chinese_name' => '换标费',
            'price' => 888,
            'amount' => 0,
            'unit' => '片',
            'final_price' => 0,
            'note' => '',
        ],
        [
            'name' => 'STORAGE',
            'chinese_name' => '仓储费',
            'price' => 0.7,
            'amount' => 0,
            'unit' => '卡板',
            'final_price' => 0,
            'note' => '',
        ],
        ];
    }

    public function makeExcel($headers, $data)
    {
        // 整理导入的xlsx文件
        $fileName = $this->faker->uuid() . '.xlsx';
        $filePath = storage_path($fileName);
        // 创建一个空文件
        file_put_contents($filePath, '');
        // 创建excel文件
        // 创建xlsx文件类，准备进行数据写入
        $excelContentTemp = new class ($headers) implements FromCollection, WithTitle {
            private $headers;

            public function __construct($headers)
            {
                $this->headers = [$headers];
            }

            public function collection()
            {
                return collect(
                    $this->headers,
                );
            }

            public function title(): string
            {
                return '模板说明页';
            }
        };
        $excelContent = new class ($data) implements FromCollection, WithTitle {
            private $data;

            public function __construct($data)
            {
                $this->data = $data;
            }

            public function collection()
            {
                return collect(
                    $this->data,
                );
            }

            public function title(): string
            {
                return '实际填写上传页';
            }
        };

        // 生成不同的 sheet
        $excelSheet = new class ($excelContent, $excelContentTemp) implements WithMultipleSheets {
            use Exportable;

            private $excelCount;
            private $excelCountTemp;

            public function __construct($excelCount, $excelCountTemp)
            {
                $this->excelCount = $excelCount;
                $this->excelCountTemp = $excelCountTemp;
            }

            // 指定两个 sheet
            public function sheets(): array
            {
                $sheet = [];
                $sheet[] = $this->excelCountTemp;
                $sheet[] = $this->excelCount;
                return $sheet;
            }
        };
        // 创建excel文件
        Excel::store($excelSheet, $filePath);
        return $filePath;
    }
}
// @codingStandardsIgnoreEnd
