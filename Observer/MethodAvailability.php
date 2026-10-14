<?php
/**
 * Hide a crypto payment method until it can work: at least one enabled coin with a payout wallet
 * (individual coins), or at least one payout wallet (Multicoin).
 */
namespace PayGate\CryptoPayment\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use PayGate\CryptoPayment\Model\Config;

class MethodAvailability implements ObserverInterface
{
    /**
     * @var Config
     */
    private $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        $method = $observer->getEvent()->getData('method_instance');
        $result = $observer->getEvent()->getData('result');

        if (!$method || !$result || !Config::isOwnMethod($method->getCode()) || !$result->getData('is_available')) {
            return;
        }

        $quote = $observer->getEvent()->getData('quote');
        $storeId = $quote ? (int) $quote->getStoreId() : null;

        $available = $method->getCode() === Config::METHOD_COIN
            ? (bool) $this->config->getEnabledCoins($storeId)
            : (bool) $this->config->getMultiWallets($storeId);

        if (!$available) {
            $result->setData('is_available', false);
        }
    }
}
