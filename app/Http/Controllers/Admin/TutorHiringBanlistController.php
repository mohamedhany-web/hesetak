<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TutorApplication;
use App\Models\TutorHiringBan;
use App\Services\TutorHiringBanlistService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use InvalidArgumentException;

class TutorHiringBanlistController extends Controller
{
    public function index(Request $request): View
    {
        $bans = TutorHiringBan::query()
            ->active()
            ->with(['createdByUser:id,name', 'unblockAdminUser:id,name', 'unblockHrUser:id,name'])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $actor = $request->user();

        return view('admin.tutor-hiring-banlist.index', [
            'bans' => $bans,
            'canAdminUnblock' => TutorHiringBanlistService::actorCanApproveAdminUnblock($actor),
            'canHrUnblock' => TutorHiringBanlistService::actorCanApproveHrUnblock($actor),
        ]);
    }

    public function store(Request $request, TutorApplication $tutorApplication): RedirectResponse
    {
        if (! Schema::hasTable('tutor_hiring_banlist')) {
            return back()->with('error', 'جدول حظر التقديم غير متوفر حالياً.');
        }

        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'type' => ['required', 'in:temporary,permanent'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'temporary_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ], [
            'type.required' => 'نوع الحظر مطلوب.',
        ]);

        $email = $data['email'] ?? null;
        $phone = $data['phone'] ?? null;

        if ($tutorApplication) {
            $email = $email ?: $tutorApplication->email;
            $phone = $phone ?: $tutorApplication->phone;
        }

        if (blank($email) && blank($phone)) {
            return back()->with('error', 'حدد بريداً أو جوالاً للحظر.');
        }

        $until = null;
        if ($data['type'] === TutorHiringBan::TYPE_TEMPORARY) {
            $days = (int) ($data['temporary_days'] ?? 30);
            $until = Carbon::now()->addDays($days);
        }

        try {
            TutorHiringBanlistService::block(
                $email,
                $phone,
                $data['type'],
                $data['reason'] ?? null,
                $request->user(),
                $until,
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'تم تسجيل الحظر بنجاح.');
    }

    public function approveAdminUnblock(Request $request, TutorHiringBan $ban): RedirectResponse
    {
        if (! TutorHiringBanlistService::actorCanApproveAdminUnblock($request->user())) {
            abort(403);
        }

        try {
            $ban = TutorHiringBanlistService::requestUnblock($ban, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($ban->unblocked_at) {
            return back()->with('success', 'تم فك الحظر بعد موافقة الأدمن والتوظيف.');
        }

        return back()->with('success', 'تم تسجيل موافقة الأدمن على فك الحظر. بانتظار موافقة التوظيف.');
    }

    public function approveHrUnblock(Request $request, TutorHiringBan $ban): RedirectResponse
    {
        if (! TutorHiringBanlistService::actorCanApproveHrUnblock($request->user())) {
            abort(403);
        }

        try {
            $ban = TutorHiringBanlistService::requestUnblock($ban, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($ban->unblocked_at) {
            return back()->with('success', 'تم فك الحظر بعد موافقة الأدمن والتوظيف.');
        }

        return back()->with('success', 'تم تسجيل موافقة التوظيف على فك الحظر. بانتظار موافقة الأدمن.');
    }
}