<?php

namespace App\Providers;

use App\Models\ArtworkVersion;
use App\Models\FeedbackComment;
use App\Models\MaterialRequirement;
use App\Models\Payment;
use App\Models\ProductionJob;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Policies\ArtworkPolicy;
use App\Policies\FeedbackCommentPolicy;
use App\Policies\FinanceReportPolicy;
use App\Policies\FulfillmentInvoicePolicy;
use App\Policies\ProductionJobPolicy;
use App\Policies\PurchasePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::define('access-dispatch', [FulfillmentInvoicePolicy::class, 'access']);
        Gate::define('view-handover', [FulfillmentInvoicePolicy::class, 'viewHandover']);
        Gate::define('confirm-handover', [FulfillmentInvoicePolicy::class, 'handover']);
        Gate::define('view-invoice', [FulfillmentInvoicePolicy::class, 'viewInvoice']);
        Gate::define('issue-invoice', [FulfillmentInvoicePolicy::class, 'bill']);
        Gate::define('view-payment-ledger', [FinanceReportPolicy::class, 'viewLedger']);
        Gate::define('record-payment', [FinanceReportPolicy::class, 'recordPayment']);
        Gate::define('view-invoice-payments', [FinanceReportPolicy::class, 'viewInvoicePayments']);
        Gate::define('view-business-reports', [FinanceReportPolicy::class, 'viewReports']);
        Gate::define('manage-equipment', [\App\Policies\EquipmentPolicy::class, 'manage']);
        Gate::policy(ArtworkVersion::class, ArtworkPolicy::class);
        Gate::policy(FeedbackComment::class, FeedbackCommentPolicy::class);
        Gate::policy(Payment::class, FinanceReportPolicy::class);
        Gate::policy(ProductionJob::class, ProductionJobPolicy::class);
        Gate::policy(Supplier::class, PurchasePolicy::class);
        Gate::policy(PurchaseOrder::class, PurchasePolicy::class);
        Gate::policy(MaterialRequirement::class, PurchasePolicy::class);

        View::composer('layout', function ($view): void {
            $user = auth()->user();
            if ($user === null || ! Schema::hasTable('notifications')) {
                $view->with([
                    'unreadNotificationCount' => 0,
                    'unreadNotifications' => collect(),
                ]);

                return;
            }

            $view->with([
                'unreadNotificationCount' => $user->unreadNotifications()->count(),
                'unreadNotifications' => $user->unreadNotifications()->latest()->limit(3)->get(),
            ]);
        });
    }
}
