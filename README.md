# ExamBlueprint AI

ExamBlueprint AI is an advanced AI-powered curriculum analyzer, exam generator, and learning analytics platform built with Laravel 12 and Google Gemini.

---

## Features

- **Curriculum & Exam Analyzer**: Securely upload PDF, DOCX, or TXT examinations and get AI-powered alignment, topic distribution, and difficulty breakdown.
- **AI Exam Generator**: Set your coverage, learning objectives, question mix, and difficulty percentages. Gemini drafts curriculum-grounded assessment questions with exact source quotations.
- **Document Upload for Lesson Content**: Upload PDF, Word (`.docx`), or text (`.txt`) documents directly for each topic in the Exam Generator for automatic text extraction.
- **Post-Exam Learning Loop**: Import anonymized response CSVs for item difficulty, discrimination signals, distractor counts, and data-based teacher recommendations.
- **Secure Email Verification**: OTP-less/code-based teacher account verification with built-in on-screen fallback.

---

## Deployment on Render

This application is fully containerized with Docker and configured for seamless deployment on **Render** using `render.yaml`.

### Steps to Deploy on Render:
1. Fork or push this repository to your GitHub account.
2. In your [Render Dashboard](https://dashboard.render.com/), click **New > Blueprint**.
3. Connect your GitHub repository. Render will automatically read `render.yaml`, provision the PostgreSQL database, and set up your web service container.
4. Your application will be live with automated SSL and health checks!

---

## Local Development Setup

1. **Requirements**: PHP 8.2+, Composer, and a Google Gemini API Key.
2. **Environment**: Copy `.env.example` to `.env` and set your credentials (`GEMINI_API_KEY`, mail settings, etc.).
3. **Install & Run**:
   ```sh
   composer install
   php artisan key:generate
   php artisan migrate
   php artisan serve
   ```
4. Open `http://127.0.0.1:8000`.

---

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
