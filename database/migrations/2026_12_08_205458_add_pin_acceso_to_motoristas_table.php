<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('motoristas') && ! Schema::hasColumn('motoristas', 'pin_acceso')) {
            Schema::table('motoristas', function (Blueprint $table) {
                $table->string('pin_acceso', 20)->nullable()->after('telefono');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('motoristas') && Schema::hasColumn('motoristas', 'pin_acceso')) {
            Schema::table('motoristas', function (Blueprint $table) {
                $table->dropColumn('pin_acceso');
            });
        }
    }
};
