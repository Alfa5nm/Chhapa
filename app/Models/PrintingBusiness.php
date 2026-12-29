<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrintingBusiness extends Model
{
    protected $fillable = ['name', 'slug'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'managed_business_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(Material::class)->orderBy('name');
    }

    public function workflowTemplates(): HasMany
    {
        return $this->hasMany(WorkflowTemplate::class)->orderBy('name');
    }

    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class)->orderBy('name');
    }

    public function productionJobs(): HasMany
    {
        return $this->hasMany(ProductionJob::class)->orderByDesc('id');
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class)->orderBy('name');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class)->orderByDesc('id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderByDesc('issued_at')->orderByDesc('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('paid_at')->orderByDesc('id');
    }
}
