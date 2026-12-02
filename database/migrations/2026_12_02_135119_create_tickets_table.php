<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();

            $table->foreignId('booking_item_id')
                ->constrained('booking_items')
                ->restrictOnDelete();

            $table->string('ticket_code', 100)->unique();

            $table->string('attendee_name')->nullable();

            $table->string('attendee_email')->nullable();

            $table->string('status', 30)->default('active');

            $table->timestamp('checked_in_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
