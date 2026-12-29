<?php

namespace App\Models;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class Payment extends Model
{
    public const METHOD_CASH = 'cash';
    public const METHOD_BANK_TRANSFER = 'bank_transfer';
    public const METHOD_CARD = 'card';
    public const METHOD_MOBILE_BANKING = 'mobile_banking';

    public const METHODS = [
        self::METHOD_CASH,
        self::METHOD_BANK_TRANSFER,
        self::METHOD_CARD,
        self::METHOD_MOBILE_BANKING,
    ];

    public const METHOD_LABELS = [
        self::METHOD_CASH => 'Cash',
        self::METHOD_BANK_TRANSFER => 'Bank transfer',
        self::METHOD_CARD => 'Card',
        self::METHOD_MOBILE_BANKING => 'Mobile banking',
    ];

    public const STATUS_POSTED = 'posted';

    protected $fillable = [
        'invoice_id',
        'printing_business_id',
        'recorded_by_id',
        'amount',
        'method',
        'reference',
        'status',
        'notes',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
            'printing_business_id' => 'integer',
            'recorded_by_id' => 'integer',
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        $rejectMutation = static function (): void {
            throw new LogicException('Posted payments are immutable ledger entries and cannot be modified or deleted.');
        };

        static::updating($rejectMutation);
        static::deleting($rejectMutation);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(PrintingBusiness::class, 'printing_business_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }

    public function methodLabel(): string
    {
        return self::METHOD_LABELS[$this->method] ?? ucfirst(str_replace('_', ' ', (string) $this->method));
    }

    /**
     * Atomically record a posted payment against a locked Invoice row,
     * rejecting non-positive amounts, duplicate references per business, and overpayments.
     */
    public static function record(
        Invoice $invoice,
        User $recorder,
        float|int|string $amount,
        string $method,
        string $reference,
        ?DateTimeInterface $paidAt = null,
        ?string $notes = null,
    ): self {
        if (!in_array($method, self::METHODS, true)) {
            throw ValidationException::withMessages([
                'method' => 'Choose a supported payment method (cash, bank transfer, card, or mobile banking).',
            ]);
        }

        $trimmedReference = trim($reference);
        if ($trimmedReference === '') {
            throw ValidationException::withMessages([
                'reference' => 'A unique payment reference is required.',
            ]);
        }

        if (!is_numeric($amount)) {
            throw ValidationException::withMessages([
                'amount' => 'Payment amount must be a valid positive number.',
            ]);
        }

        $amountPaisa = (int) round(((float) $amount) * 100);
        if ($amountPaisa <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Payment amount must be greater than zero.',
            ]);
        }

        $normalizedAmount = number_format($amountPaisa / 100, 2, '.', '');
        $timestamp = $paidAt !== null ? Carbon::instance($paidAt) : now();
        $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        try {
            return DB::transaction(function () use (
                $invoice,
                $recorder,
                $amountPaisa,
                $normalizedAmount,
                $method,
                $trimmedReference,
                $timestamp,
                $cleanNotes,
            ): self {
                // Lock the invoice row so concurrent payments serialize on the exact balance.
                $lockedInvoice = Invoice::lockForUpdate()->findOrFail($invoice->id);

                $duplicateExists = self::where('printing_business_id', $lockedInvoice->printing_business_id)
                    ->where('reference', $trimmedReference)
                    ->exists();

                if ($duplicateExists) {
                    throw ValidationException::withMessages([
                        'reference' => 'Payment reference "'.$trimmedReference.'" has already been recorded for this business.',
                    ]);
                }

                $outstanding = $lockedInvoice->outstandingBalance();
                $outstandingPaisa = (int) round($outstanding * 100);

                if ($outstandingPaisa <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'This invoice is already paid in full.',
                    ]);
                }

                if ($amountPaisa > $outstandingPaisa) {
                    throw ValidationException::withMessages([
                        'amount' => sprintf(
                            'Payment amount (%s) exceeds the outstanding balance of %s.',
                            number_format($amountPaisa / 100, 2, '.', ''),
                            number_format($outstandingPaisa / 100, 2, '.', ''),
                        ),
                    ]);
                }

                return self::create([
                    'invoice_id' => $lockedInvoice->id,
                    'printing_business_id' => $lockedInvoice->printing_business_id,
                    'recorded_by_id' => $recorder->id,
                    'amount' => $normalizedAmount,
                    'method' => $method,
                    'reference' => $trimmedReference,
                    'status' => self::STATUS_POSTED,
                    'notes' => $cleanNotes,
                    'paid_at' => $timestamp,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'reference' => 'Payment reference "'.$trimmedReference.'" has already been recorded for this business.',
            ]);
        }
    }
}
