<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * NeoLeap hosted checkout + tranportal (purchase / inquiry / refund / void).
 *
 * Spec pattern (merchant docs + public NeoLeap Laravel packages):
 * - AES-256-CBC encrypt JSON trandata (PKCS7)
 * - Hosted initiate → status=1 + result "paymentId:redirectUrl"
 * - Callback posts encrypted trandata; CAPTURED = success
 */
class NeoLeapService
{
    public const ACTION_PURCHASE = 1;

    public const ACTION_AUTH = 2;

    public const ACTION_REFUND = 3;

    public const ACTION_VOID = 4;

    public const ACTION_INQUIRY = 8;

    /**
     * Initiate hosted payment. Returns paymentId + redirect URL.
     *
     * @param  array{udf1?:string,udf2?:string,udf3?:string,udf4?:string,udf5?:string}  $udf
     * @return array{payment_id: string, redirect_url: string, track_id: string, raw: array}
     */
    public function initiateHostedPayment(
        float $amount,
        string $trackId,
        string $responseUrl,
        string $errorUrl,
        string $currency = 'SAR',
        string $lang = 'AR',
        array $udf = [],
    ): array {
        $this->assertConfigured();

        $trackId = trim($trackId);
        if ($trackId === '' || $amount < 0.01) {
            throw new RuntimeException('مبلغ أو رقم تتبع الدفع غير صالح.');
        }

        $payload = $this->baseTranPayload(
            amount: $amount,
            action: self::ACTION_PURCHASE,
            trackId: $trackId,
            currency: $currency,
            responseUrl: $responseUrl,
            errorUrl: $errorUrl,
            lang: $lang,
            udf: $udf,
        );

        // مواصفات ARB/NeoLeap: trandata = تشفير JSON array فيه عنصر واحد [{...}]
        $trandata = $this->encrypt(json_encode([$payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $body = [[
            'id' => NeoLeapSettings::tranportalId(),
            'trandata' => $trandata,
            'responseURL' => $responseUrl,
            'errorURL' => $errorUrl,
        ]];

        $raw = $this->postJson(NeoLeapSettings::hostedUrl(), $body);
        $row = $this->firstRow($raw);
        $status = (string) ($row['status'] ?? '');
        $result = (string) ($row['result'] ?? '');

        if ($status !== '1' || $result === '' || ! str_contains($result, ':')) {
            $errorText = $result !== '' ? $result : json_encode($raw, JSON_UNESCAPED_UNICODE);
            Log::warning('NeoLeap hosted initiate failed', ['track_id' => $trackId, 'response' => $raw]);
            throw new RuntimeException('تعذّر بدء الدفع عبر NeoLeap: '.$errorText);
        }

        [$paymentId, $redirectUrl] = explode(':', $result, 2);
        $paymentId = trim($paymentId);
        $redirectUrl = trim($redirectUrl);
        if ($paymentId === '' || $redirectUrl === '' || ! filter_var($redirectUrl, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('استجابة NeoLeap لا تحتوي رابط دفع صالح.');
        }

        // NeoLeap غالباً يرجع paymentpage.htm بلا PaymentID → صفحة فارغة / IPAY0100037
        $redirectUrl = $this->ensurePaymentIdOnRedirectUrl($redirectUrl, $paymentId);

        return [
            'payment_id' => $paymentId,
            'redirect_url' => $redirectUrl,
            'track_id' => $trackId,
            'raw' => $raw,
        ];
    }

    private function ensurePaymentIdOnRedirectUrl(string $redirectUrl, string $paymentId): string
    {
        $parts = parse_url($redirectUrl);
        if ($parts === false) {
            return $redirectUrl;
        }

        parse_str($parts['query'] ?? '', $query);
        $existing = (string) ($query['PaymentID'] ?? $query['paymentId'] ?? $query['paymentid'] ?? '');
        if ($existing !== '') {
            return $redirectUrl;
        }

        $query['PaymentID'] = $paymentId;
        $rebuilt = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
        if (! empty($parts['port'])) {
            $rebuilt .= ':'.$parts['port'];
        }
        $rebuilt .= $parts['path'] ?? '';
        $rebuilt .= '?'.http_build_query($query);
        if (! empty($parts['fragment'])) {
            $rebuilt .= '#'.$parts['fragment'];
        }

        return $rebuilt;
    }

    /**
     * Decrypt + parse callback trandata from NeoLeap (responseURL / errorURL).
     *
     * @return array{
     *   success: bool,
     *   result: string,
     *   track_id: ?string,
     *   payment_id: ?string,
     *   auth: ?string,
     *   ref: ?string,
     *   amt: ?float,
     *   currency: ?string,
     *   raw: array
     * }
     */
    public function parseCallbackTrandata(string $trandata): array
    {
        $this->assertConfigured();

        $trandata = $this->normalizeIncomingTrandata($trandata);
        if ($trandata === '') {
            throw new RuntimeException('trandata فارغ من NeoLeap.');
        }

        $plain = $this->decrypt($trandata);
        // مواصفات ARB/NeoLeap: بعد فك التشفير غالباً ما يكون الناتج URL-encoded JSON
        $decoded = $this->decodeCallbackPlaintext($plain);
        if (! is_array($decoded)) {
            Log::warning('NeoLeap trandata plaintext is not JSON', [
                'plain_preview' => mb_substr(preg_replace('/\s+/', ' ', $plain) ?? '', 0, 180),
            ]);
            throw new RuntimeException('تعذّر قراءة trandata بعد فك التشفير.');
        }

        $row = $decoded;
        if (array_is_list($decoded) && isset($decoded[0]) && is_array($decoded[0])) {
            $row = $decoded[0];
        }

        $result = strtoupper(trim((string) ($row['result'] ?? $row['Result'] ?? '')));
        $amtRaw = $row['amt'] ?? $row['amount'] ?? null;
        $currencyCode = (string) ($row['currencyCode'] ?? $row['currencycode'] ?? '');
        $currency = $this->currencyFromCode($currencyCode) ?: NeoLeapSettings::currency();

        return [
            'success' => in_array($result, ['CAPTURED', 'SUCCESS', 'APPROVED'], true),
            'result' => $result !== '' ? $result : (string) ($row['result'] ?? ''),
            'track_id' => isset($row['trackId']) ? (string) $row['trackId'] : (isset($row['trackid']) ? (string) $row['trackid'] : null),
            'payment_id' => isset($row['paymentId']) ? (string) $row['paymentId'] : (isset($row['paymentid']) ? (string) $row['paymentid'] : null),
            'auth' => isset($row['auth']) ? (string) $row['auth'] : null,
            'ref' => isset($row['ref']) ? (string) $row['ref'] : (isset($row['tranid']) ? (string) $row['tranid'] : null),
            'amt' => is_numeric($amtRaw) ? round((float) $amtRaw, 2) : null,
            'currency' => $currency,
            'raw' => $row,
        ];
    }

    /**
     * Transaction inquiry via tranportal.htm
     *
     * NeoLeap/ARB يتطلب amt (+ غالباً currencyCode) حتى مع الاستعلام — بدونها IPAY0100023.
     *
     * @return array<string, mixed>
     */
    public function inquire(
        string $trackId,
        ?string $paymentId = null,
        ?string $transId = null,
        ?float $amount = null,
        ?string $currency = null,
    ): array {
        $this->assertConfigured();

        $currency = strtoupper(trim((string) ($currency ?: NeoLeapSettings::currency())));
        $amt = $amount !== null ? $this->formatAmount($amount) : null;

        $payload = [
            'id' => NeoLeapSettings::tranportalId(),
            'password' => NeoLeapSettings::password(),
            'action' => (string) self::ACTION_INQUIRY,
            'trackId' => $trackId,
            'currencyCode' => $this->currencyCode($currency),
            'udf5' => 'TrackID',
        ];
        if ($amt !== null) {
            $payload['amt'] = $amt;
        }
        if ($paymentId) {
            $payload['paymentId'] = $paymentId;
            // عند الاستعلام بـ PaymentID: بعض التكاملات تضع المعرّف في transId + udf5=PaymentID
            $payload['transId'] = $paymentId;
            $payload['udf5'] = 'PaymentID';
        }
        if ($transId) {
            $payload['transId'] = $transId;
            $payload['udf5'] = 'TranID';
        }

        return $this->postEncryptedTranportal($payload);
    }

    /**
     * Refund (action 3) — amount optional (full if omitted depends on gateway).
     *
     * @return array<string, mixed>
     */
    public function refund(string $trackId, float $amount, string $transId, string $currency = 'SAR'): array
    {
        $this->assertConfigured();

        $payload = $this->baseTranPayload(
            amount: $amount,
            action: self::ACTION_REFUND,
            trackId: $trackId,
            currency: $currency,
            responseUrl: url('/checkout/neoleap/return'),
            errorUrl: url('/checkout/neoleap/error'),
            lang: 'AR',
        );
        $payload['transId'] = $transId;
        $payload['udf5'] = 'TranID';

        return $this->postEncryptedTranportal($payload);
    }

    /**
     * Void (action 4) — same-day reversal before settlement.
     *
     * @return array<string, mixed>
     */
    public function void(string $trackId, string $transId, string $currency = 'SAR'): array
    {
        $this->assertConfigured();

        $payload = [
            'id' => NeoLeapSettings::tranportalId(),
            'password' => NeoLeapSettings::password(),
            'action' => (string) self::ACTION_VOID,
            'currencyCode' => $this->currencyCode($currency),
            'trackId' => $trackId,
            'transId' => $transId,
            'udf5' => 'TranID',
        ];

        return $this->postEncryptedTranportal($payload);
    }

    /**
     * Light connectivity check — validates credentials shape + endpoint reachability.
     *
     * @return array{ok: bool, mode: string, hosted_status: int|null, message: string}
     */
    /**
     * اختبار حقيقي: يبدأ جلسة دفع Hosted بمبلغ 1.00 ر.س (بدون خصم — يحتاج إتمام البطاقة).
     *
     * @return array{ok: bool, mode: string, payment_id: string, redirect_url: string, track_id: string, message: string}
     */
    public function ping(): array
    {
        $this->assertConfigured();

        $trackId = 'HTK-PING-'.date('YmdHis').'-'.random_int(1000, 9999);
        $responseUrl = url('/checkout/neoleap/return');
        $errorUrl = url('/checkout/neoleap/error');

        // إن لم يكن APP_URL عام، نستخدم دومين الإنتاج المعروف
        if (! str_starts_with($responseUrl, 'https://')) {
            $responseUrl = 'https://hissatak.online/checkout/neoleap/return';
            $errorUrl = 'https://hissatak.online/checkout/neoleap/error';
        }

        $result = $this->initiateHostedPayment(
            amount: 1.00,
            trackId: $trackId,
            responseUrl: $responseUrl,
            errorUrl: $errorUrl,
            currency: NeoLeapSettings::currency(),
            lang: 'AR',
        );

        return [
            'ok' => true,
            'mode' => NeoLeapSettings::mode(),
            'payment_id' => $result['payment_id'],
            'redirect_url' => $result['redirect_url'],
            'track_id' => $result['track_id'],
            'message' => 'تم إنشاء جلسة دفع حقيقية (PaymentID '.$result['payment_id'].'). البوابة متصلة وبيانات التاجر صحيحة.',
        ];
    }

    public function assertMatchesOrder(float $orderAmount, string $orderCurrency, ?float $paidAmount, ?string $paidCurrency): void
    {
        if ($paidAmount === null || $paidCurrency === null || $paidCurrency === '') {
            throw new RuntimeException('استجابة NeoLeap بلا مبلغ/عملة للتحقق.');
        }

        if (! PaymentGatewaySettings::paidMatchesOrder($orderAmount, $orderCurrency, $paidAmount, $paidCurrency)) {
            throw new RuntimeException('المبلغ أو العملة من NeoLeap لا يطابقان الطلب.');
        }
    }

    public function encrypt(string $plain): string
    {
        $key = $this->normalizeBinary(NeoLeapSettings::encryptionKey(), 32, 'Encryption Key');
        $iv = $this->normalizeBinary(NeoLeapSettings::encryptionIv(), 16, 'Encryption IV');

        $cipher = openssl_encrypt($plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new RuntimeException('فشل تشفير trandata (AES-256-CBC).');
        }

        return strtoupper(bin2hex($cipher));
    }

    public function decrypt(string $hexOrCipher): string
    {
        $key = $this->normalizeBinary(NeoLeapSettings::encryptionKey(), 32, 'Encryption Key');
        $iv = $this->normalizeBinary(NeoLeapSettings::encryptionIv(), 16, 'Encryption IV');

        $raw = $hexOrCipher;
        if (ctype_xdigit($hexOrCipher) && (strlen($hexOrCipher) % 2) === 0) {
            $bin = @hex2bin($hexOrCipher);
            if ($bin !== false) {
                $raw = $bin;
            }
        } else {
            $decoded = base64_decode($hexOrCipher, true);
            if ($decoded !== false) {
                $raw = $decoded;
            }
        }

        $plain = openssl_decrypt($raw, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($plain === false) {
            throw new RuntimeException('فشل فك تشفير trandata من NeoLeap.');
        }

        return $plain;
    }

    /**
     * @param  array{udf1?:string,udf2?:string,udf3?:string,udf4?:string,udf5?:string}  $udf
     * @return array<string, string>
     */
    private function baseTranPayload(
        float $amount,
        int $action,
        string $trackId,
        string $currency,
        string $responseUrl,
        string $errorUrl,
        string $lang,
        array $udf = [],
    ): array {
        $payload = [
            'id' => NeoLeapSettings::tranportalId(),
            'password' => NeoLeapSettings::password(),
            'action' => (string) $action,
            'currencyCode' => $this->currencyCode($currency),
            'amt' => $this->formatAmount($amount),
            'responseURL' => $responseUrl,
            'errorURL' => $errorUrl,
            'trackId' => $trackId,
            'langid' => strtoupper($lang) === 'EN' ? 'EN' : 'AR',
        ];

        foreach (['udf1', 'udf2', 'udf3', 'udf4', 'udf5'] as $key) {
            if (! empty($udf[$key])) {
                $payload[$key] = (string) $udf[$key];
            }
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function postEncryptedTranportal(array $payload): array
    {
        $trandata = $this->encrypt(json_encode([$payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $body = [[
            'id' => NeoLeapSettings::tranportalId(),
            'trandata' => $trandata,
        ]];

        $raw = $this->postJson(NeoLeapSettings::tranportalUrl(), $body);
        $row = $this->firstRow($raw);

        // إن رجعت trandata مشفّرة في الرد، نفكها (حتى مع status=2 قد تحمل تفاصيل أوضح)
        if (! empty($row['trandata']) && is_string($row['trandata'])) {
            try {
                $inner = $this->decodeCallbackPlaintext($this->decrypt($row['trandata']));
                if (is_array($inner)) {
                    $decoded = array_is_list($inner) && isset($inner[0]) && is_array($inner[0])
                        ? $inner[0]
                        : $inner;

                    return array_merge($row, $decoded);
                }
            } catch (Throwable) {
                // أعد الصف كما هو
            }
        }

        return $row;
    }

    /**
     * @param  array<int|string, mixed>  $body
     * @return array<int|string, mixed>
     */
    private function postJson(string $url, array $body): array
    {
        $response = Http::timeout((int) config('neoleap.http_timeout', 45))
            ->withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])
            ->post($url, $body);

        if (! $response->successful() && $response->status() >= 500) {
            throw new RuntimeException('NeoLeap HTTP '.$response->status());
        }

        $json = $response->json();
        if (! is_array($json)) {
            $trim = trim($response->body());
            $json = json_decode($trim, true);
        }
        if (! is_array($json)) {
            Log::warning('NeoLeap non-JSON response', ['url' => $url, 'body' => substr($response->body(), 0, 500)]);
            throw new RuntimeException('استجابة NeoLeap ليست JSON صالحاً.');
        }

        return $json;
    }

    /**
     * @param  array<int|string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function firstRow(array $raw): array
    {
        if (array_is_list($raw) && isset($raw[0]) && is_array($raw[0])) {
            return $raw[0];
        }

        return $raw;
    }

    private function formatAmount(float $amount): string
    {
        // الراجحي/NeoLeap: منزلتان عشريتان (1.00) — غير ذلك → IPAY0100013
        return number_format(round($amount, 2), 2, '.', '');
    }

    private function currencyCode(string $currency): string
    {
        $currency = strtoupper(trim($currency));
        $map = (array) config('neoleap.currency_codes', []);

        return (string) ($map[$currency] ?? $map['SAR'] ?? '682');
    }

    private function currencyFromCode(string $code): ?string
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $map = (array) config('neoleap.currency_codes', []);
        $flip = array_flip($map);

        return isset($flip[$code]) ? (string) $flip[$code] : null;
    }

    private function normalizeBinary(string $value, int $bytes, string $label): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new RuntimeException($label.' مطلوب لـ NeoLeap.');
        }

        if (ctype_xdigit($value) && strlen($value) === ($bytes * 2)) {
            $bin = hex2bin($value);
            if ($bin !== false && strlen($bin) === $bytes) {
                return $bin;
            }
        }

        if (strlen($value) === $bytes) {
            return $value;
        }

        throw new RuntimeException($label.' يجب أن يكون '.$bytes.' بايت (أو '.($bytes * 2).' حرف hex).');
    }

    private function assertConfigured(): void
    {
        if (! NeoLeapSettings::isConfigured()) {
            throw new RuntimeException('إعدادات NeoLeap غير مكتملة (Tranportal ID / Password / Key / IV).');
        }
    }

    private function normalizeIncomingTrandata(string $trandata): string
    {
        $value = trim($trandata);
        // إزالة غلاف quotes إن وُجد، وفك ترميز URL حتى مرتين (بعض المتصفحات/البوابات تضاعفه)
        $value = trim($value, "\"'");
        for ($i = 0; $i < 2; $i++) {
            $decoded = rawurldecode(str_replace('+', '%20', $value));
            if ($decoded === $value) {
                break;
            }
            $value = trim($decoded);
        }

        return trim($value);
    }

    /**
     * @return array<int|string, mixed>|null
     */
    private function decodeCallbackPlaintext(string $plain): ?array
    {
        $candidates = [];
        $trimmed = trim($plain);
        $candidates[] = $trimmed;
        $candidates[] = trim(rawurldecode(str_replace('+', '%20', $trimmed)));
        $candidates[] = trim(urldecode($trimmed));

        // بعض الردود تكون hex لـ UTF-8 JSON
        if (ctype_xdigit($trimmed) && (strlen($trimmed) % 2) === 0 && strlen($trimmed) >= 4) {
            $bin = @hex2bin($trimmed);
            if (is_string($bin) && $bin !== '') {
                $candidates[] = trim($bin);
                $candidates[] = trim(rawurldecode($bin));
            }
        }

        foreach (array_unique($candidates) as $candidate) {
            if ($candidate === '') {
                continue;
            }
            $decoded = json_decode($candidate, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }
}
