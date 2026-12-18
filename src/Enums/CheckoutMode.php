<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Enums;

/**
 * Determines how the customer will complete the Selcom checkout.
 *
 * - FullHosted: Redirects to Selcom's full payment page (Cards + Mobile Money + billing fields).
 * - MinimalHosted: Redirects to Selcom's lightweight payment page (no billing address required).
 * - WalletPush: Creates a minimal order and immediately sends a USSD push prompt to the customer's phone.
 */
enum CheckoutMode: string
{
    case FullHosted = 'full_hosted';
    case MinimalHosted = 'minimal_hosted';
    case WalletPush = 'wallet_push';
}
