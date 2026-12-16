<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('providers')->cascadeOnDelete();
            $table->string('name_ar');
            $table->string('name_en')->nullable();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->string('discount_type', 10);                       // percent | fixed
            $table->unsignedSmallInteger('percent_bp')->nullable();   // percent in hundredths (1250 = 12.5%)
            $table->unsignedBigInteger('amount_minor')->nullable();   // fixed: minor units off each service line, before VAT
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('is_active')->default(true);              // the provider's own switch
            $table->string('status', 12)->default('pending');         // pending | active | rejected | disabled (the admin's gate)
            $table->string('reject_reason', 500)->nullable();
            $table->unsignedInteger('max_uses')->nullable();          // bookings that may use it; null = no limit
            $table->timestamps();
            $table->softDeletes();

            $table->index(['provider_id', 'status']);
            $table->index(['status', 'starts_at', 'ends_at']);
        });

        Schema::create('offer_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
            $table->unsignedBigInteger('service_id');                 // booking_services.id (no foreign key: bookings owns that table)
            $table->unique(['offer_id', 'service_id']);
            $table->index('service_id');
        });

        // One row per booking that used an offer. The count of rows with released_at null is the offer's uses; there is no counter column to drift.
        Schema::create('offer_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('discount_minor');             // all lines of the booking this offer lowered
            $table->timestamp('released_at')->nullable();             // the booking was cancelled or rejected: the use is given back
            $table->timestamps();
            $table->unique(['offer_id', 'booking_id']);
            $table->index('booking_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_redemptions');
        Schema::dropIfExists('offer_services');
        Schema::dropIfExists('offers');
    }
};
