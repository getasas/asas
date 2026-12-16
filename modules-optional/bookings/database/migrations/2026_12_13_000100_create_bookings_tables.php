<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a provider offers: a duration and a price before VAT. category_id has no foreign key (categories is optional).
        Schema::create('booking_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('providers')->cascadeOnDelete();
            $table->unsignedBigInteger('category_id')->nullable()->index();
            $table->string('name_ar');
            $table->string('name_en')->nullable();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedBigInteger('price_minor');           // before VAT, in the project currency
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['provider_id', 'is_active']);
        });

        // Working intervals per weekday (0 = Sunday ... 6 = Saturday). Two rows on one day = a break between them.
        Schema::create('booking_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('providers')->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('opens');
            $table->time('closes');
            $table->timestamps();

            $table->index(['provider_id', 'weekday']);
        });

        Schema::create('booking_days_off', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('providers')->cascadeOnDelete();
            $table->date('date');
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->unique(['provider_id', 'date']);
        });

        Schema::create('booking_provider_settings', function (Blueprint $table) {
            $table->foreignId('provider_id')->primary()->constrained('providers')->cascadeOnDelete();
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('providers')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->string('payment_mode', 10);                  // none | at-venue | online, as it was when booked
            $table->dateTime('starts_at');                       // UTC
            $table->dateTime('ends_at');                         // UTC
            $table->dateTime('blocks_until');                    // ends_at plus the buffer: the slot is taken until here
            $table->unsignedSmallInteger('duration_minutes');
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal_minor');        // sum of the lines before VAT
            $table->unsignedBigInteger('vat_minor');             // sum of the lines' VAT (VAT per line)
            $table->unsignedBigInteger('total_minor');           // sum of the lines' totals
            $table->unsignedBigInteger('commission_minor')->default(0); // online with split: the platform's gross part
            $table->text('notes')->nullable();
            $table->string('cancelled_by', 10)->nullable();     // customer | provider | admin | system (also for a rejection: provider)
            $table->text('reason')->nullable();                  // why it was rejected or cancelled
            $table->string('payment_reference')->nullable()->index(); // payments.reference
            $table->boolean('release_pending')->default(false);  // the money still has to be voided or refunded
            $table->dateTime('hold_expires_at')->nullable();
            $table->dateTime('requested_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['provider_id', 'starts_at']);
            $table->index(['customer_id', 'starts_at']);
            $table->index(['status', 'hold_expires_at']);
            $table->index(['release_pending']);
        });

        // A snapshot of each booked service: later edits of the service never rewrite a booking.
        Schema::create('booking_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->unsignedBigInteger('service_id')->nullable()->index();
            $table->string('name_ar');
            $table->string('name_en')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedBigInteger('price_minor');           // before VAT
            $table->string('vat_rate', 8);
            $table->unsignedBigInteger('vat_minor');
            $table->unsignedBigInteger('total_minor');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_items');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('booking_provider_settings');
        Schema::dropIfExists('booking_days_off');
        Schema::dropIfExists('booking_hours');
        Schema::dropIfExists('booking_services');
    }
};
