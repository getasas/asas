<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();                       // stored normalized (upper case, Latin digits)
            $table->string('description')->nullable();
            $table->string('kind', 10);                                 // percent | fixed
            $table->unsignedSmallInteger('percent_bp')->nullable();     // percent in hundredths (1250 = 12.5%)
            $table->unsignedBigInteger('amount_minor')->nullable();     // fixed: minor units, before VAT
            $table->unsignedBigInteger('max_discount_minor')->nullable();
            $table->unsignedBigInteger('min_amount_minor')->nullable(); // smallest order, before VAT
            $table->string('applies_to', 40)->nullable();               // null = everything
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();            // null = no limit
            $table->unsignedInteger('max_uses_per_user')->nullable();   // null = no limit
            $table->unsignedInteger('used')->default(0);                // uses held now; written only under the row's lock
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();                                      // a deleted code is not reused
        });

        // One row per order that took a code. The terms are copied here, so a later edit of the coupon changes nothing.
        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code', 40);
            $table->string('target', 40)->nullable();                   // bookings, subscriptions, or the project's own
            $table->string('order_type', 40);
            $table->unsignedBigInteger('order_id');
            $table->string('reference', 191)->nullable()->index();      // the payment reference, when there is one
            $table->unsignedBigInteger('amount_minor');                 // the order before VAT, before the code
            $table->unsignedBigInteger('discount_minor');               // before VAT
            $table->string('funder', 10);                               // platform | provider
            $table->unsignedBigInteger('platform_minor')->default(0);   // what the customer saved, VAT included, when the platform pays
            $table->unsignedBigInteger('posted_minor')->default(0);     // of platform_minor, what the ledger holds now
            $table->string('vat_rate', 10)->default('0');
            $table->string('currency', 3);
            $table->string('active_key', 80)->nullable()->unique();     // "order_type:order_id" while the use is held; null once given back
            $table->timestamp('confirmed_at')->nullable();              // the order was paid or done
            $table->timestamp('released_at')->nullable();               // the use was given back
            $table->string('release_reason', 40)->nullable();
            $table->timestamps();

            $table->index(['coupon_id', 'user_id']);
            $table->index(['order_type', 'order_id']);
        });

        // How many uses a person holds of a coupon. It is the row that is locked to check the per-person limit: a count
        // over coupon_redemptions with a lock would lock the gap where nothing exists yet, and MySQL then deadlocks
        // two orders that take different codes.
        Schema::create('coupon_user_uses', function (Blueprint $table) {
            $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('used')->default(0);

            $table->primary(['coupon_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_user_uses');
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
    }
};
