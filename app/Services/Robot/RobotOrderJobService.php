<?php

namespace App\Services\Robot;

class RobotOrderJobService
{
    /** @var RobotService $robotService */
    private $robotService;
    public function __construct()
    {
        $this->robotService = app('robotService');
    }

    public function new(array $data): array
    {
        $orderJobData = [
            'EventType' => 'NEW',
            'JobId' => '',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => 3,
            'JobPriorityGroup' => 3,
            'RequestId' => '',
            'SingleUnit' => false,
            'JobTasks' => [
                'OrderJobTask' => [
                    // 多个 OrderJobTask 根据传入的数据结构进行转换
                ]
            ],
        ];

        // 系统字段命名转为 Locus 需要的字段
        // TODO

        // 循环接收到的 tasks 进行组装
        // TODO

        // <OrderJob>
        // <EventType>NEW</EventType>
        // <JobId>090000043119715</JobId>
        // <JobDate>2018-05-14T05:48:07</JobDate>
        // <JobPriority>3</JobPriority>
        // <JobPriorityGroup>3</JobPriorityGroup>
        // <RequestId>641217727D75257AE053419CD40A1C2C</RequestId>
        // <SingleUnit>false</SingleUnit>
        // <JobTasks>
        // <OrderJobTask>
        // <JobTaskId>902123101</JobTaskId>
        // <OrderId>82709683</OrderId>
        // <OrderLineId>1</OrderLineId>
        // <OrderTaskId>177571404</OrderTaskId>
        // <CustOwner>XYZCOMPANY</CustOwner>
        // <SiteId>XYZ0029</SiteId>
        // <TaskType>PICK</TaskType>
        // <TaskSequence>0</TaskSequence>
        // <TaskSubSequence>0</TaskSubSequence>
        // <TaskTravelPriority>0</TaskTravelPriority>
        // <TaskLocation>L090112E</TaskLocation>
        // <TaskZone>L</TaskZone>
        // <TaskWorkArea>L02</TaskWorkArea>
        // <TaskQty>1</TaskQty>
        // <ItemNo>8175101</ItemNo>
        // <ItemUPC>410010006266</ItemUPC>
        // <ItemDesc>Black Dress Shoe Wingtip</ItemDesc>
        // <ItemStyle>SHOE</ItemStyle>
        // <ItemColor>Black</ItemColor>
        // <ItemSize>13</ItemSize>
        // <ItemLength>14</ItemLength>
        // <ItemWidth>8</ItemWidth>
        // <ItemHeight>6</ItemHeight>
        // <ItemWeight>1.7</ItemWeight>
        // <ItemImageUrl>http://XYZCOMPANY.com/images/8175101.jpg</
        // ItemImageUrl>
        // <Custom1 />
        // <Custom2 />
        // <Custom3 />
        // <Custom4 />
        // <Custom5 />
        // <Custom6 />
        // <Custom7 />
        // <Custom8 />
        // <Custom9 />
        // <Custom10 />
        // </OrderJobTask>
        // <OrderJobTask>
        // <JobTaskId>902123102</JobTaskId>
        // <OrderId>82709683</OrderId>
        // <OrderLineId>2</OrderLineId>
        // <OrderTaskId>177571405</OrderTaskId>
        // <CustOwner>XYZCOMPANY</CustOwner>
        // <SiteId>XYZ0029</SiteId>
        // <TaskType>PICK</TaskType>
        // <TaskSequence>0</TaskSequence>
        // <TaskSubSequence>0</TaskSubSequence>
        // <TaskTravelPriority>0</TaskTravelPriority>
        // <TaskLocation>L06023C</TaskLocation>
        // <TaskZone>L</TaskZone>
        // <TaskWorkArea>L01</TaskWorkArea>
        // <TaskQty>1</TaskQty>
        // <ItemNo>8245156</ItemNo>
        // <ItemUPC>410120003489</ItemUPC>
        // <ItemDesc>Crew Neck Short Sleeve T-Shirt</ItemDesc>
        // <ItemStyle>Apparel</ItemStyle>
        // <ItemColor>White</ItemColor>
        // <ItemSize>XL</ItemSize>
        // <ItemLength>6</ItemLength>
        // <ItemWidth>5</ItemWidth>
        // <ItemHeight>1.3</ItemHeight>
        // <ItemWeight>0.75</ItemWeight>
        // <ItemImageUrl>http://XYZCOMPANY.com/images/8245156.jpg</ItemImageUrl>
        // <Custom1 />
        // <Custom2 />
        // <Custom3 />
        // <Custom4 />
        // <Custom5 />
        // <Custom6 />
        // <Custom7 />
        // <Custom8 />
        // <Custom9 />
        // <Custom10 />
        // <LotNo />
        // <SerialNo />
        // </OrderJobTask>
        // <OrderJobTask>
        // <JobTaskId>902123103</JobTaskId>
        // <OrderId>82709683</OrderId>
        // <OrderLineId>0</OrderLineId>
        // <CustOwner>XYZCOMPANY</CustOwner>
        // <TaskType>PACK</TaskType>
        // <TaskLocation>PACK003</TaskLocation>
        // </OrderJobTask>
        // </JobTasks>
        // </OrderJob>
        return $this->robotService->orderJob($orderJobData);
    }

    public function newHold(array $data): array
    {
        $orderJobData = [
            'EventType' => 'NEWHOLD',
            'JobId' => '',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => 3,
            'JobPriorityGroup' => 3,
            'RequestId' => '',
            'SingleUnit' => false,
            'JobTasks' => [
                'OrderJobTask' => [
                    // 多个 OrderJobTask 根据传入的数据结构进行转换
                ]
            ],
        ];

        // 系统字段命名转为 Locus 需要的字段
        // TODO

        // 循环接收到的 tasks 进行组装
        // TODO

        // <OrderJob>
        // <EventType>NEW</EventType>
        // <JobId>090000043119715</JobId>
        // <JobDate>2018-05-14T05:48:07</JobDate>
        // <JobPriority>3</JobPriority>
        // <JobPriorityGroup>3</JobPriorityGroup>
        // <RequestId>641217727D75257AE053419CD40A1C2C</RequestId>
        // <SingleUnit>false</SingleUnit>
        // <JobTasks>
        // <OrderJobTask>
        // <JobTaskId>902123101</JobTaskId>
        // <OrderId>82709683</OrderId>
        // <OrderLineId>1</OrderLineId>
        // <OrderTaskId>177571404</OrderTaskId>
        // <CustOwner>XYZCOMPANY</CustOwner>
        // <SiteId>XYZ0029</SiteId>
        // <TaskType>PICK</TaskType>
        // <TaskSequence>0</TaskSequence>
        // <TaskSubSequence>0</TaskSubSequence>
        // <TaskTravelPriority>0</TaskTravelPriority>
        // <TaskLocation>L090112E</TaskLocation>
        // <TaskZone>L</TaskZone>
        // <TaskWorkArea>L02</TaskWorkArea>
        // <TaskQty>1</TaskQty>
        // <ItemNo>8175101</ItemNo>
        // <ItemUPC>410010006266</ItemUPC>
        // <ItemDesc>Black Dress Shoe Wingtip</ItemDesc>
        // <ItemStyle>SHOE</ItemStyle>
        // <ItemColor>Black</ItemColor>
        // <ItemSize>13</ItemSize>
        // <ItemLength>14</ItemLength>
        // <ItemWidth>8</ItemWidth>
        // <ItemHeight>6</ItemHeight>
        // <ItemWeight>1.7</ItemWeight>
        // <ItemImageUrl>http://XYZCOMPANY.com/images/8175101.jpg</
        // ItemImageUrl>
        // <Custom1 />
        // <Custom2 />
        // <Custom3 />
        // <Custom4 />
        // <Custom5 />
        // <Custom6 />
        // <Custom7 />
        // <Custom8 />
        // <Custom9 />
        // <Custom10 />
        // </OrderJobTask>
        // <OrderJobTask>
        // <JobTaskId>902123102</JobTaskId>
        // <OrderId>82709683</OrderId>
        // <OrderLineId>2</OrderLineId>
        // <OrderTaskId>177571405</OrderTaskId>
        // <CustOwner>XYZCOMPANY</CustOwner>
        // <SiteId>XYZ0029</SiteId>
        // <TaskType>PICK</TaskType>
        // <TaskSequence>0</TaskSequence>
        // <TaskSubSequence>0</TaskSubSequence>
        // <TaskTravelPriority>0</TaskTravelPriority>
        // <TaskLocation>L06023C</TaskLocation>
        // <TaskZone>L</TaskZone>
        // <TaskWorkArea>L01</TaskWorkArea>
        // <TaskQty>1</TaskQty>
        // <ItemNo>8245156</ItemNo>
        // <ItemUPC>410120003489</ItemUPC>
        // <ItemDesc>Crew Neck Short Sleeve T-Shirt</ItemDesc>
        // <ItemStyle>Apparel</ItemStyle>
        // <ItemColor>White</ItemColor>
        // <ItemSize>XL</ItemSize>
        // <ItemLength>6</ItemLength>
        // <ItemWidth>5</ItemWidth>
        // <ItemHeight>1.3</ItemHeight>
        // <ItemWeight>0.75</ItemWeight>
        // <ItemImageUrl>http://XYZCOMPANY.com/images/8245156.jpg</ItemImageUrl>
        // <Custom1 />
        // <Custom2 />
        // <Custom3 />
        // <Custom4 />
        // <Custom5 />
        // <Custom6 />
        // <Custom7 />
        // <Custom8 />
        // <Custom9 />
        // <Custom10 />
        // <LotNo />
        // <SerialNo />
        // </OrderJobTask>
        // <OrderJobTask>
        // <JobTaskId>902123103</JobTaskId>
        // <OrderId>82709683</OrderId>
        // <OrderLineId>0</OrderLineId>
        // <CustOwner>XYZCOMPANY</CustOwner>
        // <TaskType>PACK</TaskType>
        // <TaskLocation>PACK003</TaskLocation>
        // </OrderJobTask>
        // </JobTasks>
        // </OrderJob>
        return $this->robotService->orderJob($orderJobData);
    }

    public function update(array $data): array
    {
        $orderJobData = [
            'EventType' => 'UPDATE',
            'JobId' => '',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => 0,
            'JobPriorityGroup' => 3,
            'RequestId' => '',
            'SingleUnit' => true,
        ];

        // 系统字段命名转为 Locus 需要的字段
        // TODO

        // <OrderJob>
        // <EventType>UPDATE</EventType>
        // <JobId>090000043119715</JobId>
        // <JobDate>2018-05-14T05:48:07</JobDate>
        // <JobPriority>0</JobPriority>
        // <JobPriorityGroup>3</JobPriorityGroup>
        // <RequestId>641217727D75257AE053419CD40A1C2D</RequestId>
        // <SingleUnit>true</SingleUnit>
        // </OrderJob>

        return $this->robotService->orderJob($orderJobData);
    }

    public function hold(array $data): array
    {
        $orderJobData = [
            'EventType' => 'HOLD',
            'JobId' => '',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => 3,
            'JobPriorityGroup' => 3,
            'RequestId' => '',
        ];

        // 系统字段命名转为 Locus 需要的字段
        // TODO

        // <OrderJob>
        // <EventType>HOLD</EventType>
        // <JobId>090000043119715</JobId>
        // <JobDate>2018-05-14T05:48:07</JobDate>
        // <JobPriority>30</JobPriority>
        // <JobPriorityGroup>20180701</JobPriorityGroup>
        // <RequestId>641217727D75257AE053419CD40A1C2C</RequestId>
        // </OrderJob>

        return $this->robotService->orderJob($orderJobData);
    }

    public function holdRelease(array $data): array
    {
        $orderJobData = [
            'EventType' => 'HOLDRELEASE',
            'JobId' => '',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => 3,
            'JobPriorityGroup' => 3,
            'RequestId' => '',
        ];

        // 系统字段命名转为 Locus 需要的字段
        // TODO

        // <OrderJob>
        // <EventType>HOLDRELEASE</EventType>
        // <JobId>090000043119715</JobId>
        // <JobDate>2018-05-14T05:48:07</JobDate>
        // <JobPriority>30</JobPriority>
        // <JobPriorityGroup>20180701</JobPriorityGroup>
        // <RequestId>641217727D75257AE053419CD40A1C2C</RequestId>
        // </OrderJob>

        return $this->robotService->orderJob($orderJobData);
    }

    public function cancel(array $data): array
    {
        $orderJobData = [
            'EventType' => 'CANCEL',
            'JobId' => '',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => 3,
            'JobPriorityGroup' => 3,
            'RequestId' => '',
        ];

        // 系统字段命名转为 Locus 需要的字段
        // TODO

        // <OrderJob>
        // <EventType>CANCEL</EventType>
        // <JobId>090000043119715</JobId>
        // <JobDate>2018-05-14T05:48:07</JobDate>
        // <JobPriorityGroup>3</JobPriorityGroup>
        // <RequestId>641217727D75257AE053419CD40A1C2C</RequestId>
        // </OrderJob>

        return $this->robotService->orderJob($orderJobData);
    }

    public function dupTote(array $data): array
    {
        $orderJobData = [
            'EventType' => 'DUPTOTE',
            'JobId' => '',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => 3,
            'JobPriorityGroup' => 3,
            'RequestId' => '',
            'SingleUnit' => false,
        ];

        // 系统字段命名转为 Locus 需要的字段
        // TODO

        // <OrderJob>
        // <EventType>DUPTOTE</EventType>
        // <JobId>114455096</JobId>
        // <JobDate>2018-12-17T08:25:18.8123203-05:00</JobDate>
        // <JobPriority>0</JobPriority>
        // <SingleUnit>false</SingleUnit>
        // </OrderJob>

        return $this->robotService->orderJob($orderJobData);
    }
}
