<?php

namespace ForumPay\PaymentGateway\WoocommercePlugin\Model\Data;

/**
 * Dto for test-credentials response
 */
class TestCredentials
{
    /**
     * Message
     *
     * @var string
     */
    private string $message;

    /**
     * Webhook Success
     *
     * @var string|null
     */
    private ?string $webhookSuccess;

    /**
     * Webhook Ping Response
     *
     * @var WebhookPingResponse|null
     */
    private ?WebhookPingResponse $webhookPingResponse;

    /**
     * Evaluated API key permissions status for WooCommerce.
     *
     * @var string|null
     */
    private ?string $permissionsStatus;

    /**
     * Raw enabled capability names from the /me API response.
     *
     * @var array|null
     */
    private ?array $permissions;

    /**
     * TestCredentials DTO constructor
     */
    public function __construct(
        string $message,
        ?string $webhookSuccess = null,
        ?WebhookPingResponse $webhookPingResponse = null,
        ?string $permissionsStatus = null,
        ?array $permissions = null
    ) {
        $this->message = $message;
        $this->webhookSuccess = $webhookSuccess;
        $this->webhookPingResponse = $webhookPingResponse;
        $this->permissionsStatus = $permissionsStatus;
        $this->permissions = $permissions;
    }

    /**
     * @return array
     */
    public function toArray(): array
    {
        return [
            'message' => $this->message,
            'webhookSuccess' => $this->webhookSuccess,
            'webhookPingResponse' => $this->webhookPingResponse !== null
                ? $this->webhookPingResponse->toArray()
                : null,
            'permissionsStatus' => $this->permissionsStatus,
            'permissions' => $this->permissions,
        ];
    }
}
