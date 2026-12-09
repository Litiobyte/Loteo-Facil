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
        Schema::table('collections', function (Blueprint $table) {
            $table->string('confirmation_status', 20)->default('confirmed')->after('status')->index();
            $table->boolean('submitted_by_owner')->default(false)->after('confirmation_status')->index();
            $table->text('rejection_reason')->nullable()->after('submitted_by_owner');
            $table->foreignId('reviewed_by')->nullable()->after('rejection_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropIndex(['confirmation_status']);
            $table->dropIndex(['submitted_by_owner']);
            $table->dropColumn(['confirmation_status', 'submitted_by_owner', 'rejection_reason', 'reviewed_at']);
        });
    }
};
