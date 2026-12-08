<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_types', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->nullable()->unique();

            $table->foreignId('event_id')
                ->constrained('events')
                ->cascadeOnDelete();

            $table->string('name');
            $table->text('description')->nullable();

            $table->unsignedBigInteger('price');

            $table->unsignedInteger('capacity');

            $table->unsignedInteger('reserved_quantity')
                ->default(0);

            $table->dateTime('sales_start_at');
            $table->dateTime('sales_end_at');

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(['event_id', 'name']);

            $table->index(['event_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_types');
    }
};
