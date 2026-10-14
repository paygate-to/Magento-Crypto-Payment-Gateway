<?php
/**
 * Payment page of an order: QR code, amount and address (individual coin) or the link to the hosted
 * checkout page (Multicoin), with the live status. Opened from the order e-mail or the order
 * confirmation page; works for guests and needs the order's payment key.
 */
namespace PayGate\CryptoPayment\Controller\Payment;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use PayGate\CryptoPayment\Model\PaymentRecord;

class View implements HttpGetActionInterface
{
    /**
     * @var RequestInterface
     */
    private $request;

    /**
     * @var PageFactory
     */
    private $pageFactory;

    /**
     * @var ForwardFactory
     */
    private $forwardFactory;

    /**
     * @var PaymentRecord
     */
    private $records;

    public function __construct(RequestInterface $request, PageFactory $pageFactory, ForwardFactory $forwardFactory, PaymentRecord $records)
    {
        $this->request = $request;
        $this->pageFactory = $pageFactory;
        $this->forwardFactory = $forwardFactory;
        $this->records = $records;
    }

    /**
     * @return Page|\Magento\Framework\Controller\Result\Forward
     */
    public function execute()
    {
        $order = (string) $this->request->getParam('order');
        $key = (string) $this->request->getParam('key');
        $record = preg_match('/^[\x21-\x7E]{1,50}$/', $order) ? $this->records->findBySecret($order, 'status_key', $key) : [];

        if (!$record) {
            return $this->forwardFactory->create()->forward('noroute');
        }

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set(__('Order # %1: crypto payment', $record['increment_id']));
        $page->getConfig()->setRobots('NOINDEX,NOFOLLOW');

        $block = $page->getLayout()->getBlock('paygate.crypto.payment.box');

        if ($block) {
            $block->setData('record', $record);
        }

        return $page;
    }
}
