<?php
/**
 * Keep the coin the customer picked at checkout (additional_data.coin) on the payment.
 */
namespace PayGate\CryptoPayment\Observer;

use Magento\Framework\Event\Observer;
use Magento\Payment\Observer\AbstractDataAssignObserver;
use Magento\Quote\Api\Data\PaymentInterface;

class AssignCoin extends AbstractDataAssignObserver
{
    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        $data = $this->readDataArgument($observer);
        $additional = $data->getData(PaymentInterface::KEY_ADDITIONAL_DATA);

        if (!is_array($additional)) {
            return;
        }

        $coin = isset($additional['coin']) && is_string($additional['coin']) ? strtolower(trim($additional['coin'])) : '';
        $this->readPaymentModelArgument($observer)->setAdditionalInformation('paygate_coin', substr($coin, 0, 80));
    }
}
