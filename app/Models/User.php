<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;
    public const ROLE_CUSTOMER = 'customer';
    public const ROLE_BUSINESS_ADMIN = 'business_admin';
    public const ROLE_SALES_STAFF = 'sales_staff';
    public const ROLE_DESIGNER_PREPRESS = 'designer_prepress';
    public const ROLE_INVENTORY_STAFF = 'inventory_staff';
    public const ROLE_PRODUCTION_STAFF = 'production_staff';
    public const ROLE_QUALITY_FULFILLMENT = 'quality_fulfillment';
    public const ROLE_FINANCE_STAFF = 'finance_staff';
    public const ROLE_PLATFORM_ADMIN = 'platform_admin';

    public const ROLES = [
        self::ROLE_CUSTOMER,
        self::ROLE_BUSINESS_ADMIN,
        self::ROLE_SALES_STAFF,
        self::ROLE_DESIGNER_PREPRESS,
        self::ROLE_INVENTORY_STAFF,
        self::ROLE_PRODUCTION_STAFF,
        self::ROLE_QUALITY_FULFILLMENT,
        self::ROLE_FINANCE_STAFF,
        self::ROLE_PLATFORM_ADMIN,
    ];

    protected $fillable = ['name', 'email', 'password', 'role'];
    protected $hidden = ['password', 'remember_token'];

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (!is_string($user->role) || $user->role === '') {
                $user->role = $user->managed_business_id !== null
                    ? self::ROLE_BUSINESS_ADMIN
                    : self::ROLE_CUSTOMER;
            }
        });
    }

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    public function managedBusiness(): BelongsTo
    {
        return $this->belongsTo(PrintingBusiness::class, 'managed_business_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function designProjects(): HasMany
    {
        return $this->hasMany(DesignProject::class)->orderByDesc('updated_at');
    }

    public function designAssets(): HasMany
    {
        return $this->hasMany(DesignAsset::class)->orderByDesc('created_at');
    }

    public function artworkVersions(): HasMany
    {
        return $this->hasMany(ArtworkVersion::class)->orderByDesc('created_at');
    }

    public function colorPalettes(): HasMany
    {
        return $this->hasMany(ColorPalette::class)->orderByDesc('updated_at');
    }

    public function artworkChecks(): HasMany
    {
        return $this->hasMany(ArtworkCheck::class)->orderByDesc('created_at');
    }

    public function feedbackComments(): HasMany
    {
        return $this->hasMany(FeedbackComment::class)->orderByDesc('created_at');
    }

    public function proofApprovals(): HasMany
    {
        return $this->hasMany(ProofApproval::class)->orderByDesc('approved_at');
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class)->orderByDesc('occurred_at');
    }

    public function materialReservations(): HasMany
    {
        return $this->hasMany(MaterialReservation::class)->orderByDesc('id');
    }

    public function requestedOrderChanges(): HasMany
    {
        return $this->hasMany(OrderChange::class, 'requested_by_id')->orderByDesc('id');
    }

    public function reviewedOrderChanges(): HasMany
    {
        return $this->hasMany(OrderChange::class, 'reviewed_by_id')->orderByDesc('id');
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function belongsToBusiness(int $businessId): bool
    {
        return $this->managed_business_id === $businessId;
    }

    public function isBusinessAdmin(): bool
    {
        return $this->managed_business_id !== null && $this->hasRole(self::ROLE_BUSINESS_ADMIN);
    }
}
