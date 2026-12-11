<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PublicLegalPageSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LegalPagesController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $user = $request->user();
            $ok = $user && (
                (method_exists($user, 'isAdmin') && $user->isAdmin())
                || $user->hasPermission('manage.legal-pages')
                || $user->hasPermission('manage.about-page')
            );
            abort_unless($ok, 403);

            return $next($request);
        });
    }

    public function index(Request $request): View
    {
        $tab = (string) $request->query('tab', 'terms');
        if (! in_array($tab, PublicLegalPageSettings::pageKeys(), true)) {
            $tab = 'terms';
        }

        $pages = [];
        foreach (PublicLegalPageSettings::pageKeys() as $key) {
            $pages[$key] = PublicLegalPageSettings::payload($key);
        }

        return view('admin.legal-pages.index', compact('tab', 'pages'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'page' => ['required', 'in:terms,privacy,refund'],
            'hero_sub' => ['nullable', 'string', 'max:500'],
            'intro' => ['nullable', 'string', 'max:8000'],
            'sections' => ['nullable', 'array', 'max:20'],
            'sections.*.title' => ['nullable', 'string', 'max:255'],
            'sections.*.body' => ['nullable', 'string', 'max:12000'],
        ]);

        PublicLegalPageSettings::save($data['page'], [
            'hero_sub' => $data['hero_sub'] ?? '',
            'intro' => $data['intro'] ?? '',
            'sections' => $data['sections'] ?? [],
        ]);

        $labels = [
            'terms' => 'الشروط والأحكام',
            'privacy' => 'سياسة الخصوصية',
            'refund' => 'سياسة الاسترداد',
        ];

        return redirect()
            ->route('admin.legal-pages.index', ['tab' => $data['page']])
            ->with('success', 'تم حفظ محتوى «'.($labels[$data['page']] ?? $data['page']).'».');
    }
}
