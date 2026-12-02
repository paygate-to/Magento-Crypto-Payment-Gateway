<?php
namespace PayGate\CryptoPayment\Model\Config\Backend;

use PayGate\CryptoPayment\Model\Config;

class CheckoutDomain extends Domain
{
    /**
     * @param string $host
     * @return string
     */
    protected function checkHost($host)
    {
        return Config::checkoutHost($host);
    }

    /**
     * @return \Magento\Framework\Phrase
     */
    protected function errorMessage()
    {
        return __('Custom Domain: enter your own checkout domain, for example checkout.yourdomain.com. PayGate addresses such as checkout.paygate.to are no longer accepted.');
    }
}
