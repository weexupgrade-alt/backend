<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/10
 * Time: 上午10:52
 */
class ListInventorySupply
{
    protected $serviceUrl;
    
    public function __construct()
    {
        $this->serviceUrl = "https://mws.amazonservices.com/FulfillmentInventory/2010-10-01";
    }
    
    public function listInventorySupply()
    {
        require_once(__DIR__ . '/Samples/.config.inc.php');
       
        $config = array('ServiceURL' => $this->serviceUrl,
                        'ProxyHost' => null,
                        'ProxyPort' => -1,
                        'ProxyUsername' => null,
                        'ProxyPassword' => null,
                        'MaxErrorRetry' => 3,);
        require_once(dirname(__FILE__) . '/Client.php');
    
        $service =
            new FBAInventoryServiceMWS_Client(AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, $config, APPLICATION_NAME, APPLICATION_VERSION);
    
        require_once(dirname(__FILE__) . '/Model/ListInventorySupplyRequest.php');
        require_once(dirname(__FILE__) . '/Model/ResponseMetadata.php');
    
        $request = new FBAInventoryServiceMWS_Model_ListInventorySupplyRequest();
        $request->setSellerId(MERCHANT_ID);
    
        // object or array of parameters
        //iso 8601 日期
        $date = date('c', strtotime('2013-01-01'));
        $request->setQueryStartDateTime($date);
    
        $request->setResponseGroup('Detailed');
    
        return $this->invokeListInventorySupply($service, $request);
    }
    
    private function invokeListInventorySupply(FBAInventoryServiceMWS_Interface $service, $request)
    {
        try {
            $response = $service->ListInventorySupply($request);
           
            $dom = new \DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            $res =  $dom->saveXML();
            $xml =simplexml_load_string($res);
            $xmljson= json_encode($xml);
            $xml=json_decode($xmljson, true);
            
            return $xml['ListInventorySupplyResult'];
        } catch (FBAInventoryServiceMWS_Exception $ex) {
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
