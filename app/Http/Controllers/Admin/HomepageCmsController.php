<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\HomepageCmsSettings;
use App\Services\PublicMediaStorage;
use App\Services\PublicStorageUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomepageCmsController extends Controller
{
    public function edit(): View
    {
        $raw = HomepageCmsSettings::raw();
        $heroPath = Setting::getValue('home_hero_image_path');
        $heroPreviewUrl = $heroPath ? PublicStorageUrl::fromPath($heroPath) : null;

        return view('admin.homepage-cms.edit', [
            'values' => $raw,
            'heroPath' => $heroPath,
            'heroPreviewUrl' => $heroPreviewUrl,
            'preview' => HomepageCmsSettings::heroForLocale('ar'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        foreach (['home_hero_title_size', 'home_hero_lead_size', 'home_font_scale'] as $optionalSizeKey) {
            if (! $request->filled($optionalSizeKey)) {
                $request->merge([$optionalSizeKey => null]);
            }
        }

        $validated = $request->validate([
            'home_hero_eyebrow_ar' => ['nullable', 'string', 'max:180'],
            'home_hero_eyebrow_en' => ['nullable', 'string', 'max:180'],
            'home_hero_title_ar' => ['nullable', 'string', 'max:400'],
            'home_hero_title_en' => ['nullable', 'string', 'max:400'],
            'home_hero_lead_ar' => ['nullable', 'string', 'max:1000'],
            'home_hero_lead_en' => ['nullable', 'string', 'max:1000'],
            'home_hero_cta_primary_ar' => ['nullable', 'string', 'max:80'],
            'home_hero_cta_primary_en' => ['nullable', 'string', 'max:80'],
            'home_hero_cta_secondary_ar' => ['nullable', 'string', 'max:80'],
            'home_hero_cta_secondary_en' => ['nullable', 'string', 'max:80'],
            'home_hero_hide_text' => ['nullable', 'boolean'],
            'home_hero_show_search' => ['nullable', 'boolean'],
            'home_font_scale' => ['nullable', 'numeric', 'min:0.85', 'max:1.35'],
            'home_hero_title_size' => ['nullable', 'string', 'max:20', 'regex:/^\d+(\.\d+)?(rem|px|em|%)$/'],
            'home_hero_lead_size' => ['nullable', 'string', 'max:20', 'regex:/^\d+(\.\d+)?(rem|px|em|%)$/'],
            'home_hero_image' => ['nullable', 'image', 'max:'.config('upload_limits.max_upload_kb')],
            'remove_home_hero_image' => ['nullable', 'boolean'],
        ]);

        Setting::setValue(HomepageCmsSettings::KEY_HIDE_HERO_TEXT, $request->boolean('home_hero_hide_text') ? '1' : '0');
        Setting::setValue(HomepageCmsSettings::KEY_SHOW_SEARCH, $request->boolean('home_hero_show_search') ? '1' : '0');
        Setting::setValue(
            HomepageCmsSettings::KEY_FONT_SCALE,
            isset($validated['home_font_scale']) && $validated['home_font_scale'] !== null
                ? (string) $validated['home_font_scale']
                : '1'
        );

        $textKeys = [
            'home_hero_eyebrow_ar',
            'home_hero_eyebrow_en',
            'home_hero_title_ar',
            'home_hero_title_en',
            'home_hero_lead_ar',
            'home_hero_lead_en',
            'home_hero_cta_primary_ar',
            'home_hero_cta_primary_en',
            'home_hero_cta_secondary_ar',
            'home_hero_cta_secondary_en',
            'home_hero_title_size',
            'home_hero_lead_size',
        ];
        foreach ($textKeys as $key) {
            $val = isset($validated[$key]) ? trim((string) $validated[$key]) : '';
            Setting::setValue($key, $val !== '' ? $val : null);
        }

        if ($request->boolean('remove_home_hero_image')) {
            $prev = Setting::getValue('home_hero_image_path');
            if ($prev) {
                PublicMediaStorage::delete($prev);
            }
            Setting::setValue('home_hero_image_path', null);
        } elseif ($request->hasFile('home_hero_image')) {
            $prev = Setting::getValue('home_hero_image_path');
            if ($prev) {
                PublicMediaStorage::delete($prev);
            }
            $path = PublicMediaStorage::store($request->file('home_hero_image'), 'marketing/home-hero');
            Setting::setValue('home_hero_image_path', $path);
        }

        HomepageCmsSettings::forgetCache();

        return redirect()
            ->route('admin.homepage-cms.edit')
            ->with('success', 'تم حفظ محتوى الصفحة الرئيسية.');
    }
}
