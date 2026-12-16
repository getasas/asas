<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The ledger owner of a split destination: one row per gateway destination id (a seller's id at the gateway).
        // The link to the project's own seller model is optional and can be set later: the ledger keeps pointing at this row.
        Schema::create('payment_destinations', function (Blueprint $table) {
            $table->id();
            $table->string('driver', 40);
            $table->string('destination', 191);
            $table->nullableMorphs('owner');
            $table->timestamps();

            $table->unique(['driver', 'destination']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_destinations');
    }
};
