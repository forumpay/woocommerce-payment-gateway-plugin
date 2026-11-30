<?php

namespace ForumPay\PaymentGateway\WoocommercePlugin\Exception;

use ForumPay\PaymentGateway\PHPClient\Http\Exception\ApiErrorException;
use ForumPay\PaymentGateway\PHPClient\Http\Exception\ApiExceptionInterface;
use ForumPay\PaymentGateway\PHPClient\Http\Exception\InvalidResponseStatusCodeException;

/**
 * ForumPay plugin HTTP exception
 */
class ApiHttpException extends ForumPayHttpException
{
    /**
     * ApiHttpException constructor
     *
     * @param ApiExceptionInterface|null $cause
     * @param int $code
     * @param int $httpCode
     */
    public function __construct(
        ApiExceptionInterface $cause = null,
        $code = 0,
        $httpCode = ForumPayHttpException::HTTP_BAD_REQUEST
    ) {
        $message = $cause instanceof ApiErrorException || $cause instanceof InvalidResponseStatusCodeException
            ? $cause->getMessage()
            : __('The payment provider could not process the request. Please try again later.', 'forumpay');

        parent::__construct($message, $cause->getCfRayId(), $code, $httpCode);
    }
}
