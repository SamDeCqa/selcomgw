<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Tests\Unit;

use Optinet\SelcomPgw\Data\BuyerData;
use Optinet\SelcomPgw\Data\CheckoutInitResult;
use Optinet\SelcomPgw\Data\OrderStatusResult;
use Optinet\SelcomPgw\Enums\PaymentStatus;
use Optinet\SelcomPgw\Support\AmountHelper;
use Optinet\SelcomPgw\Support\PhoneNormalizer;
use Optinet\SelcomPgw\Tests\TestCase;

class SupportHelpersTest extends TestCase
{
    public function test_phone_normalizer_formats_tanzanian_numbers(): void
    {
        $this->assertSame('255712345678', PhoneNormalizer::normalize('0712 345 678'));
        $this->assertSame('255712345678', PhoneNormalizer::normalize('+255-712-345-678'));
        $this->assertSame('255712345678', PhoneNormalizer::normalize('255712345678'));
    }

    public function test_amount_helper_formats_whole_numbers_and_compares_accurately(): void
    {
        $this->assertSame(25000, AmountHelper::formatForSelcom('25000.00'));
        $this->assertSame('25000.50', AmountHelper::formatForSelcom('25000.50'));

        $this->assertTrue(AmountHelper::matches('25000.00', '25000'));
        $this->assertTrue(AmountHelper::matches('25000.50', '25000.5'));
        $this->assertFalse(AmountHelper::matches('25000.00', '24999.99'));
        $this->assertFalse(AmountHelper::matches('25000.00', 'not-a-number'));
    }

    public function test_buyer_data_derives_names_and_normalizes_phone(): void
    {
        $buyer = new BuyerData(
            name: 'Asha Juma Bakari',
            email: 'asha@example.com',
            phone: '0712 345 678',
        );

        $this->assertSame('255712345678', $buyer->normalizedPhone());
        $this->assertSame('Asha', $buyer->resolvedFirstName());
        $this->assertSame('Juma Bakari', $buyer->resolvedLastName());

        $singleNameBuyer = new BuyerData(
            name: 'Asha',
            email: 'asha@example.com',
            phone: '+255712345678',
        );

        $this->assertSame('Asha', $singleNameBuyer->resolvedFirstName());
        $this->assertSame('Asha', $singleNameBuyer->resolvedLastName());
    }

    public function test_checkout_init_result_decodes_base64_fields(): void
    {
        $url = 'https://pay.selcommobile.com/checkout/abc';
        $qr = 'QR-PAYLOAD-123';

        $result = CheckoutInitResult::fromResponse([
            'reference' => 'REF-001',
            'resultcode' => '000',
            'data' => [[
                'payment_gateway_url' => base64_encode($url),
                'payment_token' => 'TOK-999',
                'qr' => base64_encode($qr),
            ]],
        ]);

        $this->assertSame('REF-001', $result->reference);
        $this->assertSame($url, $result->paymentGatewayUrl);
        $this->assertSame('TOK-999', $result->paymentToken);
        $this->assertSame($qr, $result->qrCode);
    }

    public function test_order_status_result_helpers(): void
    {
        $completed = OrderStatusResult::fromResponse([
            'data' => [[
                'order_id' => 'ord-1',
                'payment_status' => 'completed',
                'amount' => '25000',
                'currency' => 'TZS',
                'channel' => 'MPESA',
            ]],
        ]);

        $this->assertTrue($completed->isCompleted());
        $this->assertFalse($completed->isPending());
        $this->assertSame('MPESA', $completed->channel);

        $pending = OrderStatusResult::fromResponse([
            'data' => [['order_id' => 'ord-2', 'payment_status' => 'INPROGRESS']],
        ]);

        $this->assertTrue($pending->isPending());
        $this->assertFalse($pending->isCompleted());
    }

    public function test_payment_status_terminal_flags(): void
    {
        $this->assertFalse(PaymentStatus::Pending->isTerminal());
        $this->assertFalse(PaymentStatus::Processing->isTerminal());
        $this->assertTrue(PaymentStatus::Completed->isTerminal());
        $this->assertTrue(PaymentStatus::Failed->isTerminal());
        $this->assertTrue(PaymentStatus::Cancelled->isTerminal());
        $this->assertTrue(PaymentStatus::NeedsReview->isTerminal());
    }
}
