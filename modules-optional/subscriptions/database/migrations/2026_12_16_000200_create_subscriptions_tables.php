<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar');
            $table->string('name_en');
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->unsignedBigInteger('price_minor');               // before VAT
            $table->char('currency', 3);
            $table->string('period', 16);                            // monthly | yearly | days
            $table->unsignedSmallInteger('period_days')->nullable(); // only with period=days
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->string('status', 16)->default('active');         // active | archived
            $table->unsignedInteger('sort_order')->default(0);
            $table->decimal('commission_percent', 5, 2)->nullable(); // bookings: the platform's part for a subscribed provider
            $table->json('features')->nullable();
            $table->timestamps();

            $table->index(['status', 'sort_order']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('subscriber_type', 40);
            $table->unsignedBigInteger('subscriber_id');
            $table->foreignId('payer_id')->constrained('users')->restrictOnDelete(); // the user who pays (a provider's owner)
            $table->string('status', 16);
            // Snapshot of the plan at purchase and at every renewal: editing a plan never changes what a subscriber pays.
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3);
            $table->string('vat_rate', 8);
            $table->string('period', 16);
            $table->unsignedSmallInteger('period_days')->nullable();
            $table->decimal('commission_percent', 5, 2)->nullable();
            $table->json('features')->nullable();
            $table->unsignedBigInteger('next_plan_id')->nullable();  // a plan change, applied at the next renewal
            $table->unsignedInteger('period_number')->default(0);    // 0 = the trial (or nothing paid yet)
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('past_due_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->unsignedBigInteger('payment_card_id')->nullable(); // automatic renewal: the saved card (payments)
            $table->unsignedTinyInteger('retry_count')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->unsignedInteger('reminded_period')->nullable();  // the period the last reminder was for
            $table->unsignedInteger('reminded_days')->nullable();    // the step (days before the end) of the last reminder
            $table->timestamps();

            $table->index(['subscriber_type', 'subscriber_id', 'status']);
            $table->index(['status', 'current_period_end']);
        });

        Schema::create('subscription_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 16);                            // pending | paid | failed
            $table->unsignedBigInteger('net_minor');
            $table->unsignedBigInteger('vat_minor');
            $table->unsignedBigInteger('total_minor');
            $table->char('currency', 3);
            $table->string('vat_rate', 8);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('payment_reference', 100)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['subscription_id', 'number']);           // a period is billed once, whatever runs twice
            $table->index('payment_reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_periods');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};
