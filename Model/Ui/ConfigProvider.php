<?php
/**
 * Config provider model
 */
namespace Tabby\Checkout\Model\Ui;

use Magento\Catalog\Helper\Image;
use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Locale\Resolver;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Asset\Repository;
use Magento\Payment\Gateway\ConfigInterface as PaymentMethodConfig;
use Tabby\Checkout\Api\MerchantCodeProviderInterface;
use Tabby\Checkout\Gateway\ConfigInterface;
use Tabby\Checkout\Gateway\Helper\Domain as DomainHelper;
use Tabby\Checkout\Gateway\Helper\Currency as CurrencyHelper;

/**
 * Config Provider for checkout front-end
 */
class ConfigProvider implements ConfigProviderInterface
{

    public const CODE = 'tabby_checkout';

    public function __construct(
        private readonly ConfigInterface $moduleConfig,
        private readonly MerchantCodeProviderInterface $merchantCodeProvider,
        private readonly PaymentMethodConfig $methodConfig,
        private readonly Session $checkoutSession,
        private readonly Repository $assetRepo,
        private readonly RequestInterface $request,
        private readonly Resolver $resolver,
        private readonly UrlInterface $urlInterface,
        private readonly CurrencyHelper $currencyHelper,
        private readonly DomainHelper $domainHelper
    ) {
    }

    /**
     * Retrieve assoc array of checkout configuration
     *
     * @return array
     */
    public function getConfig()
    {
        // bypass config for promotions only mode
        if ($this->moduleConfig->getValue('plugin_mode') == '1') {
            return [];
        }

        return [
            'payment' => [
                self::CODE => [
                    'config' => $this->getTabbyConfig(),
                    'defaultRedirectUrl' => $this->urlInterface
                        ->getUrl('tabby/redirect'),
                    'merchantCode' => $this->merchantCodeProvider->getMerchantCodeForCart($this->checkoutSession->getQuote()),
                    'lang' => $this->resolver->getLocale(),
                    'methods' => $this->_getMethodsAdditionalInfo(),
                    'tabbyCheckoutDomain' => $this->domainHelper->getTabbyCheckoutDomain(
                        $this->currencyHelper->getTabbyCurrencyForQuote($this->checkoutSession->getQuote())
                    ),
                ],
            ],
        ];
    }

    /**
     * Provides additional configuration for payment methods
     *
     * @return array
     */
    private function _getMethodsAdditionalInfo()
    {
        $result = [];
        foreach (\Tabby\Checkout\Gateway\Helper\Data::ALLOWED_SERVICES as $method => $title) {
            $this->methodConfig->setMethodCode($method);
            $description_type = (int)$this->methodConfig->getValue('description_type');
            if ($description_type == 0) {
                $description_type = 1;
            }
            $inherit_bg = (bool)$this->methodConfig->getValue('inherit_bg');
            $result[$method] = [
                'description_type'  => $description_type,
                'inherit_bg'        => $inherit_bg,
                'card_direction'    => $description_type == 1 ? 'narrow' : 'wide',
            ];
        }
        return $result;
    }

    /**
     * Provides Tabby Config for frontend
     *
     * @return array
     */
    private function getTabbyConfig()
    {
        $params = ['_secure' => $this->request->isSecure()];

        $config = [
            'apiKey'            => $this->moduleConfig->getValue(\Tabby\Checkout\Gateway\Helper\Data::KEY_PUBLIC_KEY),
            'hideMethods'       => (bool)$this->moduleConfig->getValue('hide_methods'),
            'local_currency'    => (bool)$this->moduleConfig->getValue('local_currency'),
            'checkout_remove_tax' => (bool)$this->moduleConfig->getValue('checkout_remove_tax'),
            'showLogo'          => (bool)$this->moduleConfig->getValue('show_logo'),
            'paymentLogoSrc'    => $this->assetRepo->getUrlWithParams(
                'Tabby_Checkout::images/logo_' . $this->moduleConfig->getValue('logo_color') . '.png',
                $params
            ),
            'paymentInfoSrc'    => $this->assetRepo->getUrlWithParams('Tabby_Checkout::images/info.png', $params),
            'paymentInfoHref'   => $this->assetRepo->getUrlWithParams(
                'Tabby_Checkout::template/payment/info.html',
                $params
            ),
            'useRedirect'       => 1,
        ];

        return $config;
    }
}
