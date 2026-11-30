<?php

namespace ForumPay\PaymentGateway\WoocommercePlugin\Model;

final class UrlValidator
{
    public const INVALID_URL_ERROR_CODE = 4022;

    public const REASON_NO_SCHEME = 'no_scheme';
    public const REASON_INVALID = 'invalid';
    public const REASON_SCHEME = 'scheme';
    public const REASON_CREDENTIALS = 'credentials';
    public const REASON_QUERY = 'query';
    public const REASON_FRAGMENT = 'fragment';
    public const REASON_QUERY_AND_FRAGMENT = 'query_and_fragment';

    public static function isAllowedApiUrl(string $url): bool
    {
        return self::apiUrlReason($url) === null;
    }

    public static function isAllowedWebhookUrl(string $url): bool
    {
        return self::webhookUrlReason($url) === null;
    }

    /**
     * @return string|null Why the custom environment URL is rejected, or null when it is allowed.
     */
    public static function apiUrlError(string $url): ?string
    {
        $reason = self::apiUrlReason($url);

        return $reason === null ? null : self::message(__('Custom environment URL', 'forumpay'), $reason);
    }

    /**
     * @return string|null Why the webhook URL is rejected, or null when it is allowed.
     */
    public static function webhookUrlError(string $url): ?string
    {
        $reason = self::webhookUrlReason($url);

        return $reason === null ? null : self::message(__('Webhook URL', 'forumpay'), $reason);
    }

    public static function apiUrlReason(string $url): ?string
    {
        return self::httpsUrlReason($url, false);
    }

    public static function webhookUrlReason(string $url): ?string
    {
        return self::httpsUrlReason($url, true);
    }

    /**
     * The webhook route may carry a query string (e.g. ?act=webhook); the API base URL may not.
     */
    private static function httpsUrlReason(string $url, bool $allowQuery): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return self::REASON_INVALID;
        }

        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            return self::REASON_NO_SCHEME;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return self::REASON_INVALID;
        }

        $parts = parse_url($url);
        if (!is_array($parts) || (string) ($parts['host'] ?? '') === '') {
            return self::REASON_INVALID;
        }

        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return self::REASON_SCHEME;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return self::REASON_CREDENTIALS;
        }

        $hasQuery = !$allowQuery && isset($parts['query']);
        $hasFragment = isset($parts['fragment']);

        if ($hasQuery && $hasFragment) {
            return self::REASON_QUERY_AND_FRAGMENT;
        }
        if ($hasQuery) {
            return self::REASON_QUERY;
        }
        if ($hasFragment) {
            return self::REASON_FRAGMENT;
        }

        return null;
    }

    private static function message(string $field, string $reason): string
    {
        switch ($reason) {
            case self::REASON_NO_SCHEME:
            case self::REASON_SCHEME:
                return sprintf(__('%s must start with https://.', 'forumpay'), $field);
            case self::REASON_CREDENTIALS:
                return sprintf(__('%s must not contain a username or password.', 'forumpay'), $field);
            case self::REASON_QUERY:
                return sprintf(__('%s must not contain a query string (?...).', 'forumpay'), $field);
            case self::REASON_FRAGMENT:
                return sprintf(__('%s must not contain a fragment (#...).', 'forumpay'), $field);
            case self::REASON_QUERY_AND_FRAGMENT:
                return sprintf(__('%s must not contain a query string (?...) or a fragment (#...).', 'forumpay'), $field);
            default:
                return sprintf(__('%s is not a valid URL.', 'forumpay'), $field);
        }
    }
}
