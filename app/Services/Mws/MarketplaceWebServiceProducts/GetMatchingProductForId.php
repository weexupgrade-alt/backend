<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/22
 * Time: 下午12:02
 */

class GetMatchingProductForId
{
    protected $serviceUrl;
    
    public function __construct()
    {
        $this->serviceUrl = "https://mws.amazonservices.com/Products/2011-10-01";
    }
    
    public function getMatchingProductForId($type, $sku)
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
    
        $service = new MarketplaceWebServiceProducts_Client(
            AWS_ACCESS_KEY_ID,
            AWS_SECRET_ACCESS_KEY,
            APPLICATION_NAME,
            APPLICATION_VERSION,
            $config
        );
    
        /************************************************************************
         * Uncomment to try out Mock Service that simulates MarketplaceWebServiceProducts
         * responses without calling MarketplaceWebServiceProducts service.
         *
         * Responses are loaded from local XML files. You can tweak XML files to
         * experiment with various outputs during development
         *
         * XML files available under MarketplaceWebServiceProducts/Mock tree
         *
         ***********************************************************************/
        // $service = new MarketplaceWebServiceProducts_Mock();
    
        /************************************************************************
         * Setup request parameters and uncomment invoke to try out
         * sample for Get Matching Product For Id Action
         ***********************************************************************/
        // @TODO: set request. Action can be passed as MarketplaceWebServiceProducts_Model_GetMatchingProductForId
        require_once(dirname(__FILE__) . '/Model/GetMatchingProductForIdRequest.php');
    
        $request = new MarketplaceWebServiceProducts_Model_GetMatchingProductForIdRequest();
        $request->setSellerId(MERCHANT_ID);
        // object or array of parameters
        $request->setMarketplaceId(MARKETPLACE_ID);
        $request->setIdType($type);
    
        require_once(dirname(__FILE__) . '/Model/IdListType.php');
    
        $idListType = new MarketplaceWebServiceProducts_Model_IdListType();
        $idListType->setId([$sku]);
        
        $request->setIdList($idListType);
        return $this->invokeGetMatchingProductForId($service, $request);
    }
    
    
    private function invokeGetMatchingProductForId(MarketplaceWebServiceProducts_Interface $service, $request)
    {
        try {
            $response = $service->GetMatchingProductForId($request);
        
            $dom = new DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            $res =  $dom->saveXML();
            $xml =simplexml_load_string($res);
            $xmljson= json_encode($xml);
            $xml=json_decode($xmljson, true);
    
            return $xml['GetMatchingProductForIdResult'];
        } catch (MarketplaceWebServiceProducts_Exception $ex) {
            throw new Exception($ex->getMessage());
        }
    }
}
