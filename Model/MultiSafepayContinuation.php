<?php
declare(strict_types=1);

namespace KramKit\CheckoutMultiSafepay\Model;

use Exception;
use KramKit\Checkout\Api\CartEligibilityInterface;
use KramKit\Checkout\Api\PaymentContinuationInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Math\Random;
use Magento\Framework\Module\Manager;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;
use MultiSafepay\ConnectCore\Config\Config;
use MultiSafepay\ConnectCore\Observer\Gateway\RedirectTokenDataAssignObserver;

class MultiSafepayContinuation implements PaymentContinuationInterface, CartEligibilityInterface
{
    private const IDEAL = 'multisafepay_ideal';
    private const REDIRECT = 'redirect';

    private const LABELS = [
        'multisafepay' => 'MultiSafepay payment page',
        'multisafepay_alipayplus' => 'MultiSafepay Alipay+',
        'multisafepay_amazonpay' => 'MultiSafepay Amazon Pay',
        'multisafepay_amex' => 'MultiSafepay American Express',
        'multisafepay_bancontact' => 'MultiSafepay Bancontact',
        'multisafepay_banktransfer' => 'MultiSafepay bank transfer',
        'multisafepay_belfius' => 'MultiSafepay Belfius',
        'multisafepay_billink' => 'MultiSafepay Billink',
        'multisafepay_bizum' => 'MultiSafepay Bizum',
        'multisafepay_bnplinstm' => 'MultiSafepay Pay After Delivery Installments',
        'multisafepay_bnplmf' => 'MultiSafepay Pay After Delivery',
        'multisafepay_cbc' => 'MultiSafepay CBC',
        'multisafepay_creditcard' => 'MultiSafepay card payment',
        'multisafepay_directdebit' => 'MultiSafepay Direct Debit',
        'multisafepay_dotpay' => 'MultiSafepay Dotpay',
        'multisafepay_einvoicing' => 'MultiSafepay E-invoicing',
        'multisafepay_eps' => 'MultiSafepay EPS',
        self::IDEAL => 'MultiSafepay iDEAL | Wero',
        'multisafepay_idealqr' => 'MultiSafepay iDEAL QR',
        'multisafepay_in3' => 'MultiSafepay in3',
        'multisafepay_in3b2b' => 'MultiSafepay in3 Business',
        'multisafepay_kbc' => 'MultiSafepay KBC',
        'multisafepay_klarna' => 'MultiSafepay Klarna',
        'multisafepay_maestro' => 'MultiSafepay Maestro',
        'multisafepay_mastercard' => 'MultiSafepay Mastercard',
        'multisafepay_mbway' => 'MultiSafepay MB WAY',
        'multisafepay_multibanco' => 'MultiSafepay Multibanco',
        'multisafepay_payafter' => 'MultiSafepay Pay After Delivery (legacy)',
        'multisafepay_paypal' => 'MultiSafepay PayPal',
        'multisafepay_paysafecard' => 'MultiSafepay Paysafecard',
        'multisafepay_afterpay' => 'MultiSafepay Riverty',
        'multisafepay_trustly' => 'MultiSafepay Trustly',
        'multisafepay_trustpay' => 'MultiSafepay TrustPay',
        'multisafepay_visa' => 'MultiSafepay Visa',
        'multisafepay_wechatpay' => 'MultiSafepay WeChat Pay',
        'multisafepay_babygiftcard' => 'MultiSafepay Baby Giftcard',
        'multisafepay_beautyandwellness' => 'MultiSafepay Beauty and Wellness',
        'multisafepay_boekenbon' => 'MultiSafepay Boekenbon',
        'multisafepay_edenred' => 'MultiSafepay Edenred',
        'multisafepay_fashioncheque' => 'MultiSafepay Fashioncheque',
        'multisafepay_fashiongiftcard' => 'MultiSafepay Fashion Gift Card',
        'multisafepay_fietsenbon' => 'MultiSafepay Fietsenbon',
        'multisafepay_gezondheidsbon' => 'MultiSafepay Gezondheidsbon',
        'multisafepay_givacard' => 'MultiSafepay Givacard',
        'multisafepay_good4fun' => 'MultiSafepay Good4fun Giftcard',
        'multisafepay_goodcard' => 'MultiSafepay Goodcard',
        'multisafepay_nationaletuinbon' => 'MultiSafepay Nationale Tuinbon',
        'multisafepay_parfumcadeaukaart' => 'MultiSafepay Parfum Cadeaukaart',
        'multisafepay_podiumcadeaukaart' => 'MultiSafepay Podium Cadeaukaart',
        'multisafepay_sportenfit' => 'MultiSafepay Sport & Fit',
        'multisafepay_vvvcadeaubon' => 'MultiSafepay VVV Cadeaubon',
        'multisafepay_vvvcadeaukaart' => 'MultiSafepay VVV Cadeaukaart',
        'multisafepay_webshopgiftcard' => 'MultiSafepay Webshop Giftcard',
        'multisafepay_wellnessgiftcard' => 'MultiSafepay Wellness Giftcard',
        'multisafepay_wijncadeau' => 'MultiSafepay Wijn Cadeau',
        'multisafepay_winkelcheque' => 'MultiSafepay Winkel Cheque',
        'multisafepay_yourgift' => 'MultiSafepay YourGift',
    ];

    private const CARD_METHODS = [
        'multisafepay_amex',
        'multisafepay_creditcard',
        'multisafepay_maestro',
        'multisafepay_mastercard',
        'multisafepay_visa',
    ];

    private const COMPONENT_METHODS = [
        'multisafepay_billink',
        'multisafepay_bnplinstm',
        'multisafepay_bnplmf',
        'multisafepay_in3b2b',
    ];

    public function __construct(
        private readonly Manager $modules,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Config $multiSafepayConfig,
        private readonly Random $random
    ) {
    }

    public function labels(): array
    {
        return array_map(static fn (string $label): string => (string)__($label), self::LABELS);
    }

    public function available(string $code, int $storeId): bool
    {
        if ($storeId <= 0 || !isset(self::LABELS[$code])
            || !$this->modules->isEnabled('MultiSafepay_ConnectCore')
            || !$this->modules->isEnabled('MultiSafepay_ConnectFrontend')) {
            return false;
        }

        $path = "payment/$code/";
        if (!$this->scopeConfig->isSetFlag($path . 'active', ScopeInterface::SCOPE_STORE, $storeId)
            || $this->scopeConfig->isSetFlag($path . 'vault_enabled', ScopeInterface::SCOPE_STORE, $storeId)
            || !$this->isHosted($code, $path, $storeId)) {
            return false;
        }

        try {
            return trim($this->multiSafepayConfig->getApiKey($storeId)) !== '';
        } catch (Exception) {
            return false;
        }
    }

    public function supports(Quote $quote, string $code): bool
    {
        if (!isset(self::LABELS[$code])) {
            return false;
        }
        $data = $quote->getPayment()->getAdditionalInformation();
        $type = $data['transaction_type'] ?? self::REDIRECT;

        return $type === self::REDIRECT
            && empty($data['payload'])
            && empty($data['issuer_id'])
            && empty($data['tokenize'])
            && empty($data['multisafepay_fastcheckout']);
    }

    public function prepare(Quote $quote, string $code): array
    {
        if ((int)$quote->getId() <= 0 || !$quote->getIsActive() || $quote->getPayment()->getMethod() !== $code
            || !$this->supports($quote, $code) || !$this->available($code, (int)$quote->getStoreId())) {
            throw new LocalizedException(__('This payment method is no longer available.'));
        }

        try {
            // MultiSafepay stores the redirect reference in a 32-character column.
            $token = $this->random->getRandomString(32, '0123456789abcdef');
        } catch (Exception) {
            throw new LocalizedException(__('We could not start your MultiSafepay payment. Please try again.'));
        }
        if (!preg_match('/^[0-9a-f]{32}$/D', $token)) {
            throw new LocalizedException(__('We could not start your MultiSafepay payment. Please try again.'));
        }

        return [
            'route' => 'multisafepay_connect/connect/redirect',
            'params' => ['token' => $token],
            'additional_data' => [RedirectTokenDataAssignObserver::REDIRECT_TOKEN_PARAM_NAME => $token],
        ];
    }

    private function isHosted(string $code, string $path, int $storeId): bool
    {
        $transactionType = (string)$this->scopeConfig->getValue(
            $path . 'transaction_type',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        $paymentType = (string)$this->scopeConfig->getValue(
            $path . 'payment_type',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($paymentType !== '' && $paymentType !== self::REDIRECT) {
            return false;
        }
        if ($code === self::IDEAL) {
            return in_array($transactionType, ['direct', self::REDIRECT], true)
                && $this->scopeConfig->isSetFlag($path . 'show_payment_page', ScopeInterface::SCOPE_STORE, $storeId);
        }
        if (in_array($code, self::CARD_METHODS, true)) {
            return $paymentType === self::REDIRECT && in_array($transactionType, ['', self::REDIRECT], true);
        }
        if (in_array($code, self::COMPONENT_METHODS, true) && $paymentType !== self::REDIRECT) {
            return false;
        }

        return $transactionType === self::REDIRECT;
    }
}
