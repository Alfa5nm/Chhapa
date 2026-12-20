<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

class Supplier extends Model
{
    public const SUPPLY_TYPES = [
        'Blanks & Substrates',
        'Papers & Cardstock',
        'Inks & Chemicals',
        'Fabrics & Apparel',
        'Packaging & Finishing',
        'General Supplies',
    ];

    public const COMMON_LOCATIONS = [
        'Mirpur-10, Dhaka',
        'Motijheel, Dhaka',
        'Tejgaon Industrial Area, Dhaka',
        'Chawkbazar, Dhaka',
        'Uttara, Dhaka',
        'Tongi, Gazipur',
        'Narayanganj',
        'Agrabad, Chattogram',
    ];

    protected $fillable = [
        'name',
        'supply_type',
        'phone',
        'email',
        'location',
        'contact',
    ];

    protected static function booted(): void
    {
        static::saving(function (Supplier $supplier): void {
            if (!is_string($supplier->supply_type) || trim($supplier->supply_type) === '') {
                $supplier->supply_type = 'General Supplies';
            }

            if ($supplier->phone !== '' && $supplier->email !== '' && (!is_string($supplier->contact) || trim($supplier->contact) === '')) {
                $supplier->contact = mb_substr(trim($supplier->phone).' · '.trim($supplier->email), 0, 255);
            }
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(PrintingBusiness::class, 'printing_business_id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class)->orderByDesc('id');
    }

    public static function isValidPhone(string $phone): bool
    {
        $trimmed = trim($phone);
        if (!preg_match('/\A\+?[0-9][0-9\s\-]{6,19}[0-9]\z/', $trimmed)) {
            return false;
        }

        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        return strlen($digits) >= 8 && strlen($digits) <= 15;
    }

    public static function isValidEmail(string $email): bool
    {
        $trimmed = trim($email);

        return $trimmed !== ''
            && strlen($trimmed) <= 150
            && filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function updateContactDetails(string $phone, string $email, ?string $location = null, ?string $supplyType = null): bool
    {
        $trimmedPhone = trim($phone);
        $trimmedEmail = trim($email);

        if (!self::isValidPhone($trimmedPhone)) {
            throw new InvalidArgumentException('Enter a valid phone number (8–15 digits, optional leading +).');
        }

        if (!self::isValidEmail($trimmedEmail)) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }

        $this->phone = $trimmedPhone;
        $this->email = $trimmedEmail;
        $this->contact = mb_substr($trimmedPhone.' · '.$trimmedEmail, 0, 255);

        if ($location !== null) {
            $trimmedLocation = trim($location);
            if ($trimmedLocation === '') {
                throw new InvalidArgumentException('Supplier location cannot be empty.');
            }
            $this->location = mb_substr($trimmedLocation, 0, 255);
        }

        if ($supplyType !== null && in_array($supplyType, self::SUPPLY_TYPES, true)) {
            $this->supply_type = $supplyType;
        }

        return $this->save();
    }

    public function updateContact(string $value): bool
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Supplier contact cannot be empty.');
        }

        if (str_contains($trimmed, '·')) {
            [$phonePart, $emailPart] = array_map('trim', explode('·', $trimmed, 2));

            return $this->updateContactDetails($phonePart, $emailPart);
        }

        if (self::isValidEmail($trimmed)) {
            $this->email = $trimmed;
        } elseif (self::isValidPhone($trimmed)) {
            $this->phone = $trimmed;
        } else {
            throw new InvalidArgumentException('Contact must be a valid phone number or email address.');
        }

        $this->contact = mb_substr($trimmed, 0, 255);

        return $this->save();
    }
}
