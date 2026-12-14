<?php

namespace App\Domain\Users\Services;

use App\Models\Propietario;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Prepara la eliminacion de una cuenta de usuario desvinculando las
 * referencias restrictivas: el perfil propietario conserva su historial
 * financiero (solo pierde el acceso al portal) y las referencias de autoria
 * (created_by, uploaded_by, etc.) se anulan para permitir la baja.
 */
class UserDeletionService
{
    /**
     * Tablas y columnas con FK restrictiva hacia users, sin contar propietarios.
     *
     * @var array<string, list<string>>
     */
    private const AUTHORED_REFERENCES = [
        'communications' => ['created_by', 'published_by'],
        'communication_recipients' => ['last_retried_by'],
        'community_setting_revisions' => ['created_by'],
        'data_imports' => ['user_id'],
        'documents' => ['uploaded_by'],
        'historical_adjustment_allocations' => ['authorized_by'],
        'historical_adjustments' => ['authorized_by'],
        'share_contributions' => ['created_by'],
        'share_movements' => ['created_by'],
    ];

    /**
     * Desvincula las referencias a la cuenta que impiden su eliminacion.
     */
    public function detachReferences(User $user): void
    {
        DB::transaction(function () use ($user): void {
            Propietario::query()
                ->where('user_id', $user->getKey())
                ->update(['user_id' => null]);

            foreach (self::AUTHORED_REFERENCES as $table => $columns) {
                foreach ($columns as $column) {
                    DB::table($table)
                        ->where($column, $user->getKey())
                        ->update([$column => null]);
                }
            }
        });
    }
}
