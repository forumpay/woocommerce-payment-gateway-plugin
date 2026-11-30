<?php

namespace ForumPay\PaymentGateway\WoocommercePlugin\Model\Payment;

use ForumPay\PaymentGateway\PHPClient\Http\Exception\ApiExceptionInterface;
use ForumPay\PaymentGateway\PHPClient\Response\RequestKycResponse;
use ForumPay\PaymentGateway\WoocommercePlugin\Exception\ForumPayException;
use ForumPay\PaymentGateway\WoocommercePlugin\ForumPayPaymentGateway;
use ForumPay\PaymentGateway\PHPClient\Response\GetTransactions\TransactionInvoice;
use ForumPay\PaymentGateway\PHPClient\PaymentGatewayApi;
use ForumPay\PaymentGateway\PHPClient\PaymentGatewayApiInterface;
use ForumPay\PaymentGateway\PHPClient\Response\MeResponse;
use ForumPay\PaymentGateway\PHPClient\Response\PingResponse;
use ForumPay\PaymentGateway\PHPClient\Response\CheckPaymentResponse;
use ForumPay\PaymentGateway\PHPClient\Response\GetCurrencyListResponse;
use ForumPay\PaymentGateway\PHPClient\Response\GetRateResponse;
use ForumPay\PaymentGateway\PHPClient\Response\GetWalletAppsResponse;
use ForumPay\PaymentGateway\PHPClient\Response\StartPaymentResponse;
use ForumPay\PaymentGateway\WoocommercePlugin\Model\Data\Payer\Payer;
use ForumPay\PaymentGateway\WoocommercePlugin\Model\UrlValidator;
use Psr\Log\LoggerInterface;

/**
 * ForumPay payment method model
 */
class ForumPay
{
    /**
     * @var PaymentGatewayApiInterface|null
     */
    private ?PaymentGatewayApiInterface $apiClient = null;

    /**
     * @var ForumPayPaymentGateway
     */
    private ForumPayPaymentGateway $gateway;

    /**
     * @var OrderManager
     */
    private OrderManager $orderManager;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $psrLogger;

    public function __construct(
        ForumPayPaymentGateway $gateway,
        OrderManager $orderManager,
        LoggerInterface $psrLogger
    ) {
        $this->gateway = $gateway;
        $this->orderManager = $orderManager;
        $this->psrLogger = $psrLogger;
    }

    /**
     * Get instance identifier
     *
     * @return string
     */
    public function getInstanceIdentifier(): string
    {
        return sprintf(
            '%s-%s-%s-%s',
            'forumpay-woocommerce',
            $this->gateway->getPluginVersion(),
            $this->gateway->getWordpressVersion(),
            $this->gateway->getWooCommerceVersion(),
        );
    }

    /**
     * Ping api to check configuration
     *
     * @param string $apiEnv
     * @param string $apiKey
     * @param string $apiSecret
     * @param string $apiUrlOverride
     * @param string $webhookUrl
     * @return PingResponse
     */
    public function ping(
        string $apiEnv,
        string $apiKey,
        string $apiSecret,
        string $apiUrlOverride,
        string $webhookUrl
    ): PingResponse
    {
        $apiUrlOverride = trim($apiUrlOverride);
        if ($apiUrlOverride !== '' && ($error = UrlValidator::apiUrlError($apiUrlOverride)) !== null) {
            throw new ForumPayException(
                $error,
                UrlValidator::INVALID_URL_ERROR_CODE
            );
        }

        $webhookUrl = trim($webhookUrl);
        if ($webhookUrl !== '' && ($error = UrlValidator::webhookUrlError($webhookUrl)) !== null) {
            throw new ForumPayException(
                $error,
                UrlValidator::INVALID_URL_ERROR_CODE
            );
        }

        $apiUrl = $apiUrlOverride !== '' ? $apiUrlOverride : trim($apiEnv);
        if (!UrlValidator::isAllowedApiUrl($apiUrl)) {
            throw new ForumPayException(
                __('Invalid API environment URL.', 'forumpay')
            );
        }

        $credentials = $this->gateway->resolveCredentials($apiEnv, $apiUrlOverride, $apiKey, $apiSecret);

        return $this->initApiClient(
            $apiUrl,
            $credentials['apiUser'],
            $credentials['apiSecret'],
        )->ping($webhookUrl);
    }

    /**
     * Fetch the authenticated API key profile, including permissions.
     *
     * @param string $apiEnv
     * @param string $apiKey
     * @param string $apiSecret
     * @param string $apiUrlOverride
     * @return MeResponse
     */
    public function getMe(
        string $apiEnv,
        string $apiKey,
        string $apiSecret,
        string $apiUrlOverride
    ): MeResponse
    {
        $apiUrl = trim(empty($apiUrlOverride) ? $apiEnv : $apiUrlOverride);
        if ($apiUrl === '') {
            throw new ForumPayException(
                __('Invalid API environment URL.', 'forumpay')
            );
        }

        $credentials = $this->gateway->resolveCredentials($apiEnv, $apiUrlOverride, $apiKey, $apiSecret);

        return $this->initApiClient(
            $apiUrl,
            $credentials['apiUser'],
            $credentials['apiSecret'],
        )->getMe();
    }

    /**
     * Return the list of all available currencies as defined on merchant account
     *
     * @param string $orderId
     * @return GetCurrencyListResponse
     * @throws \Exception
     */
    public function getCryptoCurrencyList(string $orderId): GetCurrencyListResponse
    {
        $currency = $this->orderManager->getOrderCurrency($orderId);

        if (empty($currency)) {
            throw new \Exception('Store currency could not be determined');
        }

        return $this->getApiClient()->getCurrencyList($currency);
    }

    /**
     * Get rate for a requested currency
     *
     * @param string $orderId
     * @param string $currency
     * @return GetRateResponse
     * @throws \Exception
     */
    public function getRate(string $orderId, string $currency): GetRateResponse
    {
        $order = $this->orderManager->getOrder($orderId);
        if (!$order) {
            throw new \Exception("Order is not active. Order is already created.");
        }

        return $this->getApiClient()->getRate(
            $this->gateway->getPosId(),
            $this->orderManager->getOrderCurrency($orderId),
            $this->orderManager->getOrderTotal($orderId),
            $currency,
            $this->gateway->isAcceptZeroConfirmations() ? 'true' : 'false',
            null,
            null,
            null
        );
    }

    /**
     * Get rates for multiple currencies
     *
     * @param string $orderId
     * @param string $currencies Comma-separated list of currency codes (e.g., "BTC,ETH")
     * @return mixed
     * @throws \Exception
     */
    public function getRates(string $orderId, string $currencies)
    {
        $order = $this->orderManager->getOrder($orderId);
        if (!$order) {
            throw new \Exception("Order is not active. Order is already created.");
        }

        return $this->getApiClient()->getRates(
            $this->gateway->getPosId(),
            $this->orderManager->getOrderCurrency($orderId),
            $this->orderManager->getOrderTotal($orderId),
            $currencies,
            $this->gateway->isAcceptZeroConfirmations() ? 'true' : 'false',
            null,
            null,
            null,
            null
        );
    }

    /**
     * @param string $orderId
     * @return RequestKycResponse
     * @throws ApiExceptionInterface
     */
    public function requestKyc(string $orderId): RequestKycResponse
    {
        return $this->getApiClient()->requestKyc($this->orderManager->getOrderCustomerEmail($orderId));
    }

    /**
     * Initiate a start payment and create order on ForumPay
     *
     * @param string $orderId
     * @param string $currency
     * @param string $paymentId
     * @param string|null $kycPin
     * @param Payer|null $payer
     * @param string|null $walletAppId
     * @return StartPaymentResponse
     * @throws ApiExceptionInterface
     */
    public function startPayment(
        string $orderId,
        string $currency,
        string $paymentId,
        ?string $kycPin,
        ?Payer $payer,
        ?string $walletAppId = null
    ): StartPaymentResponse
    {
        $response = $this->getApiClient()->startPayment(
            $this->gateway->getPosId(),
            $this->orderManager->getOrderCurrency($orderId),
            $paymentId,
            $this->orderManager->getOrderTotal($orderId),
            $currency,
            $orderId,
            $this->gateway->isAcceptZeroConfirmations() ? 'true' : 'false',
            $this->orderManager->getOrderCustomerIpAddress($orderId),
            $this->orderManager->getOrderCustomerEmail($orderId),
            $this->orderManager->getOrderCustomerId($orderId) . '_' . $this->gateway->getInstallationId(),
            $this->gateway->getAcceptUnderpayment()['enabled'] ? 'true':'false',
            $this->calculateMinimumOrderValue($this->gateway->getAcceptUnderpayment(), $orderId),
            $this->gateway->getAcceptOverpayment()['enabled'] ? 'true':'false',
            null,
            $walletAppId,
            $this->gateway->getSid(),
            null,
            null,
            $kycPin,
            $this->gateway->getAcceptLatePayment()['enabled'] ? 'true':'false',
            $this->gateway->getWebhookUrl(),
            null,
            null,
            $this->calculateMaximumOrderValue($this->gateway->getAcceptOverpayment(), $orderId),
            $payer ? $payer->toArray() : null,
            $this->gateway->getNetworkProcessingFeePaidBy(),
        );

        $this->orderManager->saveOrderMetaData($orderId, 'startPayment', $response->toArray());
        $this->orderManager->saveOrderMetaData($orderId, 'payment_formumpay_paymentId_last', $paymentId, true);

        $this->cancelAllPayments($orderId, $response->getPaymentId());

        return $response;
    }

    /**
     * Get detailed payment information for ForumPay
     *
     * @param string $orderId
     * @param string $paymentId
     * @param bool $webhookUsed
     * @return CheckPaymentResponse
     * @throws ApiExceptionInterface
     */
    public function checkPayment(string $orderId, string $paymentId, bool $webhookUsed = false): CheckPaymentResponse
    {
        if ($webhookUsed) {
            $this->orderManager->saveOrderMetaData($orderId, 'payment_formumpay_webhook_used', date('Y-m-d h:i:sa'));
        }

        $meta = $this->orderManager->getPaymentMetaData($orderId, $paymentId);

        $address = $meta['address'];
        $cryptoCurrency = $meta['currency'];

        $response = $this->getApiClient()->checkPayment(
            $this->gateway->getPosId(),
            $cryptoCurrency,
            $paymentId,
            $address
        );

        if (strtolower($response->getStatus()) === 'cancelled') {
            if (!$this->checkAllPaymentsAreCanceled($orderId)) {
                return $response;
            }
        }

        $this->orderManager->updateOrderStatus(
            $orderId,
            $response->getStatus(),
            $paymentId,
            $response->getInvoiceAmount(),
            $response->getInvoiceCurrency(),
            ($this->gateway->getAcceptUnderpayment()['enabled'] && $this->gateway->getAcceptUnderpayment()['modify_order'])
                ? $this->gateway->getAcceptUnderpayment()['fee_description']
                : '',
            ($this->gateway->getAcceptOverpayment()['enabled'] && $this->gateway->getAcceptOverpayment()['modify_order'])
                ? $this->gateway->getAcceptOverpayment()['fee_description']
                : '',
        );
        $this->orderManager->saveOrderMetaData($orderId, 'payment_formumpay_paymentId_last', $paymentId, true);

        return $response;
    }

    /**
     * Cancel give payment on ForumPay
     *
     * @param string $orderId
     * @param string $paymentId
     * @param string $reason
     * @param string $description
     */
    public function cancelPaymentByPaymentId(string $orderId, string $paymentId, string $reason = '', string $description = '')
    {
        $meta = $this->orderManager->getPaymentMetaData($orderId, $paymentId);
        $currency = $meta['currency'];
        $address = $meta['address'];
        $this->cancelPayment($paymentId, $currency, $address, $reason, $description);
    }

    /**
     * Cancel give payment on ForumPay
     *
     * @param string $paymentId
     * @param string $currency
     * @param string $address
     */
    public function cancelPayment(string $paymentId, string $currency, string $address, string $reason = '', string $description = '')
    {
        $this->getApiClient()->cancelPayment(
            $this->gateway->getPosId(),
            $currency,
            $paymentId,
            $address,
            $reason,
            substr($description, 0, 255),
        );
    }

    /**
     * Cancel all except existingPayment on ForumPay
     *
     * @param string $orderId
     * @param $existingPaymentId
     */
    private function cancelAllPayments(string $orderId, $existingPaymentId)
    {
        $existingPayments = $this->getApiClient()->getTransactions(null, null, $orderId);

        /** @var TransactionInvoice $existingPayment */
        foreach ($existingPayments->getInvoices() as $existingPayment) {

            if (
                $existingPayment->getPaymentId() === $existingPaymentId
                || strtolower($existingPayment->getStatus()) !== 'waiting'
            ) {
                //newly created
                continue;
            }

            if ($existingPayment->getPosId() !== $this->gateway->getPosId()) {
                //from other shop
                continue;
            }

            $this->cancelPayment(
                $existingPayment->getPaymentId(),
                $existingPayment->getCurrency(),
                $existingPayment->getAddress()
            );
        }
    }

    /**
     * Check if all payments for a given order are canceled on ForumPay
     *
     * @param string $orderId
     * @return bool
     */
    private function checkAllPaymentsAreCanceled(string $orderId): bool
    {
        $existingPayments = $this->getApiClient()->getTransactions(null, null, $orderId);

        /** @var TransactionInvoice $existingPayment */
        foreach ($existingPayments->getInvoices() as $existingPayment) {
            if (
                strtolower($existingPayment->getStatus()) !== 'cancelled'
                && $existingPayment->getPosId() === $this->gateway->getPosId()
            ) {
                return false;
            }
        }

        return true;
    }

    private function calculateMinimumOrderValue(array $underPaymentOptions, string $orderId): string
    {
        if (!$underPaymentOptions['enabled']) {
            return '';
        }

        if ($underPaymentOptions['threshold'] === '') {
            return '';
        }

        $maximumMissingValuePercentage = $underPaymentOptions['threshold'];
        $total = $this->orderManager->getOrderTotal($orderId);
        $percentage = floatval($maximumMissingValuePercentage);
        $minimumOrderValue = (1 - $percentage / 100) * $total;

        return (string)round($minimumOrderValue, 2);
    }

    private function calculateMaximumOrderValue(array $overPaymentOptions, string $orderId): string
    {
        if (!$overPaymentOptions['enabled']) {
            return '';
        }

        if ($overPaymentOptions['threshold'] === '') {
            return '';
        }

        $maximumAddedValuePercentage = $overPaymentOptions['threshold'];
        $total = $this->orderManager->getOrderTotal($orderId);
        $percentage = floatval($maximumAddedValuePercentage);
        $maximumOrderValue = (1 + $percentage / 100) * $total;

        return (string)round($maximumOrderValue, 2);
    }

    /**
     * Get list of available wallet apps
     *
     * @return GetWalletAppsResponse
     * @throws ApiExceptionInterface
     */
    public function getWalletApps(): GetWalletAppsResponse
    {
        return $this->getApiClient()->getWalletApps();
    }

    /**
     * Create the API client from the saved settings on first use, so a saved custom environment URL that
     * is no longer allowed (e.g. http:// saved before HTTPS was required) fails the request with a clear
     * error instead of a fatal error on every plugin request.
     *
     * @return PaymentGatewayApiInterface
     * @throws ForumPayException
     */
    private function getApiClient(): PaymentGatewayApiInterface
    {
        if ($this->apiClient !== null) {
            return $this->apiClient;
        }

        $apiUrlOverride = (string) $this->gateway->getApiUrlOverride();
        if ($apiUrlOverride !== '' && ($error = UrlValidator::apiUrlError($apiUrlOverride)) !== null) {
            throw new ForumPayException(
                $error,
                UrlValidator::INVALID_URL_ERROR_CODE
            );
        }

        $this->apiClient = $this->initApiClient(
            $this->gateway->getApiUrl(),
            $this->gateway->getMerchantApiUser(),
            $this->gateway->getMerchantApiSecret(),
        );

        return $this->apiClient;
    }

    private function initApiClient($apiUrl, $piUser, $apiSecret): PaymentGatewayApiInterface
    {
        return new PaymentGatewayApi(
            $apiUrl,
            $piUser,
            $apiSecret,
            sprintf(
                "fp-pgw[%s] WP %s WC %s on PHP %s",
                $this->gateway->getPluginVersion(),
                $this->gateway->getWordpressVersion(),
                $this->gateway->getWooCommerceVersion(),
                phpversion()
            ),
            $this->gateway->getStoreLocale(),
            null,
            $this->psrLogger
        );
    }
}
