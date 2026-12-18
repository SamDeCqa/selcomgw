<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Optinet\SelcomPgw\Enums\PaymentStatus;

/**
 * Central polymorphic payment ledger.
 *
 * Every payment across your entire application (orders, donations, subscriptions, etc.)
 * is stored in this single table and linked to its owner via `payable_type` and `payable_id`.
 *
 * @property int $id
 * @property string $uuid
 * @property string $payable_type
 * @property int|string $payable_id
 * @property string $gateway
 * @property PaymentStatus $status
 * @property string $amount
 * @property string $currency
 * @property string|null $gateway_reference
 * @property string|null $channel
 * @property string|null $checkout_url
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Payment extends Model
{
    protected $fillable = [
        'uuid',
        'gateway',
        'status',
        'amount',
        'currency',
        'gateway_reference',
        'channel',
        'checkout_url',
        'metadata',
        'paid_at',
    ];

    public function getTable(): string
    {
        return (string) config('selcom.table_name', 'payments');
    }

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'metadata' => 'array',
            'paid_at' => 'immutable_datetime',
        ];
    }

    /**
     * The domain model (e.g. Order, Donation, Subscription) that owns this payment.
     *
     * @return MorphTo<Model, $this>
     */
    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isCompleted(): bool
    {
        return $this->status === PaymentStatus::Completed;
    }

    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }

    public function isNeedsReview(): bool
    {
        return $this->status === PaymentStatus::NeedsReview;
    }

    /**
     * Scope: payments that are still waiting for completion (Pending or Processing).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUnfinished(Builder $query): Builder
    {
        return $query->whereIn('status', [
            PaymentStatus::Pending->value,
            PaymentStatus::Processing->value,
        ]);
    }

    /**
     * Scope: successfully completed payments.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', PaymentStatus::Completed->value);
    }

    /**
     * Scope: payments flagged for manual finance review due to amount/currency mismatch.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeNeedsReview(Builder $query): Builder
    {
        return $query->where('status', PaymentStatus::NeedsReview->value);
    }
}
