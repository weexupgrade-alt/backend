<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/14
 * Time: 上午5:56
 */

class UpdateInboundShipment
{
    protected $serviceUrl;
    protected $user;
    protected $account;
    public function __construct($userId)
    {
        $this->serviceUrl = "https://mws.amazonservices.com/FulfillmentInboundShipment/2010-10-01";
        $this->user = \App\User::find($userId);
        $this->account = \App\MwsAccount::where('user_id', $userId)->where('status', 1)->first();
    }
    
    
    public function updateInboundShipment($params)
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
            new FBAInboundServiceMWS_Client($this->account->aws_access_key_id, $this->account->aws_secret_access_key, APPLICATION_NAME, APPLICATION_VERSION, $config);
        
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
         * sample for Update Inbound Shipment Action
         ***********************************************************************/
        // @TODO: set request. Action can be passed as FBAInboundServiceMWS_Model_UpdateInboundShipment
        require_once(dirname(__FILE__) . '/Model/UpdateInboundShipmentRequest.php');
        
        $request = new FBAInboundServiceMWS_Model_UpdateInboundShipmentRequest();
        $request->setSellerId($this->account->merchant_id);
        // object or array of parameters
        
        $request->setShipmentId($params['shipmentId']);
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
        $shipmentHeader->setShipmentName($params['shipmentName']);
        $shipmentHeader->setShipFromAddress($addressModel);
        $shipmentHeader->setDestinationFulfillmentCenterId($params['destinationFulfillmentCenterId']);
        $shipmentHeader->setLabelPrepPreference('SELLER_LABEL');
        $shipmentHeader->setShipmentStatus($params['shipmentStatus']);
        
        $request->setInboundShipmentHeader($shipmentHeader);
        
        //设置产品
        require_once(dirname(__FILE__) . '/Model/InboundShipmentItem.php');
        
        $item = new FBAInboundServiceMWS_Model_InboundShipmentItem();
        $item->setShipmentId($params['shipmentId']);
        $item->setSellerSKU($params['SellerSKU']);
        $item->setQuantityShipped($params['QuantityShipped']);
        
        require_once(dirname(__FILE__) . '/Model/InboundShipmentItemList.php');
        $items = new FBAInboundServiceMWS_Model_InboundShipmentItemList();
        $items->setmember([$item]);
        
        $request->setInboundShipmentItems($items);
        
        return $this->invokeUpdateInboundShipment($service, $request);
    }
    
    public function invokeUpdateInboundShipment(FBAInboundServiceMWS_Interface $service, $request)
    {
        try {
            $response = $service->UpdateInboundShipment($request);
            
            $dom = new DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput       = true;
            $res                     = $dom->saveXML();
            $xml                     = simplexml_load_string($res);
            $xmljson                 = json_encode($xml);
            $xml                     = json_decode($xmljson, true);
            return $xml;
        } catch (FBAInboundServiceMWS_Exception $ex) {
            echo("Caught Exception: " . $ex->getMessage() . "\n");
            echo("Response Status Code: " . $ex->getStatusCode() . "\n");
            echo("Error Code: " . $ex->getErrorCode() . "\n");
            echo("Error Type: " . $ex->getErrorType() . "\n");
            echo("Request ID: " . $ex->getRequestId() . "\n");
            echo("XML: " . $ex->getXML() . "\n");
            echo("ResponseHeaderMetadata: " . $ex->getResponseHeaderMetadata() . "\n");
        }
    }
}
