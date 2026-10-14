<?php
/**
 * When a crypto order is cancelled (by you or automatically), its payment page stops showing the
 * QR code and address and tells the customer not to pay.
 */
namespace PayGate\CryptoPayment\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use PayGate\CryptoPayment\Model\Config;
use PayGate\CryptoPayment\Model\PaymentRecord;

class OrderCancelled implements ObserverInterface
{
    /**
     * @var PaymentRecord
     */
    private $records;

    public function __construct(PaymentRecord $records)
    {
        $this->records = $records;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        $order = $observer->getEvent()->getData('order');
        $payment = $order ? $order->getPayment() : null;

        if ($payment && Config::isOwnMethod($payment->getMethod())) {
            $this->records->setCancelled((string) $order->getIncrementId(), (int) $order->getStoreId());
        }
    }
}
