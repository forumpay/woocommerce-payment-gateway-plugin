<?php

namespace ForumPay\PaymentGateway\WoocommercePlugin\Model\Data;

class WebhookPingResponse
{
    /**
     * Status
     *
     * @var string
     */
    private string $status;

    /**
     * Duration
     *
     * @var float
     */
    private float $duration;

    /**
     * Webhook Url
     *
     * @var string
     */
    private string $webhookUrl;

    /**
     * Response Code
     *
     * @var int|null
     */
    private ?int $responseCode;

    /**
     * Response Body
     *
     * @var string|null
     */
    private ?string $responseBody;

    /**
     * WebhookPing DTO constructor
     *
     */
    public function __construct(
        string $status,
        float $duration,
        string $webhookUrl,
        ?int $responseCode,
        ?string $responseBody
    ) {
        $this->status = $status;
        $this->duration = $duration;
        $this->webhookUrl = $webhookUrl;
        $this->responseCode = $responseCode;
        $this->responseBody = $responseBody;
    }

    /**
     * Build a webhook ping DTO from the API webhook result.
     *
     * @param array|null $result
     * @return self|null
     */
    public static function fromArray(?array $result): ?self
    {
        if (!$result) {
            return null;
        }

        $responseBody = $result['response_body'] ?? null;

        if (is_string($responseBody) && $responseBody !== '') {
            $decoded = json_decode($responseBody);

            if (is_object($decoded) && isset($decoded->message) && is_string($decoded->message)) {
                $responseBody = $decoded->message;
            }
        }

        return new self(
            $result['status'] ?? 'unknown',
            $result['duration'] ?? 0,
            $result['webhook_url'] ?? '',
            $result['response_code'] ?? null,
            $responseBody,
        );
    }

    /**
     * @return string|null
     */
    public function getResponseBody(): ?string
    {
        return $this->responseBody;
    }

    /**
     * Compare this ping against the expected response body.
     *
     * @param string $expectedBody
     * @return string
     */
    public function resolveSuccess(string $expectedBody): string
    {
        return $this->status === 'ok'
            && hash_equals($expectedBody, (string) $this->responseBody)
            ? 'OK'
            : 'FAILED';
    }

    /**
     * Return array
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'duration' => $this->duration,
            'webhookUrl' => $this->webhookUrl,
            'responseCode' => $this->responseCode,
            'responseBody' => $this->responseBody,
        ];
    }
}
