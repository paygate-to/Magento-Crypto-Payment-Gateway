<?php
/**
 * Checkout data for the crypto payment methods: descriptions, the coins offered and the redirect
 * URL used after "Place Order".
 */
namespace PayGate\CryptoPayment\Model\Ui;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;
use PayGate\CryptoPayment\Model\Api;
use PayGate\CryptoPayment\Model\Config;

class ConfigProvider implements ConfigProviderInterface
{
    /**
     * @var Config
     */
    private $config;

    /**
     * @var UrlInterface
     */
    private $urlBuilder;

    public function __construct(Config $config, UrlInterface $urlBuilder)
    {
        $this->config = $config;
        $this->urlBuilder = $urlBuilder;
    }

    /**
     * @return array
     */
    public function getConfig()
    {
        $coins = [];

        foreach ($this->config->getEnabledCoins() as $coin) {
            $coins[] = [
                'id' => $coin['id'],
                'label' => Api::coinLabel($coin),
                'logo' => isset($coin['logo']) ? (string) $coin['logo'] : '',
            ];
        }

        return [
            'payment' => [
                Config::METHOD_COIN => [
                    'description' => $this->config->getMethodValue(Config::METHOD_COIN, 'description'),
                    'coins' => $coins,
                ],
                Config::METHOD_MULTI => [
                    'description' => $this->config->getMethodValue(Config::METHOD_MULTI, 'description'),
                    'redirectUrl' => $this->urlBuilder->getUrl('paygatecrypto/payment/redirect', ['_secure' => true]),
                ],
            ],
        ];
    }
}
