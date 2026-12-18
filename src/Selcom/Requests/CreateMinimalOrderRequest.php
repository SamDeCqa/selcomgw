<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Selcom\Requests;

use Optinet\SelcomPgw\Contracts\Payable;
use Optinet\SelcomPgw\Contracts\SelcomRequest;
use Optinet\SelcomPgw\Data\BuyerData;
use Optinet\SelcomPgw\Data\CheckoutInitResult;
use Optinet\SelcomPgw\Enums\HttpMethod;
use Optinet\SelcomPgw\Models\Payment;
use Optinet\SelcomPgw\Support\AmountHelper;

/**
 * Creates a lightweight Selcom checkout order for mobile money / wallet push flows
 * where full billing address fields are not required.
 *
 * @implements SelcomRequest<CheckoutInitResult>
 */
readonly class CreateMinimalOrderRequest implements SelcomRequest
{
    public function __construct(
        public string $orderId,
        public string $amount,
        public string $currency,
        public BuyerData $buyer,
        public ?string $webhookUrl = null,
        public ?string $redirectUrl = null,
        public ?string $cancelUrl = null,
        public int $noOfItems = 1,
    ) {}

    public static function fromPayable(
        Payment $payment,
        Payable $payable,
        BuyerData $buyer,
        ?string $webhookUrl = null,
    ): self {
        return new self(
            orderId: $payment->uuid,
            amount: (string) $payment->amount,
            currency: $payment->currency,
            buyer: $buyer,
            webhookUrl: $webhookUrl,
            redirectUrl: $payable->payableReturnUrl(),
            cancelUrl: $payable->payableCancelUrl(),
            noOfItems: max(1, (int) ($payment->metadata['no_of_items'] ?? 1)),
        );
    }

    public function method(): HttpMethod
    {
        return HttpMethod::POST;
    }

    public function endpoint(): string
    {
        return '/checkout/create-order-minimal';
    }

    public function payload(string $vendor): array
    {
        return [
            'vendor' => $vendor,
            'order_id' => $this->orderId,
            'amount' => AmountHelper::formatForSelcom($this->amount),
            'buyer_email' => $this->buyer->email,
            'buyer_name' => $this->buyer->name,
            'buyer_phone' => $this->buyer->normalizedPhone(),
            'currency' => strtoupper($this->currency),
            'webhook' => $this->encodeUrl($this->webhookUrl),
            'redirect_url' => $this->encodeUrl($this->redirectUrl),
            'cancel_url' => $this->encodeUrl($this->cancelUrl),
            'no_of_items' => $this->noOfItems,
        ];
    }

    public function parseResponse(array $response): CheckoutInitResult
    {
        return CheckoutInitResult::fromResponse($response);
    }

    private function encodeUrl(?string $url): ?string
    {
        return ($url !== null && $url !== '') ? base64_encode($url) : null;
    }
}
