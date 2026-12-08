<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['solicitud_transportes', 'solicitudes_combustible', 'solicitudes_mantenimiento'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'solicitada_para')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->string('solicitada_para', 255)->nullable()->after('solicitante_id');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['solicitud_transportes', 'solicitudes_combustible', 'solicitudes_mantenimiento'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'solicitada_para')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('solicitada_para');
                });
            }
        }
    }
};
