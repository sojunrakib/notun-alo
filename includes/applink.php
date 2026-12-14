<?php
/**
 * Applink (Banglalink) OTP client — phone verification at registration.
 *
 * Credentials and endpoints come only from the environment (.env):
 *   APPLINK_APP_ID, APPLINK_PASSWORD, APPLINK_OTP_REQUEST_URL, APPLINK_OTP_VERIFY_URL
 * If any of them is missing the feature is off and registration works as before.
 *
 * Never log the password, the OTP or the referenceNo.
 */

final class ApplinkException extends RuntimeException
{
    public function __construct(
        public readonly string $statusCode,
        public readonly string $statusDetail,
        public readonly string $service
    ) {
        parent::__construct("[applink] {$service}: {$statusCode} {$statusDetail}");
    }
}

final class ApplinkOtp
{
    private const TIMEOUT_SECONDS = 15;

    public function __construct(
        private readonly string $applicationId,
        private readonly string $password,
        private readonly string $requestUrl,
        private readonly string $verifyUrl
    ) {
    }

    /** Returns a client when every setting is present, otherwise null (feature off). */
    public static function fromEnv(): ?self
    {
        $values = [];
        foreach (['APPLINK_APP_ID', 'APPLINK_PASSWORD', 'APPLINK_OTP_REQUEST_URL', 'APPLINK_OTP_VERIFY_URL'] as $key) {
            $value = trim((string) getenv($key));
            if ($value === '') {
                return null;
            }
            $values[] = $value;
        }

        return new self(...$values);
    }

    /** Bangladeshi mobile number in local form 01XXXXXXXXX, or null if not valid. */
    public static function normaliseBdMobile(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '880')) {
            $digits = '0' . substr($digits, 3);
        }

        return preg_match('/^01[3-9]\d{8}$/', $digits) ? $digits : null;
    }

    /** Applink runs on Banglalink only: prefixes 019 and 014. */
    public static function isBanglalink(string $localMobile): bool
    {
        return (bool) preg_match('/^01[94]\d{8}$/', $localMobile);
    }

    /** The only place the tel: address is built. No '+', as the OTP API publishes. */
    public static function toTelAddress(string $localMobile): string
    {
        return 'tel:880' . substr($localMobile, 1);
    }

    /** Sends the OTP SMS. Returns the referenceNo (keep it server-side only). */
    public function requestOtp(string $localMobile): string
    {
        $data = $this->post('otp-request', $this->requestUrl, [
            'subscriberId' => self::toTelAddress($localMobile),
        ]);
        $referenceNo = (string) ($data['referenceNo'] ?? '');
        if ($referenceNo === '') {
            throw new ApplinkException('E1856', 'No referenceNo in response', 'otp-request');
        }

        return $referenceNo;
    }

    /**
     * Verifies the code the user typed.
     *
     * @return array{subscriberId: string, subscriptionStatus: string}
     */
    public function verifyOtp(string $referenceNo, string $otp): array
    {
        $data = $this->post('otp-verify', $this->verifyUrl, [
            'referenceNo' => $referenceNo,
            'otp'         => $otp,
        ]);

        return [
            'subscriberId'       => (string) ($data['subscriberId'] ?? ''),
            'subscriptionStatus' => strtoupper(rtrim(trim((string) ($data['subscriptionStatus'] ?? '')), '.')),
        ];
    }

    /** Constant-time check of the credentials Applink sends inside a notification. */
    public function matchesCredentials(string $applicationId, string $password): bool
    {
        return hash_equals($this->applicationId, $applicationId)
            && hash_equals($this->password, $password);
    }

    /**
     * @param array<string, string> $body
     * @return array<string, mixed>
     */
    private function post(string $service, string $url, array $body): array
    {
        $payload = json_encode(
            ['applicationId' => $this->applicationId, 'password' => $this->password] + $body,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        );

        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException("[applink] {$service}: could not initialise cURL");
        }
        curl_setopt_array($handle, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json;charset=utf-8'],
            // Never disable TLS verification: the body carries the API key.
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $raw = curl_exec($handle);
        $error = curl_error($handle);
        if ($raw === false) {
            throw new RuntimeException("[applink] {$service}: transport failure: {$error}");
        }

        // Applink answers HTTP 200 even for failures; statusCode is the outcome.
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            throw new RuntimeException("[applink] {$service}: non-JSON response");
        }
        $statusCode = (string) ($data['statusCode'] ?? '');
        if ($statusCode !== 'S1000') {
            throw new ApplinkException($statusCode, (string) ($data['statusDetail'] ?? ''), $service);
        }

        return $data;
    }
}

/* ── Phone verification storage and limits ─────────────────────────────── */

const OTP_TTL_SECONDS          = 300; // Applink OTP is valid five minutes
const OTP_RESEND_COOLDOWN      = 60;
const OTP_MAX_PER_PHONE_HOUR   = 3;
const OTP_MAX_PER_IP_HOUR      = 10;
const OTP_MAX_VERIFY_ATTEMPTS  = 5;

function phoneVerificationReady(PDO $pdo): bool
{
    static $ready = null;
    if ($ready === null) {
        $stmt = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('phone_verifications','otp_requests','applink_subscription_events')");
        $ready = (int) $stmt->fetchColumn() === 3;
    }

    return $ready;
}

/** Returns null when allowed, otherwise the number of seconds to wait. Records the request when allowed. */
function otpRateLimitWait(PDO $pdo, string $localMobile, string $ip): ?int
{
    $phoneHash = hash('sha256', $localMobile);

    $last = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, MAX(requested_at), NOW()) FROM otp_requests WHERE phone_hash = ?");
    $last->execute([$phoneHash]);
    $since = $last->fetchColumn();
    if ($since !== null && $since !== false && (int) $since < OTP_RESEND_COOLDOWN) {
        return OTP_RESEND_COOLDOWN - (int) $since;
    }

    $count = $pdo->prepare("SELECT COUNT(*) FROM otp_requests WHERE phone_hash = ? AND requested_at > NOW() - INTERVAL 1 HOUR");
    $count->execute([$phoneHash]);
    $byIp = $pdo->prepare("SELECT COUNT(*) FROM otp_requests WHERE ip = ? AND requested_at > NOW() - INTERVAL 1 HOUR");
    $byIp->execute([$ip]);
    if ((int) $count->fetchColumn() >= OTP_MAX_PER_PHONE_HOUR || (int) $byIp->fetchColumn() >= OTP_MAX_PER_IP_HOUR) {
        return 3600;
    }

    $pdo->prepare("INSERT INTO otp_requests (phone_hash, ip) VALUES (?, ?)")->execute([$phoneHash, $ip]);
    $pdo->exec("DELETE FROM otp_requests WHERE requested_at < NOW() - INTERVAL 1 DAY");

    return null;
}

function maskPhone(string $localMobile): string
{
    return substr($localMobile, 0, 3) . '*****' . substr($localMobile, -3);
}
