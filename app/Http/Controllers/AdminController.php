<?php

namespace App\Http\Controllers;

use App\Models\ExaminationHistory;
use App\Models\GeneratedExamination;
use App\Models\UploadedExamination;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function index()
    {
        return view('admin', [
            'users' => User::withCount(['uploadedExaminations', 'generatedExaminations'])->orderBy('name')->get(),
            'activities' => ExaminationHistory::with('user')->latest()->take(30)->get(),
            'teacherCount' => User::where('role', 'teacher')->count(),
            'examCount' => GeneratedExamination::count(),
            'analysisCount' => UploadedExamination::count(),
            'questionCount' => DB::table('generated_questions')->count(),
        ]);
    }

    public function updateRole(Request $request, User $user)
    {
        $data = $request->validate(['role' => 'required|in:teacher,admin']);
        if ($user->role === 'admin' && $data['role'] !== 'admin' && User::where('role', 'admin')->count() <= 1) {
            return back()->withErrors(['role' => 'At least one administrator account must remain active.']);
        }
        $user->update($data);

        return back()->with('success', 'Account role updated.');
    }
}
