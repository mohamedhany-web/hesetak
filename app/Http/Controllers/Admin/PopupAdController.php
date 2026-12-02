<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PopupAd;
use App\Services\PublicMediaStorage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
class PopupAdController extends Controller
{
    public function index(Request $request)
    {
        $ads = PopupAd::orderBy('order')->orderByDesc('created_at')->paginate(15);

        return view('admin.marketing.popup-ads.index', compact('ads'));
    }

    public function create()
    {
        return view('admin.marketing.popup-ads.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->popupAdValidationRules());

        $pageKeys = array_values(array_unique($validated['page_keys']));
        $startsAt = Carbon::parse($validated['starts_at']);
        $endsAt = $startsAt->copy()->addDays((int) $validated['duration_days']);

        $imagePath = $request->hasFile('image')
            ? PublicMediaStorage::store($request->file('image'), 'popup_ads')
            : null;

        $payload = [
            'title' => $validated['title'],
            'link_url' => $validated['link_url'] ?? null,
            'cta_text' => $validated['cta_text'] ?? null,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'max_views_per_visitor' => (int) $validated['max_views_per_visitor'],
            'is_active' => $request->boolean('is_active', true),
            'order' => PopupAd::max('order') + 1,
        ];

        $this->mergePopupAdOptionalColumns($payload, $validated, $pageKeys, $imagePath, isUpdate: false);

        PopupAd::create($payload);

        return redirect()->route('admin.popup-ads.index')
            ->with('success', 'تم إنشاء الإعلان بنجاح');
    }

    public function edit(PopupAd $popupAd)
    {
        return view('admin.marketing.popup-ads.edit', compact('popupAd'));
    }

    public function update(Request $request, PopupAd $popupAd)
    {
        $validated = $request->validate($this->popupAdValidationRules());

        $pageKeys = array_values(array_unique($validated['page_keys']));
        $startsAt = Carbon::parse($validated['starts_at']);
        $endsAt = $startsAt->copy()->addDays((int) $validated['duration_days']);

        $data = [
            'title' => $validated['title'],
            'link_url' => $validated['link_url'] ?? null,
            'cta_text' => $validated['cta_text'] ?? null,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'max_views_per_visitor' => (int) $validated['max_views_per_visitor'],
            'is_active' => $request->boolean('is_active', true),
        ];

        if ($request->hasFile('image')) {
            if (Schema::hasColumn('popup_ads', 'image')) {
                $data['image'] = PublicMediaStorage::store(
                    $request->file('image'),
                    'popup_ads',
                    $popupAd->image
                );
            }
        }

        $this->mergePopupAdOptionalColumns($data, $validated, $pageKeys, null, isUpdate: true);

        $popupAd->update($data);

        return redirect()->route('admin.popup-ads.index')
            ->with('success', 'تم تحديث الإعلان بنجاح');
    }

    public function destroy(PopupAd $popupAd)
    {
        PublicMediaStorage::delete($popupAd->image);
        $popupAd->delete();

        return redirect()->route('admin.popup-ads.index')
            ->with('success', 'تم حذف الإعلان بنجاح');
    }

    /**
     * @return array<string, mixed>
     */
    private function popupAdValidationRules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:255', new \App\Rules\NoDemoPlaceholder],
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:'.config('upload_limits.max_upload_kb'),
            'link_url' => 'nullable|url|max:500',
            'cta_text' => ['nullable', 'string', 'max:100', new \App\Rules\NoDemoPlaceholder],
            'page_keys' => 'required|array|min:1',
            'page_keys.*' => ['string', \Illuminate\Validation\Rule::in(array_keys(PopupAd::PAGE_KEYS))],
            'starts_at' => 'required|date',
            'duration_days' => 'required|integer|min:1|max:365',
            'max_views_per_visitor' => 'required|integer|min:1|max:100',
            'is_active' => 'sometimes|boolean',
        ];

        if (Schema::hasColumn('popup_ads', 'body')) {
            $rules['body'] = ['required', 'string', 'max:5000', new \App\Rules\NoDemoPlaceholder];
        }

        if (Schema::hasColumn('popup_ads', 'delay_seconds')) {
            $rules['delay_seconds'] = 'nullable|integer|min:0|max:600';
        }

        if ($this->popupAdImageColumnRequired()) {
            $rules['image'] = [
                'required',
                'image',
                'mimes:jpeg,png,jpg,gif,webp',
                'max:'.config('upload_limits.max_upload_kb'),
            ];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $validated
     * @param  list<string>  $pageKeys
     */
    private function mergePopupAdOptionalColumns(
        array &$payload,
        array $validated,
        array $pageKeys,
        ?string $imagePath,
        bool $isUpdate,
    ): void {
        if (Schema::hasColumn('popup_ads', 'body')) {
            $payload['body'] = $validated['body'];
        }

        if (Schema::hasColumn('popup_ads', 'page_key')) {
            $payload['page_key'] = $pageKeys[0];
        }

        if (Schema::hasColumn('popup_ads', 'page_keys')) {
            $payload['page_keys'] = $pageKeys;
        }

        if (Schema::hasColumn('popup_ads', 'delay_seconds')) {
            $payload['delay_seconds'] = (int) ($validated['delay_seconds'] ?? 30);
        }

        if (! Schema::hasColumn('popup_ads', 'image')) {
            return;
        }

        if ($imagePath !== null) {
            $payload['image'] = $imagePath;

            return;
        }

        if (! $isUpdate && $this->popupAdImageColumnRequired()) {
            $payload['image'] = '';
        }
    }

    private function popupAdImageColumnRequired(): bool
    {
        if (! Schema::hasColumn('popup_ads', 'image')) {
            return false;
        }

        foreach (Schema::getColumns('popup_ads') as $column) {
            if (($column['name'] ?? '') === 'image') {
                return ! ($column['nullable'] ?? true);
            }
        }

        return false;
    }
}