<?php
namespace PayGate\CryptoPayment\Model\Config\Backend;

use PayGate\CryptoPayment\Model\Config;

class ApiDomain extends Domain
{
    /**
     * @param string $host
     * @return string
     */
    protected function checkHost($host)
    {
        return Config::apiHost($host);
    }

    /**
     * @return \Magento\Framework\Phrase
     */
    protected function errorMessage()
    {
        return __('API Domain: enter your free dedicated API endpoint, for example api-yourshop-1a2b3c4d5e6f7a8b9c0d1e2f.paygate.to, or your own API domain. The shared api.paygate.to is no longer accepted.');
    }
}
