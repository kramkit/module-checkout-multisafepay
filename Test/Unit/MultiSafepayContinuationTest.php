<?php
declare(strict_types=1);

namespace KramKit\CheckoutMultiSafepay\Test\Unit;

use KramKit\Checkout\Model\HostedMethods;
use KramKit\CheckoutMultiSafepay\Model\MultiSafepayContinuation;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Math\Random;
use Magento\Framework\Module\Manager;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Payment;
use Magento\Store\Model\ScopeInterface;
use MultiSafepay\ConnectCore\Config\Config;
use MultiSafepay\ConnectCore\Observer\Gateway\RedirectTokenDataAssignObserver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class MultiSafepayContinuationTest extends TestCase
{
    #[DataProvider('storeConfigurations')]
    public function testEligibilityRequiresHostedStoreConfiguration(
        string $code,
        array $configuration,
        bool $expected
    ): void {
        $provider = $this->provider($code, $configuration);
        self::assertSame($expected, $provider->available($code, 7));
    }

    public static function storeConfigurations(): iterable
    {
        yield 'default redirect' => ['multisafepay', ['transaction_type' => 'redirect'], true];
        yield 'inactive' => ['multisafepay', ['active' => '0', 'transaction_type' => 'redirect'], false];
        yield 'missing type' => ['multisafepay', [], false];
        yield 'direct PayPal' => ['multisafepay_paypal', ['transaction_type' => 'direct'], false];
        yield 'hosted PayPal' => ['multisafepay_paypal', ['transaction_type' => 'redirect'], true];
        yield 'hosted iDEAL' => ['multisafepay_ideal', [
            'transaction_type' => 'direct', 'show_payment_page' => '1',
        ], true];
        yield 'direct iDEAL' => ['multisafepay_ideal', ['transaction_type' => 'direct'], false];
        yield 'unknown iDEAL transaction type' => ['multisafepay_ideal', [
            'transaction_type' => 'unexpected', 'show_payment_page' => '1',
        ], false];
        yield 'native card redirect fallback' => ['multisafepay_creditcard', ['payment_type' => 'redirect'], true];
        yield 'card component' => ['multisafepay_creditcard', ['payment_type' => 'payment_component'], false];
        yield 'card vault' => ['multisafepay_creditcard', [
            'payment_type' => 'redirect', 'vault_enabled' => '1',
        ], false];
        yield 'conflicting card configuration' => ['multisafepay_visa', [
            'payment_type' => 'redirect', 'transaction_type' => 'direct',
        ], false];
        yield 'hosted Billink' => ['multisafepay_billink', [
            'transaction_type' => 'redirect', 'payment_type' => 'redirect',
        ], true];
        yield 'Billink component' => ['multisafepay_billink', [
            'transaction_type' => 'redirect', 'payment_type' => 'payment_component',
        ], false];
        yield 'Billink without payment type' => ['multisafepay_billink', ['transaction_type' => 'redirect'], false];
        yield 'gift card' => ['multisafepay_edenred', ['transaction_type' => 'redirect'], true];
        yield 'wallet remains excluded' => ['multisafepay_googlepay', ['transaction_type' => 'redirect'], false];
        yield 'issuer selector remains excluded' => ['multisafepay_mybank', ['transaction_type' => 'redirect'], false];
        yield 'unreviewed gateway' => ['multisafepay_genericgateway', ['transaction_type' => 'redirect'], false];
    }

    public function testMissingModuleOrCredentialsClosesEligibility(): void
    {
        foreach (['MultiSafepay_ConnectCore', 'MultiSafepay_ConnectFrontend'] as $module) {
            $modules = $this->createStub(Manager::class);
            $modules->method('isEnabled')->willReturnCallback(static fn (string $name): bool => $name !== $module);
            $provider = $this->provider('multisafepay', ['transaction_type' => 'redirect'], modules: $modules);
            self::assertFalse($provider->available('multisafepay', 7));
        }

        $credentials = $this->createMock(Config::class);
        $credentials->expects(self::exactly(2))->method('getApiKey')->with(7)->willReturnCallback(
            static function () {
                static $reads = 0;
                if ($reads++ === 0) {
                    return ' ';
                }
                throw new RuntimeException('Invalid fixture configuration');
            }
        );
        $provider = $this->provider('multisafepay', ['transaction_type' => 'redirect'], credentials: $credentials);
        self::assertFalse($provider->available('multisafepay', 7));
        self::assertFalse($provider->available('multisafepay', 7));
        self::assertFalse($provider->available('multisafepay', 0));
    }

    public function testHostedRedirectCarriesTheReferenceAcceptedByTheOfficialMagentoObserver(): void
    {
        $provider = $this->provider('multisafepay', ['transaction_type' => 'redirect']);
        $registry = new HostedMethods(continuations: [$provider]);
        $quote = $this->quote();
        $next = $registry->prepare($quote, 'multisafepay');

        self::assertSame('multisafepay_connect/connect/redirect', $next['route']);
        $token = $next['params']['token'];
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $token);
        self::assertSame(['token' => $token], $next['params']);
        self::assertSame(['redirect_token' => $token], $next['additional_data']);
        self::assertNotSame($token, $registry->prepare($quote, 'multisafepay')['params']['token']);

        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn('multisafepay');
        $payment->expects(self::once())->method('setAdditionalInformation')->with('multisafepay_redirect_token', $token);
        (new RedirectTokenDataAssignObserver())->execute(new Observer(['event' => new Event([
            'data' => new DataObject([PaymentInterface::KEY_ADDITIONAL_DATA => $next['additional_data']]),
            'payment_model' => $payment,
        ])]));
    }

    public function testRejectsStaleNativePaymentData(): void
    {
        $provider = $this->provider('multisafepay', ['transaction_type' => 'redirect']);
        $registry = new HostedMethods(continuations: [$provider]);
        foreach ([
            ['transaction_type' => 'direct'],
            ['payload' => 'stale-component-data'],
            ['issuer_id' => 'stale-issuer'],
            ['tokenize' => true],
            ['multisafepay_fastcheckout' => true],
        ] as $additionalInformation) {
            self::assertFalse($registry->eligible($this->quote($additionalInformation), 'multisafepay'));
        }
    }

    public function testRejectsAnInactiveQuoteBeforeGeneratingAReference(): void
    {
        $random = $this->createMock(Random::class);
        $random->expects(self::never())->method('getRandomString');
        $provider = $this->provider('multisafepay', ['transaction_type' => 'redirect'], random: $random);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('This payment method is no longer available.');
        $provider->prepare($this->quote(active: false), 'multisafepay');
    }

    public function testRandomFailureDoesNotExposeInternalDetails(): void
    {
        $random = $this->createStub(Random::class);
        $random->method('getRandomString')->willThrowException(new RuntimeException('Entropy source failed'));
        $provider = $this->provider('multisafepay', ['transaction_type' => 'redirect'], random: $random);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('We could not start your MultiSafepay payment. Please try again.');
        $provider->prepare($this->quote(), 'multisafepay');
    }

    private function provider(
        string $code,
        array $settings,
        ?Manager $modules = null,
        ?Config $credentials = null,
        ?Random $random = null
    ): MultiSafepayContinuation {
        $config = $this->createStub(ScopeConfigInterface::class);
        $settings += ['active' => '1'];
        $get = static function (string $path, string $scope, int $storeId) use ($code, $settings): mixed {
            self::assertSame(ScopeInterface::SCOPE_STORE, $scope);
            self::assertSame(7, $storeId);
            $prefix = "payment/$code/";
            self::assertStringStartsWith($prefix, $path);
            return $settings[substr($path, strlen($prefix))] ?? null;
        };
        $config->method('getValue')->willReturnCallback($get);
        $config->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scope, int $storeId): bool => (bool)$get($path, $scope, $storeId)
        );
        if ($modules === null) {
            $modules = $this->createStub(Manager::class);
            $modules->method('isEnabled')->willReturn(true);
        }
        if ($credentials === null) {
            $credentials = $this->createStub(Config::class);
            $credentials->method('getApiKey')->willReturnCallback(static function (int $storeId): string {
                self::assertSame(7, $storeId);
                return 'fixture-key';
            });
        }
        return new MultiSafepayContinuation($modules, $config, $credentials, $random ?? new Random());
    }

    private function quote(array $additionalInformation = [], bool $active = true): Quote
    {
        $payment = $this->createStub(Payment::class);
        $payment->method('getMethod')->willReturn('multisafepay');
        $payment->method('getAdditionalInformation')->willReturn($additionalInformation);
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(42);
        $quote->method('getStoreId')->willReturn(7);
        $quote->method('getIsActive')->willReturn($active);
        $quote->method('getPayment')->willReturn($payment);
        return $quote;
    }
}
