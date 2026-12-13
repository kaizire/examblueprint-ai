<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('grade_level')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['subject_id', 'name']);
        });

        Schema::create('learning_objectives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description');
            $table->timestamps();
        });

        Schema::create('uploaded_examinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('file_path');
            $table->string('file_type', 10);
            $table->string('status')->default('analyzed');
            $table->timestamps();
        });

        Schema::create('examination_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploaded_examination_id')->constrained()->cascadeOnDelete();
            $table->text('question_text');
            $table->string('topic')->nullable();
            $table->text('learning_objective')->nullable();
            $table->string('difficulty')->nullable();
            $table->string('question_type')->nullable();
            $table->json('issues')->nullable();
            $table->timestamps();
        });

        Schema::create('examination_blueprints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->json('recommendations')->nullable();
            $table->timestamps();
        });

        Schema::create('blueprint_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examination_blueprint_id')->constrained()->cascadeOnDelete();
            $table->string('topic');
            $table->text('learning_objective')->nullable();
            $table->unsignedSmallInteger('question_count');
            $table->string('difficulty')->default('Moderate');
            $table->string('question_type')->default('Multiple Choice');
            $table->timestamps();
        });

        Schema::create('generated_examinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('subject_name');
            $table->string('grade_level')->nullable();
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('time_limit')->nullable();
            $table->string('status')->default('draft');
            $table->timestamps();
        });

        Schema::create('generated_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('generated_examination_id')->constrained()->cascadeOnDelete();
            $table->text('question_text');
            $table->json('choices')->nullable();
            $table->text('correct_answer')->nullable();
            $table->text('explanation')->nullable();
            $table->string('topic')->nullable();
            $table->text('learning_objective')->nullable();
            $table->string('difficulty')->default('Moderate');
            $table->string('question_type')->default('Multiple Choice');
            $table->unsignedSmallInteger('position')->default(1);
            $table->timestamps();
        });

        Schema::create('ai_analysis_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploaded_examination_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('total_questions')->default(0);
            $table->json('topic_distribution')->nullable();
            $table->json('difficulty_distribution')->nullable();
            $table->json('objective_coverage')->nullable();
            $table->json('missing_topics')->nullable();
            $table->json('duplicates')->nullable();
            $table->json('issues')->nullable();
            $table->text('balance_summary')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_analysis_report_id')->constrained()->cascadeOnDelete();
            $table->text('recommendation');
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('examination_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('item_type');
            $table->unsignedBigInteger('item_id');
            $table->string('action');
            $table->timestamps();
            $table->index(['item_type', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examination_history');
        Schema::dropIfExists('ai_recommendations');
        Schema::dropIfExists('ai_analysis_reports');
        Schema::dropIfExists('generated_questions');
        Schema::dropIfExists('generated_examinations');
        Schema::dropIfExists('blueprint_topics');
        Schema::dropIfExists('examination_blueprints');
        Schema::dropIfExists('examination_questions');
        Schema::dropIfExists('uploaded_examinations');
        Schema::dropIfExists('learning_objectives');
        Schema::dropIfExists('topics');
        Schema::dropIfExists('subjects');
    }
};
