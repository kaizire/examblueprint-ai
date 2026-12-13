<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examination_blueprints', function (Blueprint $table) {
            $table->text('balance_summary')->nullable()->after('recommendations');
        });
    }

    public function down(): void
    {
        Schema::table('examination_blueprints', function (Blueprint $table) {
            $table->dropColumn('balance_summary');
        });
    }
};
