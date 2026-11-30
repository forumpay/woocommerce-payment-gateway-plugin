<?php

namespace ForumPay\PaymentGateway\WoocommercePlugin\Model;

use ForumPay\PaymentGateway\WoocommercePlugin\Exception\ForumPayException;
use ForumPay\PaymentGateway\WoocommercePlugin\Exception\ForumPayHttpException;
use ForumPay\PaymentGateway\WoocommercePlugin\Logger\ForumPayLogger;
use ForumPay\PaymentGateway\WoocommercePlugin\Model\Data\WebhookPingResponse;
use ForumPay\PaymentGateway\WoocommercePlugin\Model\Payment\ApiKeyPermissionsEvaluator;
use ForumPay\PaymentGateway\WoocommercePlugin\Model\Payment\ForumPay;
use ForumPay\PaymentGateway\WoocommercePlugin\Request;
use ForumPay\PaymentGateway\PHPClient\Http\Exception\InvalidApiResponseException;
use ForumPay\PaymentGateway\PHPClient\Http\Exception\ApiExceptionInterface;
use ForumPay\PaymentGateway\PHPClient\Http\Exception\InvalidResponseStatusCodeException;

/**
 * @inheritdoc
 */
class TestCredentials
{
    /**
     * ForumPay payment model
     *
     * @var ForumPay
     */
    private ForumPay $forumPay;

    /**
     * @var ForumPayLogger
     */
    private ForumPayLogger $logger;

    /**
     * Constructor
     *
     * @param ForumPay $forumPay
     * @param ForumPayLogger $logger
     */
    public function __construct(
        ForumPay $forumPay,
        ForumPayLogger $logger
    ) {
        $this->forumPay = $forumPay;
        $this->logger = $logger;
    }

    public function execute(Request $request): ?\ForumPay\PaymentGateway\WoocommercePlugin\Model\Data\TestCredentials
    {
        try {
            $this->logger->info('TestCredentials entrypoint called.');

            try {
                $apiEnv = $request->getRequired('apiEnv', true);
                $apiUrlOverride = $request->getRequired('apiUrlOverride', true);
                $webhookUrl = $request->getRequired('webhookUrl', true);
            } catch (\InvalidArgumentException $e) {
                $this->logger->error($e->getMessage(), $e->getTrace());
                throw new ForumPayException('There has been an error, check WooCommerce logs for more.');
            }

            $apiKey = (string) $request->get('apiKey', '', true);
            $apiSecret = (string) $request->get('apiSecret', '', true);

            $response = $this->forumPay->ping($apiEnv, $apiKey, $apiSecret, $apiUrlOverride, $webhookUrl);

            $this->logger->debug('Ping response.', ['response' => $response->toArray()]);

            $permissions = null;
            try {
                $permissions = $this->forumPay
                    ->getMe($apiEnv, $apiKey, $apiSecret, $apiUrlOverride)
                    ->getApiPermissions();
            } catch (ApiExceptionInterface $e) {
                $this->logger->logApiException($e);
            }
            $permissionsStatus = ApiKeyPermissionsEvaluator::evaluate($permissions);
            $this->logger->debug('GetMe permissions evaluated.', [
                'permissionsStatus' => $permissionsStatus,
                'permissions' => $permissions,
            ]);

            $webhookPing = WebhookPingResponse::fromArray($response->getWebhookResult());
            $webhookSuccess = $webhookPing
                ? $webhookPing->resolveSuccess(wp_hash($this->forumPay->getInstanceIdentifier()))
                : null;

            $this->logger->info('TestCredentials entrypoint finished.');

            return new \ForumPay\PaymentGateway\WoocommercePlugin\Model\Data\TestCredentials(
                'OK',
                $webhookSuccess,
                $webhookPing,
                $permissionsStatus,
                $permissions
            );
        } catch (ForumPayException $e) {
            $this->logger->error($e->getMessage(), $e->getTrace());
            throw $e;
        } catch (InvalidApiResponseException $e) {
            $this->logger->logApiException($e);
            throw new ForumPayHttpException($e->getMessage(), $e->getCfRayId(), intval(0));
        } catch (InvalidResponseStatusCodeException $e) {
            $this->logger->logApiException($e);
            throw new ForumPayHttpException($e->getMessage(), $e->getCfRayId(), $e->getResponseStatusCode() ?? 500);
        } catch (ApiExceptionInterface $e) {
            $this->logger->logApiException($e);
            throw new ForumPayHttpException($e->getMessage(), $e->getCfRayId(), $e->getCode() ?? 500);
        } catch (\Exception $e) {
            $this->logger->critical($e->getMessage(), $e->getTrace());
            throw new \Exception($e->getMessage(), 500, $e);
        }
    }
}
