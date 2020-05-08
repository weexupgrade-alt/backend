<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/3/5
 * Time: 下午8:58
 */

class ListOrders
{
    protected $serviceUrl;
    
    public function __construct()
    {
        $this->serviceUrl = "https://mws.amazonservices.com/Orders/2013-09-01";
    }
    
    public function listOrders()
    {
        require_once(base_path('app/Services/Mws/.config.inc.php'));
        
        $config = array(
            'ServiceURL' => $this->serviceUrl,
            'ProxyHost' => null,
            'ProxyPort' => -1,
            'ProxyUsername' => null,
            'ProxyPassword' => null,
            'MaxErrorRetry' => 3,
        );
        require_once(dirname(__FILE__) . '/Client.php');
        $service = new MarketplaceWebServiceOrders_Client(
            AWS_ACCESS_KEY_ID,
            AWS_SECRET_ACCESS_KEY,
            APPLICATION_NAME,
            APPLICATION_VERSION,
            $config
        );
        
        require_once(dirname(__FILE__) . '/Model/ListOrdersRequest.php');
    
        $request = new MarketplaceWebServiceOrders_Model_ListOrdersRequest();
        $request->setSellerId(MERCHANT_ID);
        $request->setCreatedAfter(date('c', strtotime('2018-02-27 00:00:00')));
     
        $request->setMarketplaceId(MARKETPLACE_ID);
    
        // object or array of parameters
        return $this->invokeListOrders($service, $request);
    }
    
    public function invokeListOrders(MarketplaceWebServiceOrders_Interface $service, $request)
    {
        try {
            $response = $service->ListOrders($request);
            
            $dom = new DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            $res =  $dom->saveXML();
            $xml =simplexml_load_string($res);
            $xmljson= json_encode($xml);
            $xml=json_decode($xmljson, true);
            return $xml;
            //        echo $dom->saveXML();
            //        echo("ResponseHeaderMetadata: " . $response->getResponseHeaderMetadata() . "\n");
        } catch (MarketplaceWebServiceOrders_Exception $ex) {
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
