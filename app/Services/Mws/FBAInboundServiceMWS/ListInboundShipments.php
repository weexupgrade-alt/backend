<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/13
 * Time: 上午11:52
 */

class ListInboundShipments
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
    
    public function listInboundShipments($param)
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
         * sample for List Inbound Shipments Action
         ***********************************************************************/
        // @TODO: set request. Action can be passed as FBAInboundServiceMWS_Model_ListInboundShipments
        require_once(dirname(__FILE__) . '/Model/ListInboundShipmentsRequest.php');
        
        $request = new FBAInboundServiceMWS_Model_ListInboundShipmentsRequest();
        $request->setSellerId($this->account->merchant_id);
        
        if ($param) {
            require_once(dirname(__FILE__) . '/Model/ShipmentIdList.php');
            $shipmentId = new FBAInboundServiceMWS_Model_ShipmentIdList();
            $shipmentId->setmember($param);
            $request->setShipmentIdList($shipmentId);
        } else {
            require_once(dirname(__FILE__) . '/Model/ShipmentStatusList.php');
            $status = new FBAInboundServiceMWS_Model_ShipmentStatusList();
            $status->setmember('SHIPPED');
            
            $request->setShipmentStatusList($status);
        }
        
        
        // object or array of parameters
        return $this->invokeListInboundShipments($service, $request);
    }
    
    /**
     * Get List Inbound Shipments Action Sample
     * Gets competitive pricing and related information for a product identified by
     * the MarketplaceId and ASIN.
     *
     * @param FBAInboundServiceMWS_Interface $service instance of FBAInboundServiceMWS_Interface
     * @param mixed                          $request FBAInboundServiceMWS_Model_ListInboundShipments or array of parameters
     */
    
    private function invokeListInboundShipments(FBAInboundServiceMWS_Interface $service, $request)
    {
        try {
            $response = $service->ListInboundShipments($request);
            
            $dom = new DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput       = true;
            $res                     = $dom->saveXML();
            $xml                     = simplexml_load_string($res);
            $xmljson                 = json_encode($xml);
            $xml                     = json_decode($xmljson, true);
            return $xml['ListInboundShipmentsResult'];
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
