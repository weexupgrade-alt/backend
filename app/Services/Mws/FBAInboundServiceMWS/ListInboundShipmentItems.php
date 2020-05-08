<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/14
 * Time: 上午6:11
 */

class ListInboundShipmentItems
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
    
    
    public function listInboundShipmentItems($shipmentId)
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
    
        require_once(dirname(__FILE__) . '/Model/ListInboundShipmentItemsRequest.php');
    
        $request = new FBAInboundServiceMWS_Model_ListInboundShipmentItemsRequest();
        $request->setSellerId($this->account->merchant_id);
        // object or array of parameters
        $request->setShipmentId($shipmentId);
        return $this->invokeListInboundShipmentItems($service, $request);
    }
    
    
    /**
     * Get List Inbound Shipment Items Action Sample
     * Gets competitive pricing and related information for a product identified by
     * the MarketplaceId and ASIN.
     *
     * @param FBAInboundServiceMWS_Interface $service instance of FBAInboundServiceMWS_Interface
     * @param mixed $request FBAInboundServiceMWS_Model_ListInboundShipmentItems or array of parameters
     */
    
    private function invokeListInboundShipmentItems(FBAInboundServiceMWS_Interface $service, $request)
    {
        try {
            $response = $service->ListInboundShipmentItems($request);
            $dom = new DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            $res = $dom->saveXML();
            $xml =simplexml_load_string($res);
            $xmljson= json_encode($xml);
            $xml=json_decode($xmljson, true);
            return $xml['ListInboundShipmentItemsResult'];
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
