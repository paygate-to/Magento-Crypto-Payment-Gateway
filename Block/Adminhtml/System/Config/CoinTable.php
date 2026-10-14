<?php
/**
 * "Accepted Coins" table on the payment settings page: the live PayGate coin list with an
 * enable box and a payout wallet field per coin.
 */
namespace PayGate\CryptoPayment\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use PayGate\CryptoPayment\Model\Api;
use PayGate\CryptoPayment\Model\Config;

class CoinTable extends Field
{
    /**
     * @var string
     */
    protected $_template = 'PayGate_CryptoPayment::system/config/coin_table.phtml';

    /**
     * @var Api
     */
    private $api;

    /**
     * @var Config
     */
    private $paygateConfig;

    /**
     * @var AbstractElement|null
     */
    private $element;

    /**
     * @var bool
     */
    private $listError = false;

    public function __construct(Context $context, Api $api, Config $paygateConfig, array $data = [])
    {
        $this->api = $api;
        $this->paygateConfig = $paygateConfig;
        parent::__construct($context, $data);
    }

    /**
     * The table spans the value, scope and comment columns so the wallet fields have room.
     * No "Use Default" checkbox: the table is saved as a whole.
     *
     * @param AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element)
    {
        $this->element = $element;
        $html = '<td class="label"><label for="' . $this->escapeHtmlAttr($element->getHtmlId()) . '"><span>'
            . $this->escapeHtml($element->getLabel()) . '</span></label></td>'
            . '<td class="value" colspan="3">' . $this->_toHtml() . '</td>';

        return $this->_decorateRowHtml($element, $html);
    }

    /**
     * Form field name prefix for the table inputs.
     *
     * @return string
     */
    public function getInputName()
    {
        return $this->element ? (string) $this->element->getName() : '';
    }

    /**
     * True when the live coin list could not be loaded.
     *
     * @return bool
     */
    public function hasListError()
    {
        return $this->listError;
    }

    /**
     * Rows: coins already set up first, then the rest of the live list.
     *
     * @return array[] id, label, logo, enabled, wallet
     */
    public function getRows()
    {
        $saved = json_decode($this->element ? (string) $this->element->getValue() : '', true);
        $saved = is_array($saved) ? $saved : [];
        $live = $this->api->getCoinMap($this->paygateConfig->getApiDomain(), false);
        $this->listError = !$live;

        $first = [];
        $rest = [];

        foreach ($live + $saved as $coinId => $coin) {
            $coinId = (string) $coinId;

            if (!Api::isCoinId($coinId) || !is_array($coin)) {
                continue;
            }

            $own = isset($saved[$coinId]) && is_array($saved[$coinId]) ? $saved[$coinId] : [];
            $row = [
                'id' => $coinId,
                'label' => Api::coinLabel($coin + ['label' => strtoupper($coinId)]),
                'logo' => isset($coin['logo']) && preg_match('#^https://[^\s"\'<>]+$#i', (string) $coin['logo']) ? (string) $coin['logo'] : '',
                'enabled' => !empty($own['enabled']),
                'wallet' => isset($own['wallet']) ? (string) $own['wallet'] : '',
            ];

            if ($row['enabled'] || $row['wallet'] !== '') {
                $first[] = $row;
            } else {
                $rest[] = $row;
            }
        }

        return array_merge($first, $rest);
    }
}
