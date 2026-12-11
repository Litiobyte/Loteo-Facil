<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('propietarios')->select(['id', 'telefono'])->orderBy('id')->chunkById(500, function ($owners): void {
            foreach ($owners as $owner) {
                if ($owner->telefono !== null && ! preg_match('/\A\+?[0-9]{1,15}\z/', $owner->telefono)) {
                    throw new RuntimeException('Existen teléfonos de propietarios incompatibles: corrija su formato (hasta 15 dígitos, + inicial opcional) antes de migrar. No se han truncado datos.');
                }
            }
        });

        Schema::table('propietarios', function (Blueprint $table): void {
            $table->string('telefono', 16)->nullable()->change();
        });

        if (DB::getDriverName() === 'sqlite') {
            foreach (['insert', 'update'] as $event) {
                DB::unprepared("CREATE TRIGGER propietarios_telefono_{$event}
                    BEFORE {$event} ON propietarios
                    WHEN NEW.telefono IS NOT NULL AND NOT (
                        instr(NEW.telefono, char(0)) = 0
                        AND length(CASE WHEN substr(NEW.telefono, 1, 1) = '+' THEN substr(NEW.telefono, 2) ELSE NEW.telefono END) BETWEEN 1 AND 15
                        AND (CASE WHEN substr(NEW.telefono, 1, 1) = '+' THEN substr(NEW.telefono, 2) ELSE NEW.telefono END) NOT GLOB '*[^0-9]*'
                    )
                    BEGIN SELECT RAISE(ABORT, 'propietarios_telefono_format_check'); END");
            }
        } elseif (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE propietarios ADD CONSTRAINT propietarios_telefono_format_check CHECK (telefono IS NULL OR (telefono ~ '^[+]?[0-9]{1,15}$' AND telefono !~ '[^0-9+]'))");
        } else {
            DB::statement("ALTER TABLE propietarios ADD CONSTRAINT propietarios_telefono_format_check CHECK (telefono IS NULL OR (telefono REGEXP '^[+]?[0-9]{1,15}$' AND telefono NOT REGEXP '[^0-9+]'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS propietarios_telefono_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS propietarios_telefono_update');
        } elseif (in_array(DB::getDriverName(), ['pgsql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE propietarios DROP CONSTRAINT propietarios_telefono_format_check');
        } else {
            DB::statement('ALTER TABLE propietarios DROP CHECK propietarios_telefono_format_check');
        }

        Schema::table('propietarios', function (Blueprint $table): void {
            $table->string('telefono')->nullable()->change();
        });
    }
};
