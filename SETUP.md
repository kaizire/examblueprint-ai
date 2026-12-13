# ExamBlueprint AI setup

## Requirements

- PHP 8.2+ with `pdo_mysql`, `curl`, `mbstring`, `dom`, and `zip` extensions.
- Composer 2 and MySQL 8+.
- A Google Gemini API key with access to the configured model.

## Install locally

1. Create a MySQL database named `examblueprint`.
2. Edit the existing `.env` (or copy `.env.example` to `.env` if it does not exist), then set `APP_URL`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`.
3. Create an API key in Google AI Studio. Set `GEMINI_API_KEY` in `.env`; optionally set `GEMINI_MODEL` (defaults to `gemini-3.5-flash-lite`). The key is used only by the server.
4. Install dependencies and initialize the application:

   ```sh
   composer install
   php artisan key:generate
   php artisan migrate
   php artisan storage:link
   php artisan serve
   ```

5. Open `http://127.0.0.1:8000`, create a teacher account, and add curriculum subjects before running an analysis or building a blueprint.

New registrations are held in the application session until the email verification code is accepted; the user account is created only after verification.

For local SQLite development instead, set `DB_CONNECTION=sqlite` and create `database/database.sqlite` before running migrations. Uploaded files use Laravel's private `local` storage disk.

## Administrator

Self-registration always creates a teacher. Promote the first trusted administrator through a protected database console:

```sql
UPDATE users SET role = 'admin' WHERE email = 'admin@example.com';
```

Administrators can manage teacher/admin roles and review system activity at `/admin`. The last administrator cannot be demoted.

## Included workflows

- Secure PDF/DOCX/TXT upload and Gemini curriculum analysis.
- Subject topics and learning objectives.
- AI exam generation with per-topic lesson content, learning objectives, question types, difficulty percentages, instructions, and time limits. Generated questions include a quoted lesson excerpt that teachers can verify during review; regeneration reuses the saved lesson content.
- Editable drafts, add/remove/reorder questions, answer-key visibility, teacher approval, duplication, deletion, browser print/save-as-PDF, and DOCX export.
- Coverage blueprints with calculated question percentages and Gemini balance feedback.
- Post-exam learning loop: import anonymized response CSVs for item difficulty, discrimination signals, distractor counts, topic performance, and data-based teacher recommendations.
- Per-teacher exam history and dashboard statistics.

## Notes

- Upload limit is 10 MB. DOCX and TXT are extracted locally; PDF data is sent directly to Gemini. Scanned PDFs rely on the configured model's document vision/OCR support.
- AI questions, classifications, answer keys, and explanations are suggestions. Teachers must verify content before classroom use.
- Result imports support common wide (one learner per row) and long (one answer per row) CSV exports, comma/semicolon/tab/pipe delimiters, and common question/student/response headers. Question columns are matched by question number or text, or by position when the number of response columns matches the exam. If automatic detection cannot understand an export, preview its columns and manually map the student, question, and response fields; manual mapping also supports headerless files. Individual response rows and identifiers are processed temporarily and are not retained; only aggregate statistics are saved. Remove or pseudonymize personal details before upload.
- Result analytics are descriptive signals, not definitive measures of student learning. Discrimination indices are omitted for cohorts smaller than 10 and should be interpreted cautiously for small groups.
- Browser print provides PDF output via “Save as PDF”; download creates a DOCX file.
- For production, use HTTPS, set `APP_DEBUG=false`, protect `.env`, and configure institution-appropriate backups, retention, privacy notices, and access policies.
