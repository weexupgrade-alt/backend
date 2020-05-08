<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/10
 * Time: 上午10:41
 */

class CreateInboundShipmentPlan
{
    protected $serviceUrl;
    public function __construct()
    {
        $this->serviceUrl = "https://mws.amazonservices.com/FulfillmentInboundShipment/2010-10-01";
    }
    
    
    public function createShipmentPlan($params)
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
    
    
        require_once(dirname(__FILE__) . '/Model/CreateInboundShipmentPlanRequest.php');
        require_once(dirname(__FILE__) . '/Model/ResponseMetadata.php');
        
        $request = new FBAInboundServiceMWS_Model_CreateInboundShipmentPlanRequest();
        $request->setSellerId(MERCHANT_ID);
    
        $data = [];
        //设置产品
        require_once(dirname(__FILE__) . '/Model/InboundShipmentPlanRequestItem.php');
    
      
        foreach ($params as $key => $val) {
            $item = new FBAInboundServiceMWS_Model_InboundShipmentPlanRequestItem();
            $item->setSellerSKU($val['sku']);
            $item->setQuantity($val['quantity']);
    
            $data[] = $item;
        }
    
        require_once(dirname(__FILE__) . '/Model/InboundShipmentPlanRequestItemList.php');
    
        $items = new FBAInboundServiceMWS_Model_InboundShipmentPlanRequestItemList();
       
        $items->setmember($data);
    
        $request->setInboundShipmentPlanRequestItems($items);
    
        require_once(dirname(__FILE__) . '/Model/Address.php');
    
        $addressModel = new FBAInboundServiceMWS_Model_Address();
        $addressModel->setName('zipto');
        $addressModel->setAddressLine1('3015 S Archer Ave');
        $addressModel->setAddressLine2('');
        $addressModel->setCity('Chicago');
        $addressModel->setStateOrProvinceCode('IL');
        $addressModel->setPostalCode('PostalCode');
        $addressModel->setCountryCode('US');
        $request->setShipFromAddress($addressModel);
    
        return $this->invokeCreateInboundShipmentPlan($service, $request);
    }
    
    
    private function invokeCreateInboundShipmentPlan(FBAInboundServiceMWS_Interface $service, $request)
    {
        try {
            $response = $service->CreateInboundShipmentPlan($request);
            $dom = new DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput       = true;
            $res = $dom->saveXML();
            $xml =simplexml_load_string($res);
            $xmljson= json_encode($xml);
            $xml=json_decode($xmljson, true);
            
            return $xml['CreateInboundShipmentPlanResult'];
        } catch (FBAInboundServiceMWS_Exception $ex) {
            throw new Exception($ex->getMessage());
        }
    }
}
