<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/10
 * Time: 上午10:41
 */
class CreateInboundShipment
{
    protected $serviceUrl;
    
    public function __construct()
    {
        // More endpoints are listed in the MWS Developer Guide
        // North America:
        //$serviceUrl = "https://mws.amazonservices.com/FulfillmentInboundShipment/2010-10-01";
        // Europe
        //$serviceUrl = "https://mws-eu.amazonservices.com/FulfillmentInboundShipment/2010-10-01";
        // Japan
        //$serviceUrl = "https://mws.amazonservices.jp/FulfillmentInboundShipment/2010-10-01";
        // China
        //$serviceUrl = "https://mws.amazonservices.com.cn/FulfillmentInboundShipment/2010-10-01";
        
        $this->serviceUrl = "https://mws.amazonservices.com/FulfillmentInboundShipment/2010-10-01";
    }
    
    public function createInboundShipment($shipmentPlan, $params)
    {
        require_once(base_path('app/Services/Mws/.config.inc.php'));
        
        $config = array('ServiceURL' => $this->serviceUrl,
                        'ProxyHost' => null,
                        'ProxyPort' => -1,
                        'ProxyUsername' => null,
                        'ProxyPassword' => null,
                        'MaxErrorRetry' => 3,);
        require_once(dirname(__FILE__) . '/Client.php');
    
        $service =
            new FBAInboundServiceMWS_Client(AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, APPLICATION_NAME, APPLICATION_VERSION, $config);
        
        /************************************************************************
         * Uncomment to try out Mock Service that simulates FBAInboundServiceMWS
         * responses without calling FBAInboundServiceMWS service.
         *
         * Responses are loaded from local XML files. You can tweak XML files to
         * experiment with various outputs during development
         *
         * XML files available under FBAInboundServiceMWS/Mock tree
         *
         ***********************************************************************/
        // $service = new FBAInboundServiceMWS_Mock();
        
        /************************************************************************
         * Setup request parameters and uncomment invoke to try out
         * sample for Create Inbound Shipment Action
         ***********************************************************************/
        require_once(dirname(__FILE__) . '/Model/CreateInboundShipmentRequest.php');
    
        $request = new FBAInboundServiceMWS_Model_CreateInboundShipmentRequest();
        $request->setSellerId(MERCHANT_ID);
       
        $shipmentId = $shipmentPlan['InboundShipmentPlans']['member']['ShipmentId'];
        $request->setShipmentId($shipmentId);
    
        require_once(dirname(__FILE__) . '/Model/Address.php');
        $addressModel = new FBAInboundServiceMWS_Model_Address();
        $addressModel->setName('zipto');
        $addressModel->setAddressLine1('3015 S Archer Ave');
        $addressModel->setAddressLine2('');
        $addressModel->setCity('Chicago');
        $addressModel->setStateOrProvinceCode('IL');
        $addressModel->setPostalCode('PostalCode');
        $addressModel->setCountryCode('US');
    
        require_once(dirname(__FILE__) . '/Model/InboundShipmentHeader.php');
        $shipmentHeader = new FBAInboundServiceMWS_Model_InboundShipmentHeader();
        $shipmentHeader->setShipmentName(date('Y-m-d H:i:s'));
        $shipmentHeader->setShipFromAddress($addressModel); //设置退货地址
        $shipmentHeader->setDestinationFulfillmentCenterId($shipmentPlan['InboundShipmentPlans']['member']['DestinationFulfillmentCenterId']);
        $shipmentHeader->setLabelPrepPreference('SELLER_LABEL');
        $shipmentHeader->setShipmentStatus('WORKING');
        $request->setInboundShipmentHeader($shipmentHeader);
        
        //设置产品
        require_once(dirname(__FILE__) . '/Model/InboundShipmentItem.php');
        
        $data = [];
        foreach ($params as $key => $val) {
            $item = new FBAInboundServiceMWS_Model_InboundShipmentItem();
            $item->setShipmentId($shipmentId);
            $item->setSellerSKU($val['sku']);
            $item->setQuantityShipped($val['quantity']);
            $data[] = $item;
        }

    
        require_once(dirname(__FILE__) . '/Model/InboundShipmentItemList.php');
        $items = new FBAInboundServiceMWS_Model_InboundShipmentItemList();
        $items->setmember($data);
        
        $request->setInboundShipmentItems($items);
        
        // object or array of parameters
        return $this->invokeCreateInboundShipment($service, $request);
    }
    
    
    /**
     * Get Create Inbound Shipment Action Sample
     * Gets competitive pricing and related information for a product identified by
     * the MarketplaceId and ASIN.
     *
     * @param FBAInboundServiceMWS_Interface $service instance of FBAInboundServiceMWS_Interface
     * @param mixed                          $request FBAInboundServiceMWS_Model_CreateInboundShipment or array of parameters
     */
    
    private function invokeCreateInboundShipment(FBAInboundServiceMWS_Interface $service, $request)
    {
        try {
            $response = $service->CreateInboundShipment($request);
            $dom = new DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput       = true;
            $res =  $dom->saveXML();
            $xml =simplexml_load_string($res);
            $xmljson= json_encode($xml);
            $xml=json_decode($xmljson, true);
    
            return $xml;
        } catch (FBAInboundServiceMWS_Exception $ex) {
            throw new Exception($ex->getMessage());
        }
    }
}
