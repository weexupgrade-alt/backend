<?php echo '<?xml version="1.0" encoding="utf-8"?>' ?>
<envr:Envelope xmlns:auth="http://www.ups.com/schema/xpci/1.0/auth"
               xmlns:envr="http://schemas.xmlsoap.org/soap/envelope/"
               xmlns:xsd="http://www.w3.org/2001/XMLSchema"
               xmlns:upss="http://www.ups.com/XMLSchema/XOLTWS/UPSS/v1.0"
               xmlns:common="http://www.ups.com/XMLSchema/XOLTWS/Common/v1.0"
               xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
    <envr:Header>
        @yield('header')
    </envr:Header>
    <envr:Body>
        @yield('body')
    </envr:Body>
</envr:Envelope>