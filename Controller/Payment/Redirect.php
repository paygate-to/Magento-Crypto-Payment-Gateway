<?php
/**
 * Right after "Place Order" with Multicoin: send the customer to the hosted crypto checkout page.
 */
namespace PayGate\CryptoPayment\Controller\Payment;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect as RedirectResult;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use PayGate\CryptoPayment\Model\Config;
use PayGate\CryptoPayment\Model\PaymentRecord;
use PayGate\CryptoPayment\Model\PaymentView;

class Redirect implements HttpGetActionInterface
{
    /**
     * @var CheckoutSession
     */
    private $checkoutSession;

    /**
     * @var RedirectFactory
     */
    private $redirectFactory;

    /**
     * @var ManagerInterface
     */
    private $messageManager;

    /**
     * @var PaymentRecord
     */
    private $records;

    /**
     * @var PaymentView
     */
    private $view;

    public function __construct(
        CheckoutSession $checkoutSession,
        RedirectFactory $redirectFactory,
        ManagerInterface $messageManager,
        PaymentRecord $records,
        PaymentView $view
    ) {
        $this->checkoutSession = $checkoutSession;
        $this->redirectFactory = $redirectFactory;
        $this->messageManager = $messageManager;
        $this->records = $records;
        $this->view = $view;
    }

    /**
     * @return RedirectResult
     */
    public function execute()
    {
        $result = $this->redirectFactory->create();
        $order = $this->checkoutSession->getLastRealOrder();
        $payment = $order && $order->getId() ? $order->getPayment() : null;

        if (!$payment || !Config::isOwnMethod($payment->getMethod())) {
            $this->messageManager->addErrorMessage(__('We could not find a crypto payment waiting for this order. Please contact us if you already paid.'));

            return $result->setPath('checkout/cart');
        }

        $record = $this->records->getByIncrementId((string) $order->getIncrementId(), (int) $order->getStoreId());
        $hosted = $record ? $this->view->hostedUrl($record) : '';

        // Individual coin, or already paid: the order confirmation page shows the details.
        return $hosted !== '' ? $result->setUrl($hosted) : $result->setPath('checkout/onepage/success');
    }
}
