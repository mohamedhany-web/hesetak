<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OneToOneSession;
use App\Models\OneToOneSessionReport;
use App\Models\User;
use App\Services\OneToOneSessionReportService;
use App\Support\OneToOneReportGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class SessionReportController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:manage.session-reports');
    }

    public function index(Request $request): View
    {
        $instructorId = (int) $request->input('instructor_id', 0);
        $studentId = (int) $request->input('student_id', 0);
        $tab = (string) $request->input('tab', 'submitted');
        if (! in_array($tab, ['submitted', 'pending'], true)) {
            $tab = 'submitted';
        }

        $pendingQuery = OneToOneReportGate::overdueQuery($instructorId > 0 ? $instructorId : null)
            ->where('status', OneToOneSession::STATUS_COMPLETED);
        if ($studentId > 0) {
            $pendingQuery->where('student_id', $studentId);
        }

        $submittedQuery = OneToOneSessionReport::query()
            ->with([
                'student:id,name',
                'instructor:id,name',
                'session:id,scheduled_at,session_number,status',
            ])
            ->latest('submitted_at');
        if ($instructorId > 0) {
            $submittedQuery->where('instructor_id', $instructorId);
        }
        if ($studentId > 0) {
            $submittedQuery->where('student_id', $studentId);
        }

        $kpis = [
            'submitted' => (clone $submittedQuery)->count(),
            'pending' => (clone $pendingQuery)->count(),
        ];

        $reports = $tab === 'submitted'
            ? $submittedQuery->paginate(20)->withQueryString()
            : null;
        $pending = $tab === 'pending'
            ? $pendingQuery->paginate(20)->withQueryString()
            : null;

        $instructors = User::query()
            ->whereIn('role', ['instructor', 'teacher'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin.session-reports.index', compact(
            'tab',
            'reports',
            'pending',
            'kpis',
            'instructors',
            'instructorId',
            'studentId',
        ));
    }

    public function show(OneToOneSessionReport $report): View
    {
        $report->load([
            'student:id,name,email',
            'instructor:id,name,email',
            'session',
        ]);

        return view('admin.session-reports.show', [
            'report' => $report,
            'levels' => OneToOneSessionReport::performanceLevels(),
        ]);
    }

    public function edit(OneToOneSession $oneToOneSession): View|RedirectResponse
    {
        if ($oneToOneSession->status !== OneToOneSession::STATUS_COMPLETED) {
            return redirect()
                ->route('admin.one-to-one-sessions.show', $oneToOneSession)
                ->with('error', 'يمكن كتابة التقرير بعد اكتمال الحصة فقط.');
        }

        $oneToOneSession->load(['student:id,name', 'instructor:id,name', 'teacherReport']);

        return view('admin.session-reports.edit', [
            'session' => $oneToOneSession,
            'report' => $oneToOneSession->teacherReport,
            'levels' => OneToOneSessionReport::performanceLevels(),
        ]);
    }

    public function save(Request $request, OneToOneSession $oneToOneSession): RedirectResponse
    {
        $data = $request->validate([
            'summary' => ['required', 'string', 'min:20', 'max:5000'],
            'topics_covered' => ['nullable', 'string', 'max:3000'],
            'performance_level' => ['nullable', 'in:'.implode(',', array_keys(OneToOneSessionReport::performanceLevels()))],
            'homework' => ['nullable', 'string', 'max:3000'],
            'next_steps' => ['nullable', 'string', 'max:3000'],
        ]);

        try {
            $report = OneToOneSessionReportService::submitByAdmin(
                $oneToOneSession,
                $request->user(),
                $data
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.session-reports.show', $report)
            ->with('success', 'تم حفظ تقرير الحصة وإظهاره للطالب.');
    }
}
