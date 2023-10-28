<?php

namespace App\Services\Robot;

use GuzzleHttp\Exception\GuzzleException;
use App\Exceptions\LogicException;

class RobotPutawayService
{
    /** @var RobotService $robotService */
    private $robotService;
    public function __construct()
    {
        $this->robotService = app('robotService');
    }

    public function new(array $data): array
    {
        $putawayData = [
            'EventType' => 'NEW',
            'LicensePlate' => '',
            'RequestId' => '',
            'JobId' => '',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => 5,
            'JobTasks' => [
                'PutawayJobTask' => [
                    // 多个 PutawayJobTask 根据传入的数据结构进行转换
                ]
            ],

        ];

        // 系统字段命名转为 Locus 需要的字段
        // TODO

        // 循环接收到的 tasks 进行组装
        // TODO

        // <PutawayJob>
        // <EventType>NEW</EventType>
        // <LicensePlate>T12345</LicensePlate>
        // <RequestId>0000000001</RequestId>
        // <JobId>123456789</JobId>
        // <JobDate>2019-08-12T13:23:06-04:00</JobDate>
        // <JobPriority>5</JobPriority>
        // <JobTasks>
        // <PutawayJobTask>
        // <JobTaskId>1</JobTaskId>
        // <EventAction>NEW</EventAction>
        // <InnerLicensePlate />
        // <OrderId>PO-123456</OrderId>
        // <OrderLineId>5</OrderLineId>
        // <OrderTaskId>100001</OrderTaskId>
        // <OrderType>PO</OrderType>
        // <CustOwner>ABC</CustOwner>
        // <SiteId>WH001</SiteId>
        // <TaskType>PUT</TaskType>
        // <TaskLocation>M011051A</TaskLocation>
        // <TaskZone>M</TaskZone>
        // <TaskWorkArea>M01</TaskWorkArea>
        // <TaskQty>24</TaskQty>
        // <ItemNo>30879</ItemNo>
        // <ItemUPC>123456789012</ItemUPC>
        // <ItemUPC>789012345678</ItemUPC>
        // <ItemDesc>Large T-Shirt</ItemDesc>
        // <ItemStyle>000189</ItemStyle>
        // <ItemColor>RED</ItemColor>
        // <ItemSize>L</ItemSize>
        // <ItemLength>8.55</ItemLength>
        // <ItemWidth>15.85</ItemWidth>
        // <ItemHeight>1.00</ItemHeight>
        // <ItemWeight>0.50</ItemWeight>
        // <ItemImageUrl>https://images.abc.com/30879.jpg</ItemImageUrl>
        // <LotNo />
        // <SerialNo />
        // <Custom1>A</Custom1>
        // <Custom2>B</Custom2>
        // </PutawayJobTask>
        // <PutawayJobTask>
        // <JobTaskId>0</JobTaskId>
        // <EventAction>NEW</EventAction>
        // <CustOwner>ABC</CustOwner>
        // <SiteId>WH001</SiteId>
        // <TaskType>PUTDROP</TaskType>
        // <TaskLocation>PUT001</TaskLocation>
        // </PutawayJobTask>
        // </JobTasks>
        // </PutawayJob>

        return $this->robotService->putawayJob($putawayData);
    }

    public function update(array $data): array
    {
        $putawayData = [
            'EventType' => 'UPDATE',
            'LicensePlate' => '',
            'RequestId' => '',
            'JobId' => '',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => 5,
            'JobTasks' => [
                'PutawayJobTask' => [
                    // 多个 JobTask 根据传入的数据结构进行转换
                ]
            ],

        ];

        // 系统字段命名转为 Locus 需要的字段
        // TODO

        // 循环接收到的 tasks 进行组装
        // TODO

        // <PutawayJob>
        // <EventType>UPDATE</EventType>
        // <LicensePlate>T12345</LicensePlate>
        // <RequestId>0000000002</RequestId>
        // <JobId>123456789</JobId>
        // <JobDate>2019-08-12T13:23:06-04:00</JobDate>
        // <JobTasks>
        // <PutawayJobTask>
        // <JobTaskId>1</JobTaskId>
        // <EventAction>UPDATE</EventAction>
        // <InnerLicensePlate />
        // <OrderId>PO-123456</OrderId>
        // <OrderLineId>5</OrderLineId>
        // <OrderTaskId>100001</OrderTaskId>
        // <OrderType>PO</OrderType>
        // <CustOwner>ABC</CustOwner>
        // <SiteId>WH001</SiteId>
        // <TaskType>PUT</TaskType>
        // <TaskLocation>M031132B</TaskLocation>
        // <TaskZone>M</TaskZone>
        // <TaskWorkArea>M01</TaskWorkArea>
        // <TaskQty>24</TaskQty>
        // <ItemNo>30879</ItemNo>
        // <ItemUPC>123456789012</ItemUPC>
        // <ItemUPC>789012345678</ItemUPC>
        // <ItemDesc>Large T-Shirt</ItemDesc>
        // <ItemStyle>000189</ItemStyle>
        // <ItemColor>RED</ItemColor>
        // <ItemSize>L</ItemSize>
        // <ItemLength>8.55</ItemLength>
        // <ItemWidth>15.85</ItemWidth>
        // <ItemHeight>1.00</ItemHeight>
        // <ItemWeight>0.50</ItemWeight>
        // <ItemImageUrl>https://images.abc.com/30879.jpg</ItemImageUrl>
        // <LotNo />
        // <SerialNo />
        // <Custom1>A</Custom1>
        // <Custom2>B</Custom2>
        // </PutawayJobTask>
        // </JobTasks>
        // </PutawayJob>

        return $this->robotService->putawayJob($putawayData);
    }

    public function cancel(array $data): array
    {
        $putawayData = [
            'EventType' => 'CANCEL',
            'LicensePlate' => '',
            'RequestId' => '',
            'JobId' => '',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
        ];

        // 系统字段命名转为 Locus 需要的字段
        // TODO

        // <PutawayJob>
        // <EventType>CANCEL</EventType>
        // <LicensePlate>T12345</LicensePlate>
        // <RequestId>0000000003</RequestId>
        // <JobId>123456789</JobId>
        // <JobDate>2019-08-12T13:23:06-04:00</JobDate>
        // </PutawayJob>

        return $this->robotService->putawayJob($putawayData);
    }

    /**
     *  拒绝
     * @param array $data
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public function reject(array $data): array
    {
        $putawayData = [
            'EventType' => 'REJECT',
            'EventInfo' => '',
            'LicensePlate' => '',
            'RequestId' => '',
            'JobId' => '',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
        ];

        // 系统字段命名转为 Locus 需要的字段
        // TODO

        // <PutawayJob>
        // <EventType>REJECT</EventType>
        // <EventInfo>License Plate is empty</EventInfo>
        // <LicensePlate>T12345</LicensePlate>
        // <RequestId>0000000004</RequestId>
        // <JobId></JobId>
        // <JobDate>2019-08-12T13:23:06-04:00</JobDate>
        // </PutawayJob>

        return $this->robotService->putawayJob($putawayData);
    }
}
