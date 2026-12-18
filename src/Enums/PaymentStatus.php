<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Enums;

/**
 * Lifecycle states for a payment record in the local database.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case NeedsReview = 'needs_review';

    /**
     * Terminal states stop background reconciliation polling and ignore duplicate webhooks.
     */
    public function isTerminal(): bool
    {
        return match ($this) {
            self::Completed,
            self::Failed,
            self::Cancelled,
            self::NeedsReview => true,
            self::Pending,
            self::Processing => false,
        };
    }

    /**
     * Human-readable label suitable for admin panels and receipts.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Processing => 'Processing',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
            self::Cancelled => 'Cancelled',
            self::NeedsReview => 'Needs Review',
        };
    }
}
