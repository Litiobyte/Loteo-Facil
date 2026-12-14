<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permite desanclar las referencias restrictivas hacia users al eliminar una
 * cuenta: convierte en nullable las columnas de autoria y propietarios.user_id,
 * conservando la FK con ON DELETE RESTRICT.
 */
return new class extends Migration
{
    /**
     * Tablas y columnas que referencian users.id con FK restrictiva NOT NULL.
     *
     * @var array<string, string>
     */
    private const TARGETS = [
        'propietarios' => 'user_id',
        'communications' => 'created_by',
        'community_setting_revisions' => 'created_by',
        'data_imports' => 'user_id',
        'documents' => 'uploaded_by',
        'historical_adjustment_allocations' => 'authorized_by',
        'historical_adjustments' => 'authorized_by',
        'share_contributions' => 'created_by',
        'share_movements' => 'created_by',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::TARGETS as $table => $column) {
            Schema::table($table, function (Blueprint $table) use ($column): void {
                $table->dropForeign([$column]);
                $table->unsignedBigInteger($column)->nullable()->change();
                $table->foreign($column)->references('id')->on('users')->restrictOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No se restablece NOT NULL porque las filas ya anuladas no podrian
        // recuperarse; las FK restrictivas se conservan tal como quedaron.
    }
};
