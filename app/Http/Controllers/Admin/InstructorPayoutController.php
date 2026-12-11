<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InstructorPayoutDetail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InstructorPayoutController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:view.instructor-payout-details');
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $onlyFilled = $request->boolean('filled');

        $query = InstructorPayoutDetail::query()
            ->with(['user:id,name,email,role,is_active'])
            ->whereHas('user', function ($q) {
                $q->whereIn('role', ['instructor', 'teacher']);
            })
            ->latest('updated_at');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('bank_name', 'like', '%'.$search.'%')
                    ->orWhere('account_holder_name', 'like', '%'.$search.'%')
                    ->orWhere('account_number', 'like', '%'.$search.'%')
                    ->orWhere('iban', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function ($u) use ($search) {
                        $u->where('name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    });
            });
        }

        if ($onlyFilled) {
            $query->where(function ($q) {
                $q->whereNotNull('bank_name')->where('bank_name', '!=', '')
                    ->orWhereNotNull('account_number')->where('account_number', '!=', '')
                    ->orWhereNotNull('iban')->where('iban', '!=', '');
            });
        }

        $details = $query->paginate(25)->withQueryString();

        $instructorsWithout = User::query()
            ->whereIn('role', ['instructor', 'teacher'])
            ->where('is_active', true)
            ->whereDoesntHave('payoutDetail')
            ->orderBy('name')
            ->limit(40)
            ->get(['id', 'name', 'email']);

        return view('admin.instructor-payouts.index', compact(
            'details',
            'search',
            'onlyFilled',
            'instructorsWithout',
        ));
    }

    public function show(InstructorPayoutDetail $instructorPayout): View
    {
        $instructorPayout->load(['user:id,name,email,phone,role,is_active']);

        return view('admin.instructor-payouts.show', [
            'detail' => $instructorPayout,
        ]);
    }
}
