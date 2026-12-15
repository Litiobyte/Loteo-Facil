<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Regla: sin vencimiento explícito el gasto vence de inmediato (due_date = expense_date).
     * Rellena gastos existentes y los cobros de distribución asociados; los cobros de
     * apertura y consolidación no tienen gasto y conservan su propia temporalidad.
     */
    public function up(): void
    {
        DB::statement('UPDATE expenses SET due_date = expense_date WHERE due_date IS NULL');
        DB::statement(<<<'SQL'
            UPDATE partner_charges
            SET due_date = (SELECT e.expense_date FROM expenses e WHERE e.id = partner_charges.expense_id)
            WHERE due_date IS NULL AND expense_id IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        throw new LogicException('El relleno de vencimiento inmediato no se revierte; los vencimientos explícitos y la semántica del módulo dependen de él.');
    }
};
