<?php

namespace Tests\Feature;

use App\Models\GeneratedExamination;
use App\Models\ExaminationQuestion;
use App\Models\ExamResultAnalysis;
use App\Models\UploadedExamination;
use App\Mail\EmailVerificationCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExamWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_can_generate_review_edit_and_download_an_exam(): void
    {
        config()->set('services.gemini.key', 'test-key');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['questions' => [
                ['question_text' => 'Which value solves x + 3 = 7?', 'choices' => ['2', '4'], 'correct_answer' => '4', 'explanation' => 'Subtract 3 from both sides.', 'topic' => 'Algebra', 'learning_objective' => 'Solve equations', 'source_basis' => "A variable represents an\nunknown value.", 'difficulty' => 'Easy', 'question_type' => 'Multiple Choice'],
                ['question_text' => 'Explain how to solve 2x = 10.', 'choices' => [], 'correct_answer' => 'Divide both sides by 2.', 'explanation' => 'This isolates x.', 'topic' => 'Algebra', 'learning_objective' => 'Solve equations', 'source_basis' => 'Divide both sides by the same number', 'difficulty' => 'Moderate', 'question_type' => 'Short Answer'],
            ]])]]]]],
        ])]);

        $teacher = User::factory()->create();
        $response = $this->actingAs($teacher)->post(route('generator.run'), [
            'title' => 'Algebra check-in',
            'subject_name' => 'Mathematics',
            'grade_level' => 'Grade 8',
            'topics' => [
                ['name' => 'Algebra', 'lesson_content' => 'A variable represents an unknown value. Divide both sides by the same number to isolate a variable.'],
            ],
            'objectives' => 'Solve linear equations',
            'question_count' => 2,
            'question_types' => ['Multiple Choice', 'Short Answer'],
            'easy_percent' => 50,
            'moderate_percent' => 50,
            'difficult_percent' => 0,
            'instructions' => 'Show your work.',
            'time_limit' => 30,
        ]);

        $exam = GeneratedExamination::firstOrFail();
        $response->assertRedirect(route('exams.show', $exam));
        $this->assertDatabaseCount('generated_questions', 2);
        $this->assertDatabaseHas('generated_questions', [
            'generated_examination_id' => $exam->id,
            'source_basis' => "A variable represents an\nunknown value.",
        ]);
        $this->assertSame('A variable represents an unknown value. Divide both sides by the same number to isolate a variable.', $exam->source_context['topics'][0]['lesson_content']);
        $this->get(route('exams.show', $exam))->assertOk()->assertSee('Algebra check-in')->assertSee('Lesson source used')->assertSee('A variable represents an')->assertSee('unknown value.');
        Http::assertSent(fn ($request) => str_contains($request->body(), 'A variable represents an unknown value') && str_contains($request->body(), 'source_basis'));
        $this->get(route('exams.print', $exam))->assertOk()->assertSee('Show answer key')->assertSee('A. 2')->assertSee('B. 4')->assertDontSee('Suggested answer:');
        $this->get(route('exams.print', $exam).'?answers=1')->assertSee('Suggested answer:');

        $this->post(route('exams.update', $exam), [
            'title' => 'Algebra check-in revised',
            'status' => 'approved',
            'instructions' => 'Show your work.',
            'questions' => [
                ['id' => $exam->questions()->first()->id, 'question_text' => 'Updated: solve x + 3 = 7.', 'choices' => "A. 2\nB. 4", 'correct_answer' => '4', 'explanation' => 'Subtract 3.', 'topic' => 'Algebra', 'learning_objective' => 'Solve equations'],
            ],
        ])->assertRedirect();
        $this->assertDatabaseCount('generated_questions', 1);
        $this->assertSame(['2', '4'], $exam->questions()->first()->fresh()->choices);
        $this->assertDatabaseHas('generated_examinations', ['id' => $exam->id, 'status' => 'approved']);

        $download = $this->get(route('exams.download', $exam))->assertOk();
        $this->assertStringContainsString('.docx', $download->headers->get('content-disposition'));
        $archive = new \ZipArchive;
        $this->assertSame(true, $archive->open($download->baseResponse->getFile()->getPathname()));
        $this->assertNotFalse($archive->getFromName('word/document.xml'));
        $archive->close();
    }

    public function test_teacher_can_import_anonymized_results_and_review_aggregate_item_analysis(): void
    {
        $teacher = User::factory()->create();
        $exam = $teacher->generatedExaminations()->create([
            'title' => 'Unit assessment',
            'subject_name' => 'Science',
            'status' => 'approved',
        ]);
        $exam->questions()->createMany([
            ['question_text' => 'Question one', 'choices' => ['2', '4'], 'correct_answer' => '2', 'topic' => 'Algebra', 'difficulty' => 'Easy', 'question_type' => 'Multiple Choice', 'position' => 1],
            ['question_text' => 'Question two', 'choices' => ['Mitosis', 'Meiosis'], 'correct_answer' => 'B', 'topic' => 'Cell division', 'difficulty' => 'Moderate', 'question_type' => 'Multiple Choice', 'position' => 2],
        ]);

        $csv = implode("\n", [
            'Student ID;Question 2 response;Class;Question 1 response',
            'learner-001;B;8A;A',
            'learner-002;B;8A;A',
            'learner-003;B;8A;A',
            'learner-004;A;8A;A',
            'learner-005;A;8A;A',
            'learner-006;A;8A;A',
            'learner-007;A;8A;A',
            'learner-008;A;8A;B',
            'learner-009;A;8A;B',
            'learner-010;A;8A;B',
        ]);
        $response = $this->actingAs($teacher)->post(route('exams.results.store', $exam), [
            'name' => 'Period 2 unit assessment',
            'assessment_date' => '2026-11-18',
            'results_file' => UploadedFile::fake()->createWithContent('results.csv', $csv),
        ]);
        $response->assertSessionHasNoErrors();

        $analysis = ExamResultAnalysis::firstOrFail();
        $response->assertRedirect(route('exams.results.show', [$exam, $analysis]));
        $this->assertSame(10, $analysis->respondent_count);
        $this->assertEquals(50.0, $analysis->summary['overall_percent_correct']);
        $this->assertEquals(70.0, $analysis->summary['items'][0]['percent_correct']);
        $this->assertEquals(30.0, $analysis->summary['items'][1]['percent_correct']);
        $this->assertEquals(1.0, $analysis->summary['items'][1]['discrimination_index']);
        $this->assertStringNotContainsString('learner-001', json_encode($analysis->summary));
        $this->get(route('exams.results.show', [$exam, $analysis]))->assertOk()->assertSee('Topic performance')->assertSee('Cell division')->assertSee('Suggested next steps');
        $this->get(route('exams.results.index', $exam))
            ->assertOk()
            ->assertSee('Previous result analyses')
            ->assertSee('Period 2 unit assessment')
            ->assertDontSee('Upload response results')
            ->assertDontSee('resultsUploadForm');

        $otherTeacher = User::factory()->create();
        $this->actingAs($otherTeacher)->get(route('exams.results.index', $exam))->assertNotFound();
        $this->get(route('exams.results.show', [$exam, $analysis]))->assertNotFound();
    }

    public function test_results_import_rejects_responses_not_matching_exam_choices(): void
    {
        $teacher = User::factory()->create();
        $exam = $teacher->generatedExaminations()->create(['title' => 'Quiz', 'subject_name' => 'Math']);
        $exam->questions()->create([
            'question_text' => 'Choose an answer',
            'choices' => ['First', 'Second'],
            'correct_answer' => 'First',
            'position' => 1,
        ]);

        $this->actingAs($teacher)->from(route('exams.results.index', $exam))->post(route('exams.results.store', $exam), [
            'name' => 'Invalid import',
            'results_file' => UploadedFile::fake()->createWithContent('results.csv', "student_code,Q1\nlearner-001,Z"),
        ])->assertRedirect(route('exams.results.index', $exam))->assertSessionHasErrors('results_file');

        $this->assertDatabaseCount('exam_result_analyses', 0);
    }

    public function test_results_import_accepts_long_format_csv_with_question_text(): void
    {
        $teacher = User::factory()->create();
        $exam = $teacher->generatedExaminations()->create(['title' => 'Long-form quiz', 'subject_name' => 'Science']);
        $exam->questions()->createMany([
            ['question_text' => 'Question alpha', 'choices' => ['Red', 'Blue'], 'correct_answer' => 'Red', 'position' => 1],
            ['question_text' => 'Question beta', 'choices' => ['East', 'West'], 'correct_answer' => 'West', 'position' => 2],
        ]);
        $csv = implode("\n", [
            "\xEF\xBB\xBFlearner_code|question_text|response",
            'learner-001|Question alpha|A',
            'learner-001|Question beta|B',
            'learner-002|Question alpha|B',
            'learner-002|Question beta|A',
        ]);

        $response = $this->actingAs($teacher)->post(route('exams.results.store', $exam), [
            'name' => 'Long format import',
            'results_file' => UploadedFile::fake()->createWithContent('results.csv', $csv),
        ]);
        $analysis = ExamResultAnalysis::firstOrFail();

        $response->assertRedirect(route('exams.results.show', [$exam, $analysis]));
        $this->assertSame(2, $analysis->respondent_count);
        $this->assertEquals(50, $analysis->summary['overall_percent_correct']);

        $headerless = $this->post(route('exams.results.store', $exam), [
            'name' => 'Headerless import',
            'results_file' => UploadedFile::fake()->createWithContent('results.csv', "learner-003\tA\tB\nlearner-004\tB\tA"),
        ]);
        $headerlessAnalysis = ExamResultAnalysis::where('name', 'Headerless import')->firstOrFail();
        $headerless->assertRedirect(route('exams.results.show', [$exam, $headerlessAnalysis]));
        $this->assertSame(2, $headerlessAnalysis->respondent_count);
    }

    public function test_teacher_can_preview_and_manually_map_unrecognized_wide_csv_columns(): void
    {
        $teacher = User::factory()->create();
        $exam = $teacher->generatedExaminations()->create(['title' => 'Mapped quiz', 'subject_name' => 'Science']);
        $exam->questions()->createMany([
            ['question_text' => 'Question one', 'choices' => ['Red', 'Blue'], 'correct_answer' => 'Red', 'position' => 1],
            ['question_text' => 'Question two', 'choices' => ['East', 'West'], 'correct_answer' => 'West', 'position' => 2],
        ]);
        $csv = "Email,Export A,Export B,Export C,Item alpha,Item beta\nlearner-001,a,b,c,A,B";
        $file = UploadedFile::fake()->createWithContent('results.csv', $csv);

        $this->actingAs($teacher)
            ->postJson(route('exams.results.preview', $exam), ['results_file' => $file])
            ->assertOk()
            ->assertJsonPath('columns.0', 'Email')
            ->assertJsonPath('columns.4', 'Item alpha')
            ->assertJsonPath('suggested_mapping', null);

        $response = $this->post(route('exams.results.store', $exam), [
            'name' => 'Manually mapped results',
            'manual_mapping' => '1',
            'mapping' => [
                'layout' => 'wide',
                'has_header' => '1',
                'student_column' => '0',
                'question_columns' => ['4', '5'],
            ],
            'results_file' => UploadedFile::fake()->createWithContent('results.csv', $csv),
        ]);
        $analysis = ExamResultAnalysis::where('name', 'Manually mapped results')->firstOrFail();

        $response->assertRedirect(route('exams.results.show', [$exam, $analysis]));
        $this->assertSame(1, $analysis->respondent_count);
        $this->assertEquals(100, $analysis->summary['overall_percent_correct']);
        $this->assertStringNotContainsString('learner-001', json_encode($analysis->summary));
    }

    public function test_teacher_can_manually_map_headerless_long_csv(): void
    {
        $teacher = User::factory()->create();
        $exam = $teacher->generatedExaminations()->create(['title' => 'Long mapped quiz', 'subject_name' => 'Science']);
        $exam->questions()->createMany([
            ['question_text' => 'Question alpha', 'choices' => ['Red', 'Blue'], 'correct_answer' => 'Red', 'position' => 1],
            ['question_text' => 'Question beta', 'choices' => ['East', 'West'], 'correct_answer' => 'West', 'position' => 2],
        ]);

        $response = $this->actingAs($teacher)->post(route('exams.results.store', $exam), [
            'name' => 'Headerless long results',
            'manual_mapping' => '1',
            'mapping' => [
                'layout' => 'long',
                'has_header' => '0',
                'student_column' => '0',
                'question_column' => '1',
                'response_column' => '2',
            ],
            'results_file' => UploadedFile::fake()->createWithContent('results.csv', "learner-001,Q1,A\nlearner-001,Q2,B\nlearner-002,Q1,B\nlearner-002,Q2,A"),
        ]);
        $analysis = ExamResultAnalysis::where('name', 'Headerless long results')->firstOrFail();

        $response->assertRedirect(route('exams.results.show', [$exam, $analysis]));
        $this->assertSame(2, $analysis->respondent_count);
        $this->assertEquals(50, $analysis->summary['overall_percent_correct']);
    }

    public function test_results_import_accepts_utf16le_csv_exports(): void
    {
        $teacher = User::factory()->create();
        $exam = $teacher->generatedExaminations()->create(['title' => 'Encoded quiz', 'subject_name' => 'Math']);
        $exam->questions()->create([
            'question_text' => 'Choose an answer',
            'choices' => ['First', 'Second'],
            'correct_answer' => 'First',
            'position' => 1,
        ]);
        $csv = "\xFF\xFE".mb_convert_encoding("Student ID;Question 1\nlearner-001;A", 'UTF-16LE', 'UTF-8');

        $response = $this->actingAs($teacher)->post(route('exams.results.store', $exam), [
            'name' => 'UTF-16 import',
            'results_file' => UploadedFile::fake()->createWithContent('results.csv', $csv),
        ]);
        $analysis = ExamResultAnalysis::firstOrFail();

        $response->assertRedirect(route('exams.results.show', [$exam, $analysis]));
        $this->assertSame(1, $analysis->respondent_count);
        $this->assertEquals(100, $analysis->summary['overall_percent_correct']);
    }

    public function test_analysis_upload_is_saved_and_report_is_private(): void
    {
        config()->set('services.gemini.key', 'test-key');
        Storage::fake('local');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'questions' => [['question_text' => 'Define a variable.', 'topic' => 'Algebra', 'learning_objective' => 'Identify variables', 'difficulty' => 'Easy', 'question_type' => 'Short Answer', 'issues' => []]],
                'topic_distribution' => ['Algebra' => 100],
                'difficulty_distribution' => ['Easy' => 100, 'Moderate' => 0, 'Difficult' => 0],
                'objective_coverage' => [['objective' => 'Identify variables', 'question_count' => 1]],
                'missing_topics' => [],
                'duplicates' => [],
                'issues' => [],
                'balance_summary' => 'One topic identified.',
                'recommendations' => ['Check the question wording.'],
            ])]]]]],
        ])]);

        $teacher = User::factory()->create();
        $response = $this->actingAs($teacher)->post(route('analyzer.run'), [
            'title' => 'Diagnostic quiz',
            'file' => UploadedFile::fake()->createWithContent('quiz.txt', '1. Define a variable.'),
        ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('uploaded_examinations', ['user_id' => $teacher->id, 'title' => 'Diagnostic quiz']);
        $exam = $teacher->uploadedExaminations()->firstOrFail();
        $response->assertRedirect(route('reports.show', $exam));
        Storage::disk('local')->assertExists($exam->file_path);
        $this->get(route('reports.show', $exam))->assertOk()->assertSee('One topic identified.');

        $otherTeacher = User::factory()->create();
        $this->actingAs($otherTeacher)->get(route('reports.show', $exam))->assertNotFound();
    }

    public function test_only_administrators_can_open_system_management(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.index'))->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.index'))->assertOk()->assertSee('Teacher accounts');
    }

    public function test_registration_requires_email_verification_before_loading_dashboard(): void
    {
        Mail::fake();

        $this->post(route('register.store'), [
            'name' => 'New Teacher',
            'email' => 'new-teacher@example.test',
            'password' => 'secure-pass-123',
            'password_confirmation' => 'secure-pass-123',
        ])->assertRedirect(route('verification.notice'));

        $this->assertDatabaseMissing('users', ['email' => 'new-teacher@example.test']);
        $this->assertGuest();
        $this->get(route('verification.notice'))->assertOk()->assertSee('new-teacher@example.test');

        $verificationCode = null;
        Mail::assertSent(EmailVerificationCode::class, function (EmailVerificationCode $mail) use (&$verificationCode) {
            $verificationCode = $mail->verificationCode;

            return true;
        });
        $pendingRegistration = $this->app['session.store']->get('pending_registration');
        $this->assertNotSame($verificationCode, $pendingRegistration['verification_code_hash']);

        $this->post(route('verification.verify'), ['verification_code' => '000000'])
            ->assertSessionHasErrors('verification_code');
        $this->assertDatabaseMissing('users', ['email' => 'new-teacher@example.test']);

        $this->post(route('verification.verify'), ['verification_code' => $verificationCode])
            ->assertRedirect(route('dashboard'));
        $teacher = User::where('email', 'new-teacher@example.test')->firstOrFail();
        $this->assertSame('teacher', $teacher->role);
        $this->assertNotNull($teacher->email_verified_at);

        $this->actingAs($teacher)->get(route('dashboard'))->assertOk()->assertSee('YOUR TEACHING WORKSPACE');
        $this->get(route('analyzer'))->assertOk()->assertSee('Upload an examination');
        $this->get(route('generator'))->assertOk()->assertSee('How to generate an exam')->assertSee('Add coverage')->assertSee('#coverage-objectives')->assertSee('Question mix')->assertSee('Lesson content');
        $this->get(route('history'))->assertOk()->assertSee('Generated examinations');
        $this->get(route('subjects'))->assertOk()->assertSee('Add a subject');
        $this->get(route('blueprints'))->assertOk()->assertSee('Create a blueprint');
    }

    public function test_unverified_users_must_verify_before_login_and_can_resend_the_code(): void
    {
        Mail::fake();
        $teacher = User::factory()->unverified()->create();

        $this->post(route('login.store'), [
            'email' => $teacher->email,
            'password' => 'password',
        ])->assertRedirect(route('verification.notice'));
        $this->assertGuest();

        $this->post(route('verification.resend'))->assertRedirect(route('verification.notice'));

        $verificationCode = null;
        Mail::assertSent(EmailVerificationCode::class, function (EmailVerificationCode $mail) use (&$verificationCode) {
            $verificationCode = $mail->verificationCode;

            return true;
        });

        $this->post(route('verification.verify'), ['verification_code' => $verificationCode])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($teacher);
        $this->assertNotNull($teacher->fresh()->email_verified_at);
    }

    public function test_expired_email_verification_code_is_rejected_and_cleared(): void
    {
        Mail::fake();

        $this->post(route('register.store'), [
            'name' => 'New Teacher',
            'email' => 'expired-code@example.test',
            'password' => 'secure-pass-123',
            'password_confirmation' => 'secure-pass-123',
        ]);

        $verificationCode = null;
        Mail::assertSent(EmailVerificationCode::class, function (EmailVerificationCode $mail) use (&$verificationCode) {
            $verificationCode = $mail->verificationCode;

            return true;
        });
        $pendingRegistration = $this->app['session.store']->get('pending_registration');
        $pendingRegistration['verification_expires_at'] = now()->subMinute()->timestamp;
        $this->withSession(['pending_registration' => $pendingRegistration]);

        $this->post(route('verification.verify'), ['verification_code' => $verificationCode])
            ->assertSessionHasErrors('verification_code');
        $this->assertDatabaseMissing('users', ['email' => 'expired-code@example.test']);
        $pendingRegistration = $this->app['session.store']->get('pending_registration');
        $this->assertNull($pendingRegistration['verification_code_hash']);
    }

    public function test_blueprint_is_persisted_with_calculated_topic_weights_and_ai_review(): void
    {
        config()->set('services.gemini.key', 'test-key');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'recommendations' => ['Revisit the topic weighting against instructional time.'],
                'balance_summary' => 'The distribution gives one topic three quarters of the questions.',
            ])]]]]],
        ])]);

        $teacher = User::factory()->create();
        $this->actingAs($teacher)->post(route('blueprints.store'), [
            'title' => 'Algebra blueprint',
            'topics' => [
                ['topic' => 'Expressions', 'learning_objective' => 'Simplify', 'question_count' => 3, 'difficulty' => 'Easy', 'question_type' => 'Multiple Choice'],
                ['topic' => 'Equations', 'learning_objective' => 'Solve', 'question_count' => 1, 'difficulty' => 'Moderate', 'question_type' => 'Short Answer'],
            ],
        ])->assertRedirect(route('blueprints'));

        $blueprint = $teacher->blueprints()->with('topics')->firstOrFail();
        $this->assertCount(2, $blueprint->topics);
        $this->assertSame('The distribution gives one topic three quarters of the questions.', $blueprint->balance_summary);
        $this->assertDatabaseHas('blueprint_topics', ['examination_blueprint_id' => $blueprint->id, 'topic' => 'Expressions', 'question_count' => 3]);
        $this->get(route('blueprints'))->assertOk()->assertSee('75%')->assertSee('three quarters');
    }

    public function test_teacher_can_regenerate_only_a_question_from_their_own_exam(): void
    {
        config()->set('services.gemini.key', 'test-key');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['questions' => [[
                'question_text' => 'A revised prompt about variables?',
                'choices' => ['x', 'y'],
                'correct_answer' => 'x',
                'explanation' => 'The variable is represented by x.',
                'topic' => 'Algebra',
                'learning_objective' => 'Identify variables',
                'source_basis' => 'A variable represents an unknown value.',
                'difficulty' => 'Easy',
                'question_type' => 'Multiple Choice',
            ]]])]]]]],
        ])]);

        $teacher = User::factory()->create();
        $exam = $teacher->generatedExaminations()->create([
            'title' => 'Variables',
            'subject_name' => 'Math',
            'source_context' => ['topics' => [['name' => 'Algebra', 'lesson_content' => 'A variable represents an unknown value.']]],
        ]);
        $question = $exam->questions()->create(['question_text' => 'Old question', 'correct_answer' => 'x', 'topic' => 'Algebra', 'learning_objective' => 'Identify variables', 'difficulty' => 'Easy', 'question_type' => 'Multiple Choice', 'position' => 1]);
        $this->actingAs($teacher)->post(route('exams.questions.regenerate', [$exam, $question]))->assertRedirect();
        $this->assertSame('A revised prompt about variables?', $question->fresh()->question_text);
        $this->assertSame('A variable represents an unknown value.', $question->fresh()->source_basis);

        $otherExam = User::factory()->create()->generatedExaminations()->create(['title' => 'Other exam', 'subject_name' => 'Math']);
        $this->post(route('exams.questions.regenerate', [$exam, $otherExam->questions()->create(['question_text' => 'Private', 'correct_answer' => 'x', 'position' => 1])]))->assertNotFound();
    }

    public function test_topic_fit_suggestion_waits_for_teacher_to_save_the_replacement(): void
    {
        config()->set('services.gemini.key', 'test-key');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'status' => 'unrelated',
                'reason' => 'The question tests geometry, not variables.',
                'replacement' => [
                    'question_text' => 'Which symbol represents an unknown value?',
                    'choices' => ['x', '7'],
                    'correct_answer' => 'x',
                    'explanation' => 'A variable represents an unknown value.',
                    'topic' => 'Algebra',
                    'learning_objective' => 'Identify variables',
                    'source_basis' => 'A variable represents an unknown value.',
                    'difficulty' => 'Easy',
                    'question_type' => 'Multiple Choice',
                ],
            ])]]]]],
        ])]);

        $teacher = User::factory()->create();
        $exam = $teacher->generatedExaminations()->create([
            'title' => 'Variables',
            'subject_name' => 'Math',
            'source_context' => ['topics' => [['name' => 'Algebra', 'lesson_content' => 'A variable represents an unknown value.']]],
        ]);
        $question = $exam->questions()->create([
            'question_text' => 'Find the area of a circle.',
            'choices' => ['x', '7'],
            'correct_answer' => 'x',
            'topic' => 'Algebra',
            'learning_objective' => 'Identify variables',
            'difficulty' => 'Easy',
            'question_type' => 'Multiple Choice',
            'position' => 1,
        ]);

        $suggestionResponse = $this->actingAs($teacher)->postJson(route('exams.questions.topic-fit', [$exam, $question]), [
            'question_text' => $question->question_text,
            'choices' => "x\n7",
            'correct_answer' => 'x',
            'explanation' => '',
            'topic' => 'Algebra',
            'learning_objective' => 'Identify variables',
        ]);
        $suggestionResponse->assertOk()
            ->assertJsonPath('status', 'unrelated')
            ->assertJsonPath('replacement.question_text', 'Which symbol represents an unknown value?');
        $this->assertSame('Find the area of a circle.', $question->fresh()->question_text);

        $this->post(route('exams.update', $exam), [
            'title' => 'Variables',
            'status' => 'draft',
            'questions' => [[
                'id' => $question->id,
                'question_text' => 'Which symbol represents an unknown value?',
                'choices' => "x\n7",
                'correct_answer' => 'x',
                'explanation' => 'A variable represents an unknown value.',
                'topic' => 'Algebra',
                'learning_objective' => 'Identify variables',
                'source_basis' => 'A variable represents an unknown value.',
            ]],
        ])->assertRedirect();
        $this->assertSame('Which symbol represents an unknown value?', $question->fresh()->question_text);
        $this->assertSame('A variable represents an unknown value.', $question->fresh()->source_basis);
    }

    public function test_generator_rejects_an_invalid_difficulty_total_before_calling_gemini(): void
    {
        config()->set('services.gemini.key', 'test-key');
        Http::fake();

        $this->actingAs(User::factory()->create())->from(route('generator'))->post(route('generator.run'), [
            'title' => 'Invalid mix',
            'subject_name' => 'Science',
            'topics' => [['name' => 'Energy', 'lesson_content' => 'Energy changes form but cannot be created or destroyed.']],
            'objectives' => 'Describe energy',
            'question_count' => 2,
            'question_types' => ['Multiple Choice'],
            'easy_percent' => 30,
            'moderate_percent' => 30,
            'difficult_percent' => 30,
        ])->assertRedirect(route('generator'))->assertSessionHasErrors('difficulty');

        Http::assertNothingSent();
        $this->assertDatabaseCount('generated_examinations', 0);
    }

    public function test_generator_rejects_a_source_quote_not_found_in_the_lesson(): void
    {
        config()->set('services.gemini.key', 'test-key');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['questions' => [[
                'question_text' => 'What is energy?',
                'choices' => [],
                'correct_answer' => 'Energy is a concept.',
                'explanation' => 'This claim is unsupported.',
                'topic' => 'Energy',
                'learning_objective' => 'Describe energy',
                'source_basis' => 'Unsupported source quotation',
                'difficulty' => 'Easy',
                'question_type' => 'Short Answer',
            ]]])]]]]],
        ])]);

        $this->actingAs(User::factory()->create())->from(route('generator'))->post(route('generator.run'), [
            'title' => 'Energy check',
            'subject_name' => 'Science',
            'topics' => [['name' => 'Energy', 'lesson_content' => 'Energy changes form but cannot be created or destroyed.']],
            'objectives' => 'Describe energy',
            'question_count' => 1,
            'question_types' => ['Short Answer'],
            'easy_percent' => 100,
            'moderate_percent' => 0,
            'difficult_percent' => 0,
        ])->assertRedirect(route('generator'))->assertSessionHasErrors([
            'ai' => 'Gemini returned a question whose source quotation does not match the lesson content. No exam was saved; please retry.',
        ]);

        $this->assertDatabaseCount('generated_examinations', 0);
    }

    public function test_generator_reports_an_unavailable_gemini_model(): void
    {
        config()->set('services.gemini.key', 'test-key');
        config()->set('services.gemini.model', 'gemini-2.8-flash');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'error' => ['message' => 'Model not found'],
        ], 404)]);

        $this->actingAs(User::factory()->create())->from(route('generator'))->post(route('generator.run'), [
            'title' => 'Valid form',
            'subject_name' => 'Science',
            'topics' => [['name' => 'Energy', 'lesson_content' => 'Energy changes form but cannot be created or destroyed.']],
            'objectives' => 'Describe energy',
            'question_count' => 1,
            'question_types' => ['Multiple Choice'],
            'easy_percent' => 100,
            'moderate_percent' => 0,
            'difficult_percent' => 0,
        ])->assertRedirect(route('generator'))->assertSessionHasErrors([
            'ai' => 'Gemini model "gemini-2.8-flash" was not found. Set GEMINI_MODEL to a model available to your API key (for example, gemini-3.5-flash-lite), then run php artisan config:clear.',
        ]);
    }

    public function test_teacher_can_edit_and_decide_on_an_analysis_recommendation(): void
    {
        $teacher = User::factory()->create();
        $exam = $teacher->uploadedExaminations()->create(['title' => 'Quiz', 'file_path' => 'examinations/quiz.txt', 'file_type' => 'txt']);
        $report = $exam->report()->create(['total_questions' => 1]);
        $recommendation = $report->recommendations()->create(['recommendation' => 'Increase ecology coverage.']);

        $this->actingAs($teacher)->patch(route('recommendations.update', $recommendation), [
            'recommendation' => 'Add one ecology question.',
            'status' => 'accepted',
        ])->assertRedirect();

        $this->assertDatabaseHas('ai_recommendations', ['id' => $recommendation->id, 'recommendation' => 'Add one ecology question.', 'status' => 'accepted']);
    }

    public function test_analysis_report_can_suggest_and_accept_a_topic_aligned_question_alternative(): void
    {
        config()->set('services.gemini.key', 'test-key');
        Storage::fake('local');
        $sourceText = 'Cell membranes regulate transport between the cell and its surroundings.';
        Storage::disk('local')->put('examinations/cell-quiz.txt', $sourceText);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'status' => 'unrelated',
                'reason' => 'The question tests planetary motion, not cell transport.',
                'replacement' => [
                    'question_text' => 'How do cell membranes regulate movement between a cell and its surroundings?',
                    'source_basis' => 'Cell membranes regulate transport',
                ],
            ])]]]]],
        ])]);

        $teacher = User::factory()->create();
        $subject = $teacher->subjects()->create(['name' => 'Biology']);
        $subject->topics()->create(['name' => 'Cell transport']);
        $subject->objectives()->create(['description' => 'Explain membrane transport']);
        $exam = $teacher->uploadedExaminations()->create([
            'title' => 'Cell quiz',
            'subject_id' => $subject->id,
            'file_path' => 'examinations/cell-quiz.txt',
            'file_type' => 'txt',
        ]);
        $question = $exam->questions()->create([
            'question_text' => 'Explain how planets orbit the sun.',
            'topic' => 'Cell transport',
            'learning_objective' => 'Explain membrane transport',
            'difficulty' => 'Moderate',
            'question_type' => 'Short Answer',
        ]);
        $report = $exam->report()->create([
            'total_questions' => 1,
            'issues' => [['question' => $question->question_text, 'issue' => 'The item may be out of scope.']],
            'duplicates' => [['questions' => [$question->question_text, 'Another item'], 'reason' => 'Similar wording.']],
        ]);

        $this->actingAs($teacher)->get(route('reports.show', $exam))
            ->assertOk()
            ->assertSee('Check topic fit')
            ->assertSee('original uploaded file is unchanged');
        $this->postJson(route('reports.questions.topic-fit', [$exam, $question]))
            ->assertOk()
            ->assertJsonPath('status', 'unrelated')
            ->assertJsonPath('replacement.question_text', 'How do cell membranes regulate movement between a cell and its surroundings?');
        $this->assertSame('Explain how planets orbit the sun.', $question->fresh()->question_text);

        $this->patchJson(route('reports.questions.replace', [$exam, $question]), [
            'question_text' => 'How do cell membranes regulate movement between a cell and its surroundings?',
        ])->assertOk()
            ->assertJsonPath('message', 'Alternative saved to this analysis. The original uploaded file is unchanged.');

        $this->assertSame('How do cell membranes regulate movement between a cell and its surroundings?', $question->fresh()->question_text);
        $this->assertSame([], $report->fresh()->issues);
        $this->assertSame([], $report->fresh()->duplicates);
        $this->assertSame($sourceText, Storage::disk('local')->get('examinations/cell-quiz.txt'));

        $otherTeacher = User::factory()->create();
        $this->actingAs($otherTeacher)->postJson(route('reports.questions.topic-fit', [$exam, $question]))->assertNotFound();
    }

    public function test_analysis_report_can_check_all_question_topics_in_one_ai_request(): void
    {
        config()->set('services.gemini.key', 'test-key');
        Storage::fake('local');
        $sourceText = 'Cell membranes regulate transport between the cell and its surroundings.';
        Storage::disk('local')->put('examinations/cell-quiz.txt', $sourceText);
        $teacher = User::factory()->create();
        $exam = $teacher->uploadedExaminations()->create([
            'title' => 'Cell quiz',
            'file_path' => 'examinations/cell-quiz.txt',
            'file_type' => 'txt',
        ]);
        $firstQuestion = $exam->questions()->create([
            'question_text' => 'Describe membrane transport.',
            'topic' => 'Cell transport',
            'learning_objective' => 'Explain membrane transport',
            'position' => 1,
        ]);
        $secondQuestion = $exam->questions()->create([
            'question_text' => 'Explain how planets orbit.',
            'topic' => 'Cell transport',
            'learning_objective' => 'Explain membrane transport',
            'position' => 2,
        ]);
        $exam->report()->create(['total_questions' => 2]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'results' => [
                    ['question_id' => $firstQuestion->id, 'status' => 'aligned', 'reason' => 'This tests membrane transport.', 'replacement' => null],
                    ['question_id' => $secondQuestion->id, 'status' => 'unrelated', 'reason' => 'This tests planetary motion.', 'replacement' => [
                        'question_text' => 'How do cell membranes regulate movement?',
                        'source_basis' => 'Cell membranes regulate transport',
                    ]],
                ],
            ])]]]]],
        ])]);

        $this->actingAs($teacher)->get(route('reports.show', $exam))
            ->assertOk()
            ->assertSee('Check all topic fits');
        $bulkResponse = $this->postJson(route('reports.questions.topic-fit-all', $exam));
        $bulkResponse
            ->assertOk()
            ->assertJsonCount(2, 'results')
            ->assertJsonPath('results.0.question_id', $firstQuestion->id)
            ->assertJsonPath('results.0.status', 'aligned')
            ->assertJsonPath('results.1.question_id', $secondQuestion->id)
            ->assertJsonPath('results.1.replacement.question_text', 'How do cell membranes regulate movement?');

        $this->postJson(route('reports.questions.topic-fit-download', $exam), [
            'results' => $bulkResponse->json('results'),
        ])->assertOk()->assertDownload('cell-quiz-topic-fit-check.docx');

        $this->assertSame('Explain how planets orbit.', $secondQuestion->fresh()->question_text);
        $this->assertCount(1, Http::recorded());
    }

    public function test_subject_owner_can_replace_curriculum_topics_and_objectives(): void
    {
        $teacher = User::factory()->create();
        $subject = $teacher->subjects()->create(['name' => 'Science']);
        $subject->topics()->create(['name' => 'Old topic']);
        $subject->objectives()->create(['description' => 'Old objective']);

        $this->actingAs($teacher)->patch(route('subjects.update', $subject), [
            'name' => 'Integrated Science',
            'grade_level' => 'Grade 7',
            'topics' => "Matter\nMatter\nEnergy",
            'objectives' => "Classify matter\nClassify matter",
        ])->assertRedirect(route('subjects'));

        $this->assertDatabaseCount('topics', 2);
        $this->assertDatabaseCount('learning_objectives', 1);
        $this->assertDatabaseHas('topics', ['subject_id' => $subject->id, 'name' => 'Energy']);
    }
}
