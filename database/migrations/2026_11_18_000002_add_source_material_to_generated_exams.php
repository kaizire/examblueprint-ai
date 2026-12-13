<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generated_examinations', function (Blueprint $table) {
            $table->json('source_context')->nullable();
        });

        Schema::table('generated_questions', function (Blueprint $table) {
            $table->text('source_basis')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('generated_questions', function (Blueprint $table) {
            $table->dropColumn('source_basis');
        });

        Schema::table('generated_examinations', function (Blueprint $table) {
            $table->dropColumn('source_context');
        });
    }
};
