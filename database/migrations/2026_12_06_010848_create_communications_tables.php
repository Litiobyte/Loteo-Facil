<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('communications', function (Blueprint $table) {
            $table->id();
            $table->string('kind');
            $table->string('subject');
            $table->text('body');
            $table->string('status')->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
        Schema::create('communication_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('communication_id')->constrained()->restrictOnDelete();
            $table->foreignId('propietario_id')->constrained('propietarios')->restrictOnDelete();
            $table->string('email')->nullable();
            $table->string('status')->default('pending')->index();
            $table->string('token', 64)->nullable()->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->unsignedInteger('open_count')->default(0);
            $table->text('error')->nullable();
            $table->foreignId('last_retried_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('last_retried_at')->nullable();
            $table->timestamps();
            $table->unique(['communication_id', 'propietario_id']);
        });
        Schema::create('communication_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipient_id')->constrained('communication_recipients')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->timestamps();
            $table->unique(['recipient_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('communication_reads');
        Schema::dropIfExists('communication_recipients');
        Schema::dropIfExists('communications');
    }
};
