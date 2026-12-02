<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\InstructorProfile;
use App\Models\TutorApplication;
use App\Models\User;
use App\Services\HiringFormService;
use App\Services\TutorApplicationOtpService;
use App\Services\TutorApplicationStorage;
use App\Services\TutorHiringBanlistService;
use App\Support\InternationalPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TutorApplyController extends Controller
{
    public function __construct(
        protected TutorApplicationOtpService $otpService,
    ) {}
    /**
     * الخطوة ١: إنشاء حساب معلم (إيميل + كلمة مرور).
     */
    public function create(Request $request): View|RedirectResponse
    {
        if ($request->user()?->isInstructor()) {
            return redirect()->route('public.tutor.apply.profile');
        }

        $this->captureUtmToSession($request);

        $phoneCountries = config('phone_countries.countries', []);
        $defaultCountry = collect($phoneCountries)->firstWhere('code', config('phone_countries.default_country', 'SA'))
            ?: collect($phoneCountries)->first();

        return view('tutor.apply-register', compact('phoneCountries', 'defaultCountry'));
    }

    public function register(Request $request): RedirectResponse
    {
        if ($request->user()?->isInstructor()) {
            return redirect()->route('public.tutor.apply.profile');
        }

        $this->captureUtmToSession($request);

        $phoneCountries = config('phone_countries.countries', []);
        $defaultCountry = collect($phoneCountries)->firstWhere('code', config('phone_countries.default_country', 'SA'))
            ?: collect($phoneCountries)->first();

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'country_code' => ['required', 'string', 'max:10'],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'confirmed', self::tutorPasswordRule()],
        ], [
            'full_name.required' => 'الاسم الكامل مطلوب.',
            'email.required' => 'البريد الإلكتروني مطلوب.',
            'email.unique' => 'هذا البريد مسجّل مسبقاً. سجّل الدخول ثم أكمل بياناتك.',
            'country_code.required' => 'كود الدولة مطلوب.',
            'phone.required' => 'رقم الجوال مطلوب.',
            'password.required' => 'كلمة المرور مطلوبة.',
            'password.confirmed' => 'تأكيد كلمة المرور غير مطابق.',
            'password.min' => 'كلمة المرور يجب ألا تقل عن 10 أحرف.',
            'password.letters' => 'كلمة المرور يجب أن تحتوي على حرف واحد على الأقل.',
            'password.numbers' => 'كلمة المرور يجب أن تحتوي على رقم واحد على الأقل.',
        ]);

        $country = InternationalPhone::countryByDialCode($data['country_code']);
        if (! $country || empty($country['validation']['regex'])) {
            return back()->withErrors(['country_code' => 'كود الدولة غير مدعوم.'])->withInput()
                ->with(compact('phoneCountries', 'defaultCountry'));
        }

        $phone = InternationalPhone::normalize($data['phone'], $country, $country['code'] ?? null, $data['country_code']);
        if ($phone === null) {
            return back()->withErrors(['phone' => InternationalPhone::failMessage($country)])->withInput()
                ->with(compact('phoneCountries', 'defaultCountry'));
        }

        $email = strtolower(trim($data['email']));

        if ($ban = TutorHiringBanlistService::activeHit($email, $phone)) {
            return back()->withErrors([
                'email' => $ban->blockMessage(),
            ])->withInput()->with(compact('phoneCountries', 'defaultCountry'));
        }

        if (User::where('phone', $phone)->exists()) {
            return back()->withErrors(['phone' => 'رقم الجوال مسجّل مسبقاً.'])->withInput()
                ->with(compact('phoneCountries', 'defaultCountry'));
        }

        $utmPayload = $this->utmAttributesFromSession($request);

        $user = DB::transaction(function () use ($data, $email, $phone, $utmPayload) {
            $user = User::create([
                'name' => trim($data['full_name']),
                'email' => $email,
                'phone' => $phone,
                'password' => Hash::make($data['password']),
                'role' => 'instructor',
                'is_active' => true,
            ]);

            TutorApplication::create(array_merge([
                'user_id' => $user->id,
                'full_name' => trim($data['full_name']),
                'email' => $email,
                'phone' => $phone,
                'status' => TutorApplication::STATUS_DRAFT,
            ], $utmPayload));

            InstructorProfile::firstOrCreate(
                ['user_id' => $user->id],
                ['status' => InstructorProfile::STATUS_DRAFT]
            );

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        try {
            app(\App\Services\RegistrationWelcomeNotifier::class)->notifyTutorApplicant($user);
        } catch (\Throwable $e) {
            Log::warning('Tutor welcome notification failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        $application = TutorApplication::query()->where('user_id', $user->id)->orderByDesc('id')->first();
        $phoneWarning = null;
        if ($application) {
            $send = $this->otpService->sendBoth($application);
            $phoneWarning = $send['phone']['warning'] ?? null;
            if (! empty($send['email_errors'])) {
                return redirect()
                    ->route('public.tutor.apply.verify')
                    ->withErrors($send['email_errors'])
                    ->with('phone_otp_warning', $phoneWarning);
            }
        }

        return redirect()
            ->route('public.tutor.apply.verify')
            ->with('success', app()->getLocale() === 'ar'
                ? 'تم إنشاء حسابك. أدخل رمزَي التحقق من البريد والجوال لمتابعة تقديمك.'
                : 'Account created. Enter the email and phone verification codes to continue.')
            ->with('phone_otp_warning', $phoneWarning);
    }

    public function verify(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isInstructor(), 403);

        $application = $this->applicationForUser($user);
        if (! $this->otpService->requiresVerification($application)) {
            return redirect()->route('public.tutor.apply.profile');
        }

        $bootKey = 'tutor_apply_otp_boot_sent_'.$application->id;
        if (! $request->session()->get($bootKey)) {
            $needsEmail = $application->email_otp_verified_at === null
                && ($application->email_otp_hash === null
                    || $application->email_otp_expires_at === null
                    || now()->gt($application->email_otp_expires_at));
            $needsPhone = $application->phone_otp_verified_at === null
                && ($application->phone_otp_hash === null
                    || $application->phone_otp_expires_at === null
                    || now()->gt($application->phone_otp_expires_at));

            if ($needsEmail || $needsPhone) {
                $request->session()->put($bootKey, true);
                if ($needsEmail) {
                    try {
                        $this->otpService->sendEmailOtp($application);
                    } catch (\Throwable $e) {
                        Log::warning('tutor_apply_verify_boot_email_otp_failed', [
                            'application_id' => $application->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
                if ($needsPhone) {
                    try {
                        $this->otpService->sendPhoneOtp($application->fresh());
                    } catch (\Throwable $e) {
                        Log::warning('tutor_apply_verify_boot_phone_otp_failed', [
                            'application_id' => $application->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
                $application = $application->fresh();
            }
        }

        return view('tutor.apply-verify', [
            'application' => $application,
            'emailVerified' => $application->email_otp_verified_at !== null,
            'phoneVerified' => $application->phone_otp_verified_at !== null,
        ]);
    }

    public function submitVerify(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isInstructor(), 403);

        $application = $this->applicationForUser($user);
        if (! $this->otpService->requiresVerification($application)) {
            return redirect()->route('public.tutor.apply.profile');
        }

        $data = $request->validate([
            'email_otp' => ['nullable', 'string', 'max:10'],
            'phone_otp' => ['nullable', 'string', 'max:10'],
        ]);

        try {
            if (filled($data['email_otp'] ?? null) && $application->email_otp_verified_at === null) {
                $this->otpService->verifyEmail($application, (string) $data['email_otp']);
                $application = $application->fresh();
            }
            if (filled($data['phone_otp'] ?? null) && $application->phone_otp_verified_at === null) {
                $this->otpService->verifyPhone($application, (string) $data['phone_otp']);
                $application = $application->fresh();
            }
        } catch (ValidationException $e) {
            throw $e;
        }

        if ($this->otpService->isFullyVerified($application)) {
            return redirect()
                ->route('public.tutor.apply.profile')
                ->with('success', app()->getLocale() === 'ar'
                    ? 'تم التحقق بنجاح. أكمل بياناتك الشخصية والمستندات الآن.'
                    : 'Verification complete. Complete your profile and documents now.');
        }

        return back()->with('success', app()->getLocale() === 'ar'
            ? 'تم التحقق من الرمز. أكمل الرمز الآخر إن لم تكن قد أدخلته.'
            : 'Code accepted. Enter the other code if you have not yet.');
    }

    public function resendEmailOtp(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isInstructor(), 403);

        $application = $this->applicationForUser($user);
        if ($application->email_otp_verified_at !== null) {
            return back()->with('success', app()->getLocale() === 'ar' ? 'البريد مُتحقق مسبقاً.' : 'Email already verified.');
        }

        $this->otpService->sendEmailOtp($application);

        return back()->with('success', app()->getLocale() === 'ar'
            ? 'أُعيد إرسال رمز البريد.'
            : 'Email code resent.');
    }

    public function resendPhoneOtp(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isInstructor(), 403);

        $application = $this->applicationForUser($user);
        if ($application->phone_otp_verified_at !== null) {
            return back()->with('success', app()->getLocale() === 'ar' ? 'الجوال مُتحقق مسبقاً.' : 'Phone already verified.');
        }

        $result = $this->otpService->sendPhoneOtp($application);
        $flash = app()->getLocale() === 'ar' ? 'أُعيد إرسال رمز الجوال عبر واتساب.' : 'Phone code resent via WhatsApp.';
        if ($result['warning']) {
            return back()->with('phone_otp_warning', $result['warning'])->with('success', $flash);
        }

        return back()->with('success', $flash);
    }

    private function applicationForUser(User $user): TutorApplication
    {
        return TutorApplication::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->firstOrFail();
    }

    private function redirectIfOtpPending(TutorApplication $application): ?RedirectResponse
    {
        if ($this->otpService->requiresVerification($application)) {
            return redirect()
                ->route('public.tutor.apply.verify')
                ->with('error', app()->getLocale() === 'ar'
                    ? 'يجب التحقق من البريد والجوال قبل إكمال الملف.'
                    : 'Verify your email and phone before completing your profile.');
        }

        return null;
    }

    /**
     * الخطوة ٢: إكمال البيانات الشخصية والمستندات (بعد تسجيل الدخول).
     */
    public function profile(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->isInstructor()) {
            return redirect()->route('public.tutor.apply');
        }

        $application = TutorApplication::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->first();

        if (! $application) {
            $application = TutorApplication::create([
                'user_id' => $user->id,
                'full_name' => $user->name,
                'email' => $user->email,
                'status' => TutorApplication::STATUS_DRAFT,
            ]);
        }

        if (in_array($application->status, [
            TutorApplication::STATUS_PENDING,
            TutorApplication::STATUS_APPROVED,
            TutorApplication::STATUS_INTERVIEW_PASSED,
            TutorApplication::STATUS_CONTRACT_PENDING,
            TutorApplication::STATUS_CONTRACT_SIGNED,
        ], true)) {
            return view('tutor.apply-submitted', [
                'application' => $application,
                'waitStatus' => $application->status,
            ]);
        }

        if ($application->status === TutorApplication::STATUS_INTERVIEW_PENDING
            || $application->status === TutorApplication::STATUS_INTERVIEW_SCHEDULED) {
            return redirect()->route('tutor.interview.pick');
        }

        if ($application->status === TutorApplication::STATUS_BLOCKED_NO_SHOW) {
            return view('tutor.interview-blocked', compact('application'));
        }

        if ($application->status === TutorApplication::STATUS_ACTIVATED) {
            return redirect()
                ->route('dashboard')
                ->with('success', app()->getLocale() === 'ar'
                    ? 'تم تفعيل حسابك. يمكنك استخدام لوحة المعلم الآن.'
                    : 'Your account is activated. You can use the instructor dashboard now.');
        }

        if ($redirect = $this->redirectIfOtpPending($application)) {
            return $redirect;
        }

        $form = HiringFormService::publishedForm();
        $yearOptions = \App\Services\TeacherSpecialtyMatcher::yearOptions();

        return view('tutor.apply-profile', [
            'application' => $application,
            'user' => $user,
            'form' => $form,
            'fields' => $form->activeFields,
            'subjectOptions' => \App\Services\TeacherSpecialtyMatcher::subjectOptions(),
            'yearOptions' => $yearOptions,
            'gradesByYear' => \App\Services\TeacherSpecialtyMatcher::gradesByYearMap($yearOptions),
            'curriculumOptions' => \App\Support\HesetakMatchCatalog::curriculumTypes(),
        ]);
    }

    public function storeProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isInstructor(), 403);

        $application = TutorApplication::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->firstOrFail();

        if (! in_array($application->status, [
            TutorApplication::STATUS_DRAFT,
            TutorApplication::STATUS_REJECTED,
        ], true)) {
            return redirect()
                ->route('public.tutor.apply.profile')
                ->with('error', 'تم إرسال طلبك مسبقاً وهو قيد المراجعة أو مفعّل.');
        }

        if ($redirect = $this->redirectIfOtpPending($application)) {
            return $redirect;
        }

        $form = HiringFormService::publishedForm();
        $statusBeforeSubmit = $application->status;

        try {
            $processed = HiringFormService::processSubmission($form, $request, $application, $user);
            HiringFormService::applyMappedToApplication(
                $application,
                $processed['mapped'],
                $processed['answers'],
                $form
            );
            $application->refresh();

            $normalized = \App\Services\TeacherSpecialtyMatcher::normalizePayload(
                (array) $request->input('teaching_subject_ids', []),
                (array) $request->input('academic_year_ids', []),
                (array) $request->input('curriculum_types', []),
                (array) $request->input('academic_grade_ids', [])
            );
            \App\Services\TeacherSpecialtyMatcher::applyToApplication($application, $normalized);
            \App\Services\TeacherSpecialtyMatcher::assertComplete($application->fresh());

            $completeDays = 0;
            foreach ((array) $request->input('availability', []) as $times) {
                $clean = array_values(array_unique(array_filter(array_map(
                    fn ($time) => trim((string) $time),
                    (array) $times
                ))));
                if (count($clean) >= 3) {
                    $completeDays++;
                }
            }
            if ($completeDays < 4) {
                throw ValidationException::withMessages([
                    'availability' => 'حدّد 4 أيام على الأقل، وفي كل يوم 3 أوقات مختلفة.',
                ]);
            }
            $answers = (array) ($application->answers ?? []);
            $answers['weekly_availability'] = $request->input('availability', []);
            $application->forceFill([
                'email' => $user->email,
                'user_id' => $user->id,
                'answers' => $answers,
            ])->save();
            HiringFormService::syncUserAndProfile($user, $application->fresh(), $processed['mapped']);

            $profile = \App\Models\InstructorProfile::query()->where('user_id', $user->id)->first();
            if ($profile) {
                \App\Services\TeacherSpecialtyMatcher::syncProfile($profile, $normalized);
            }

            ActivityLog::logActivity(
                'tutor_application_submitted',
                $application->fresh(),
                ['status' => $statusBeforeSubmit],
                ['status' => TutorApplication::STATUS_PENDING],
                'تقديم ملف معلم للمراجعة'
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('tutor_application_profile_upload_failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
                'disk' => TutorApplicationStorage::resolvedDisk(),
            ]);

            return back()
                ->withInput()
                ->withErrors([
                    'form' => app()->getLocale() === 'ar'
                        ? 'تعذّر حفظ الطلب أو رفع الملفات. حاول مرة أخرى.'
                        : 'Could not save the application or upload files. Please try again.',
                ]);
        }

        return redirect()
            ->route('public.tutor.apply.profile')
            ->with('success', app()->getLocale() === 'ar'
                ? 'تم إرسال بياناتك للمراجعة. لن تُفتح لوحة المعلم إلا بعد تفعيل الإدارة.'
                : 'Your details were submitted for review. The instructor dashboard opens only after admin activation.');
    }

    /**
     * حفظ تلقائي لمسودة الإجابات (دون إرسال للمراجعة).
     */
    public function autosaveProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isInstructor(), 403);

        $application = TutorApplication::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->firstOrFail();

        if (! in_array($application->status, [
            TutorApplication::STATUS_DRAFT,
            TutorApplication::STATUS_REJECTED,
        ], true)) {
            return response()->json([
                'ok' => false,
                'message' => 'لا يمكن الحفظ التلقائي بعد إرسال الطلب.',
            ], 422);
        }

        $request->validate([
            'answers' => ['nullable', 'array'],
            'availability' => ['nullable', 'array'],
            'teaching_subject_ids' => ['nullable', 'array'],
            'teaching_subject_ids.*' => ['integer'],
            'academic_year_ids' => ['nullable', 'array'],
            'academic_year_ids.*' => ['integer'],
            'academic_grade_ids' => ['nullable', 'array'],
            'academic_grade_ids.*' => ['integer'],
            'curriculum_types' => ['nullable', 'array'],
            'curriculum_types.*' => ['string', 'max:80'],
        ]);

        $incomingAnswers = $request->input('answers', []);
        if (is_string($incomingAnswers)) {
            $decoded = json_decode($incomingAnswers, true);
            $incomingAnswers = is_array($decoded) ? $decoded : [];
        }

        $existingAnswers = (array) ($application->answers ?? []);
        $mergedAnswers = array_replace_recursive($existingAnswers, $incomingAnswers);

        if ($request->has('availability')) {
            $mergedAnswers['weekly_availability'] = $request->input('availability', []);
        }

        $updates = ['answers' => $mergedAnswers];

        if ($request->has('teaching_subject_ids')) {
            $updates['teaching_subject_ids'] = array_values(array_filter(array_map(
                'intval',
                (array) $request->input('teaching_subject_ids', [])
            )));
        }
        if ($request->has('academic_year_ids')) {
            $updates['academic_year_ids'] = array_values(array_filter(array_map(
                'intval',
                (array) $request->input('academic_year_ids', [])
            )));
        }
        if ($request->has('academic_grade_ids')) {
            $updates['academic_grade_ids'] = array_values(array_filter(array_map(
                'intval',
                (array) $request->input('academic_grade_ids', [])
            )));
        }
        if ($request->has('curriculum_types')) {
            $updates['curriculum_types'] = array_values(array_filter(array_map(
                'strval',
                (array) $request->input('curriculum_types', [])
            )));
        }

        $application->forceFill($updates)->save();

        return response()->json(['ok' => true, 'saved_at' => now()->toIso8601String()]);
    }

    private function captureUtmToSession(Request $request): void
    {
        $keys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
        $utm = [];
        foreach ($keys as $key) {
            $value = $request->query($key, $request->input($key));
            if (filled($value)) {
                $utm[$key] = Str::limit(trim((string) $value), 120, '');
            }
        }

        if ($utm === []) {
            return;
        }

        $request->session()->put(
            'tutor_apply_utm',
            array_merge((array) $request->session()->get('tutor_apply_utm', []), $utm)
        );
    }

    /**
     * @return array<string, string>
     */
    private function utmAttributesFromSession(Request $request): array
    {
        $sessionUtm = (array) $request->session()->pull('tutor_apply_utm', []);
        $attributes = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'] as $key) {
            if (! empty($sessionUtm[$key])) {
                $attributes[$key] = Str::limit(trim((string) $sessionUtm[$key]), 120, '');
            }
        }

        return $attributes;
    }

    private static function tutorPasswordRule(): Password
    {
        return Password::min(10)->max(72)->letters()->numbers();
    }
}
