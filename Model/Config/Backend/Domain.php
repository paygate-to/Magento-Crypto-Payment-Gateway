<?php
/**
 * Domain setting: saved as a bare host name (scheme and path removed). Required for payments: empty
 * is saved as empty (the payment methods then show "not set up yet"), and PayGate's shared addresses
 * are refused because they no longer accept store payments.
 */
namespace PayGate\CryptoPayment\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;
use PayGate\CryptoPayment\Model\Config;

abstract class Domain extends Value
{
    /**
     * @param string $host normalised host
     * @return string the host when it can be used, '' otherwise
     */
    abstract protected function checkHost($host);

    /**
     * @return \Magento\Framework\Phrase
     */
    abstract protected function errorMessage();

    /**
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $value = trim((string) $this->getValue());

        if ($value === '') {
            $this->setValue('');

            return parent::beforeSave();
        }

        $host = $this->checkHost(Config::normaliseHost($value, ''));

        if ($host === '') {
            throw new LocalizedException($this->errorMessage());
        }

        $this->setValue($host);

        return parent::beforeSave();
    }
}
