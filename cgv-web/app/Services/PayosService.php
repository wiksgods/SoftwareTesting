<?php

namespace App\Services;

use App\Exceptions\SeatConflictException;
use App\Models\DonHang;
use App\Models\GiaoDich;
use App\Models\GiaoDichThanhToan;
use App\Repositories\DonHangVeRepository;
use App\Repositories\KhachHangRepository;
use App\Repositories\SuatChieuRepository;
use App\Support\CgvFormat;
use Carbon\Carbon;
use Composer\CaBundle\CaBundle;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Tầng nghiệp vụ (BLL): Tích hợp cổng thu VietQR (payOS Payin API v2) & kênh chi hoàn tiền (payOS Payouts API v1).
 */
class PayosService
{
    public function __construct(
        private BookingService $bookingService,
        private DonHangVeRepository $orderRepo,
        private SuatChieuRepository $showtimeRepo,
        private KhachHangRepository $customerRepo,
    ) {}

    /**
     * Trạng thái cấu hình Kênh thu (Payin v2).
     *
     * @return array{configured: bool, reason: ?string}
     */
    public function configStatus(): array
    {
        $clientId = trim((string) config('services.payos.client_id', ''));
        $apiKey = trim((string) config('services.payos.api_key', ''));
        $checksumKey = trim((string) config('services.payos.checksum_key', ''));

        if ($clientId === '' || $apiKey === '' || $checksumKey === '') {
            return [
                'configured' => false,
                'reason' => 'Chưa cấu hình đủ PAYOS_CLIENT_ID, PAYOS_API_KEY và PAYOS_CHECKSUM_KEY trong .env.',
            ];
        }

        if (strlen($checksumKey) < 60) {
            return [
                'configured' => false,
                'reason' => 'PAYOS_CHECKSUM_KEY trong .env chưa đủ 64 ký tự (hãy bấm nút Sao chép Checksum Key trên my.payos.vn).',
            ];
        }

        return ['configured' => true, 'reason' => null];
    }

    /**
     * Lấy bộ thông số Kênh chi payOS (ưu tiên PAYOS_PAYOUT_*, nếu để trống sẽ dùng chung bộ PAYOS_* khi tổ chức bật cả Thu & Chi).
     *
     * @return array{client_id: string, api_key: string, checksum_key: string, using_shared_keys: bool}
     */
    private function resolvePayoutCredentials(): array
    {
        $payoutClientId = trim((string) config('services.payos.payout_client_id', ''));
        $payoutApiKey = trim((string) config('services.payos.payout_api_key', ''));
        $payoutChecksum = trim((string) config('services.payos.payout_checksum_key', ''));

        if ($payoutClientId !== '' || $payoutApiKey !== '' || $payoutChecksum !== '') {
            return [
                'client_id' => $payoutClientId,
                'api_key' => $payoutApiKey,
                'checksum_key' => $payoutChecksum,
                'using_shared_keys' => false,
            ];
        }

        return [
            'client_id' => trim((string) config('services.payos.client_id', '')),
            'api_key' => trim((string) config('services.payos.api_key', '')),
            'checksum_key' => trim((string) config('services.payos.checksum_key', '')),
            'using_shared_keys' => true,
        ];
    }

    /**
     * Trạng thái cấu hình Kênh chi hoàn tiền (payOS Payouts API v1).
     * Hỗ trợ bộ key riêng (PAYOS_PAYOUT_*) hoặc dùng chung bộ key payOS hiện tại nếu bật cả Thu & Chi.
     *
     * @return array{configured: bool, auto_refund_late_payment: bool, using_shared_keys: bool, reason: ?string}
     */
    public function payoutConfigStatus(): array
    {
        $creds = $this->resolvePayoutCredentials();
        $autoRefund = (bool) config('services.payos.auto_refund_late_payment', false);

        if ($creds['client_id'] === '' || $creds['api_key'] === '' || $creds['checksum_key'] === '') {
            return [
                'configured' => false,
                'auto_refund_late_payment' => $autoRefund,
                'using_shared_keys' => $creds['using_shared_keys'],
                'reason' => 'Chưa cấu hình khóa API payOS (PAYOS_PAYOUT_* hoặc PAYOS_*) trong .env.',
            ];
        }

        if (strlen($creds['checksum_key']) < 60) {
            return [
                'configured' => false,
                'auto_refund_late_payment' => $autoRefund,
                'using_shared_keys' => $creds['using_shared_keys'],
                'reason' => 'Checksum Key Kênh chi chưa đủ 64 ký tự.',
            ];
        }

        return [
            'configured' => true,
            'auto_refund_late_payment' => $autoRefund,
            'using_shared_keys' => $creds['using_shared_keys'],
            'reason' => null,
        ];
    }

    public function buildCreateSignature(
        int $amount,
        string $cancelUrl,
        string $description,
        int $orderCode,
        string $returnUrl
    ): string {
        $checksumKey = trim((string) config('services.payos.checksum_key', ''));
        $dataString = "amount={$amount}&cancelUrl={$cancelUrl}&description={$description}&orderCode={$orderCode}&returnUrl={$returnUrl}";

        return hash_hmac('sha256', $dataString, $checksumKey);
    }

    /**
     * Ký payload cho payOS Payouts API v1 (POST /v1/payouts) theo chuẩn sắp xếp khóa tăng dần + HMAC-SHA256.
     *
     * @param  array<string, mixed>  $payload
     */
    public function buildPayoutSignature(array $payload, ?string $checksumKey = null): string
    {
        $key = trim((string) ($checksumKey ?? $this->resolvePayoutCredentials()['checksum_key']));
        $sorted = self::sortRecursive($payload);
        $parts = [];

        foreach ($sorted as $k => $v) {
            if ($v === null || $v === 'undefined' || $v === 'null') {
                $valStr = '';
            } elseif (is_array($v)) {
                $valStr = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
            } elseif (is_bool($v)) {
                $valStr = $v ? 'true' : 'false';
            } else {
                $valStr = (string) $v;
            }
            $parts[] = rawurlencode((string) $k).'='.rawurlencode($valStr);
        }

        return hash_hmac('sha256', implode('&', $parts), $key);
    }

    private function resolveCaBundlePath(): ?string
    {
        $candidates = [
            trim((string) config('services.payos.ca_bundle', '')),
            trim((string) ini_get('curl.cainfo')),
            trim((string) ini_get('openssl.cafile')),
        ];

        if (class_exists(CaBundle::class)) {
            try {
                $candidates[] = (string) CaBundle::getSystemCaRootBundlePath();
                $candidates[] = (string) CaBundle::getBundledCaBundlePath();
            } catch (Throwable) {
            }
        }

        $candidates[] = 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt';
        $candidates[] = '/etc/ssl/certs/ca-certificates.crt';
        $candidates[] = '/etc/pki/tls/certs/ca-bundle.crt';

        foreach ($candidates as $path) {
            if ($path !== '' && is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    private function httpClient(?int $timeoutSeconds = null, int $retries = 2, bool $usePayoutCredentials = false, array $extraHeaders = []): PendingRequest
    {
        $connectTimeout = max(3, (int) config('services.payos.connect_timeout', 8));
        $timeout = max(5, $timeoutSeconds ?? (int) config('services.payos.timeout', 25));
        $caBundle = $this->resolveCaBundlePath();

        $client = $caBundle
            ? Http::withOptions(['verify' => $caBundle])
            : Http::withOptions([]);

        $payoutCreds = $usePayoutCredentials ? $this->resolvePayoutCredentials() : null;
        $clientId = $usePayoutCredentials
            ? $payoutCreds['client_id']
            : trim((string) config('services.payos.client_id', ''));
        $apiKey = $usePayoutCredentials
            ? $payoutCreds['api_key']
            : trim((string) config('services.payos.api_key', ''));

        $headers = array_merge([
            'x-client-id' => $clientId,
            'x-api-key' => $apiKey,
        ], $extraHeaders);

        $request = $client
            ->connectTimeout($connectTimeout)
            ->timeout($timeout)
            ->acceptJson()
            ->withHeaders($headers);

        if ($retries > 0) {
            $sleepMs = app()->runningUnitTests() ? 10 : 400;
            $request = $request->retry(1 + $retries, $sleepMs, function (Throwable $e): bool {
                if ($e instanceof ConnectionException) {
                    return true;
                }
                if ($e instanceof RequestException) {
                    return in_array($e->response->status(), [408, 429, 500, 502, 503, 504], true);
                }

                return false;
            }, throw: false);
        }

        return $request;
    }

    private function formatConnectionErrorMessage(Throwable $e, string $prefix): string
    {
        $raw = $e->getMessage();
        $lower = strtolower($raw);
        if (str_contains($lower, 'timed out') || str_contains($lower, 'curl error 28')) {
            return 'Máy chủ payOS đang phản hồi chậm quá thời gian chờ. Vui lòng thử lại.';
        }

        return $prefix.': '.$raw;
    }

    /**
     * Tạo lệnh chi hoàn tiền qua payOS Payouts API v1 (POST /v1/payouts).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createPayout(array $params): array
    {
        $cfg = $this->payoutConfigStatus();
        if (! $cfg['configured']) {
            return [
                'ok' => false,
                'configured' => false,
                'message' => $cfg['reason'],
            ];
        }

        $amount = (int) ($params['amount'] ?? 0);
        if ($amount <= 0) {
            return [
                'ok' => false,
                'configured' => true,
                'message' => 'Số tiền hoàn qua payOS Payout phải lớn hơn 0 đ.',
            ];
        }

        $toBin = preg_replace('/\D/', '', (string) ($params['to_bin'] ?? ''));
        $toAccountNumber = preg_replace('/\s+/', '', trim((string) ($params['to_account_number'] ?? '')));
        if (strlen((string) $toBin) !== 6 || $toAccountNumber === '') {
            return [
                'ok' => false,
                'configured' => true,
                'message' => 'Thiếu mã BIN ngân hàng (6 chữ số) hoặc số tài khoản người nhận để hoàn qua payOS Payout.',
            ];
        }

        $referenceId = trim((string) ($params['reference_id'] ?? ('RF-'.now()->format('YmdHis').'-'.random_int(100, 999))));
        $idempotencyKey = trim((string) ($params['idempotency_key'] ?? $referenceId));
        $rawDesc = (string) ($params['description'] ?? ('Hoan ve CGV '.$referenceId));
        $asciiDesc = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $rawDesc) ?: $rawDesc;
        $cleanDesc = trim((string) preg_replace('/[^A-Za-z0-9 \-]/', '', $asciiDesc));
        $description = substr($cleanDesc !== '' ? $cleanDesc : 'Hoan ve CGV', 0, 25);

        $payload = [
            'referenceId' => $referenceId,
            'amount' => $amount,
            'description' => $description,
            'toBin' => (string) $toBin,
            'toAccountNumber' => $toAccountNumber,
            'category' => ['refund'],
        ];

        $signature = $this->buildPayoutSignature($payload);
        $baseUrl = rtrim((string) config('services.payos.base_url', 'https://api-merchant.payos.vn'), '/');

        try {
            $response = $this->httpClient(
                isset($params['timeout']) ? (int) $params['timeout'] : 20,
                1,
                true,
                [
                    'x-idempotency-key' => $idempotencyKey,
                    'x-signature' => $signature,
                ]
            )->post("{$baseUrl}/v1/payouts", $payload);

            $json = $response->json();
            $rawBody = is_array($json) ? json_encode($json, JSON_UNESCAPED_UNICODE) : $response->body();

            if ($response->failed() || ! is_array($json) || (string) ($json['code'] ?? '') !== '00' || empty($json['data'])) {
                $desc = is_array($json) ? (string) ($json['desc'] ?? 'Lỗi tạo lệnh chi payOS') : 'HTTP '.$response->status();
                Log::warning('payOS createPayout rejected', [
                    'referenceId' => $referenceId,
                    'status' => $response->status(),
                    'code' => is_array($json) ? ($json['code'] ?? null) : null,
                    'desc' => $desc,
                ]);

                return [
                    'ok' => false,
                    'configured' => true,
                    'message' => "payOS Payout từ chối lệnh hoàn ({$desc}).",
                    'raw' => $rawBody,
                ];
            }

            $data = $json['data'];

            return [
                'ok' => true,
                'configured' => true,
                'payout_id' => (string) ($data['id'] ?? $referenceId),
                'reference_id' => (string) ($data['referenceId'] ?? $referenceId),
                'approval_state' => strtoupper((string) ($data['approvalState'] ?? 'COMPLETED')),
                'data' => $data,
                'raw' => $rawBody,
            ];
        } catch (Throwable $e) {
            Log::warning('payOS createPayout exception', [
                'referenceId' => $referenceId,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'configured' => true,
                'message' => $this->formatConnectionErrorMessage($e, 'Không kết nối được Kênh chi payOS Payout'),
                'raw' => $e->getMessage(),
            ];
        }
    }

    /**
     * Tra cứu trạng thái lệnh chi hoàn tiền payOS (GET /v1/payouts/{id}).
     *
     * @return array<string, mixed>
     */
    public function getPayoutStatus(string $payoutId): array
    {
        $cfg = $this->payoutConfigStatus();
        if (! $cfg['configured']) {
            return ['ok' => false, 'configured' => false, 'message' => $cfg['reason']];
        }

        try {
            $baseUrl = rtrim((string) config('services.payos.base_url', 'https://api-merchant.payos.vn'), '/');
            $response = $this->httpClient(15, 1, true)->get("{$baseUrl}/v1/payouts/{$payoutId}");
            $json = $response->json();

            if ($response->failed() || ! is_array($json) || (string) ($json['code'] ?? '') !== '00' || empty($json['data'])) {
                $desc = is_array($json) ? (string) ($json['desc'] ?? 'Không kiểm tra được lệnh chi payOS') : 'HTTP '.$response->status();

                return ['ok' => false, 'configured' => true, 'message' => $desc];
            }

            return ['ok' => true, 'configured' => true, 'data' => $json['data']];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'configured' => true,
                'message' => $this->formatConnectionErrorMessage($e, 'Không truy vấn được trạng thái payOS Payout'),
            ];
        }
    }

    /**
     * Trích xuất thông tin giao dịch & tài khoản đối ứng (counterAccount) từ payOS Webhook hoặc GET /v2/payment-requests/{id}.
     *
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    public function extractPaymentMeta(array $source): array
    {
        $data = is_array($source['data'] ?? null) ? $source['data'] : $source;
        $firstTx = (isset($data['transactions']) && is_array($data['transactions']) && isset($data['transactions'][0]) && is_array($data['transactions'][0]))
            ? $data['transactions'][0]
            : [];

        $rawBankId = trim((string) ($firstTx['counterAccountBankId'] ?? $data['counterAccountBankId'] ?? ''));
        $bankName = trim((string) ($firstTx['counterAccountBankName'] ?? $data['counterAccountBankName'] ?? ''));
        $accountNumber = trim((string) ($firstTx['counterAccountNumber'] ?? $data['counterAccountNumber'] ?? ''));
        $accountName = trim((string) ($firstTx['counterAccountName'] ?? $data['counterAccountName'] ?? ''));
        $amount = (int) ($firstTx['amount'] ?? $data['amountPaid'] ?? $data['amount'] ?? 0);
        $gatewayRef = trim((string) ($firstTx['reference'] ?? $data['reference'] ?? ''));

        $napasBin = self::normalizeToNapasBin($rawBankId, $bankName);
        if ($bankName === '' && ($napasBin || $rawBankId !== '')) {
            $bankName = self::bankNameFromBin((string) ($napasBin ?: $rawBankId));
        }

        return [
            'amount' => $amount,
            'gateway_ref' => $gatewayRef !== '' ? $gatewayRef : null,
            'counter_bank_id' => $napasBin ?: ($rawBankId !== '' ? $rawBankId : null),
            'counter_bank_raw_id' => $rawBankId !== '' ? $rawBankId : null,
            'counter_bank_name' => $bankName !== '' ? $bankName : null,
            'counter_account_number' => $accountNumber !== '' ? $accountNumber : null,
            'counter_account_name' => $accountName !== '' ? $accountName : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createPaymentLink(array $params): array
    {
        $cfg = $this->configStatus();
        if (! $cfg['configured']) {
            return [
                'ok' => false,
                'configured' => false,
                'message' => $cfg['reason'],
            ];
        }

        $amount = (int) ($params['amount'] ?? 0);
        if ($amount <= 0) {
            return [
                'ok' => false,
                'configured' => true,
                'message' => 'Số tiền thanh toán bằng 0 đ, không cần tạo mã VietQR.',
            ];
        }

        $hasExplicitOrderCode = isset($params['order_code']);
        $returnUrl = (string) ($params['return_url'] ?? (config('services.payos.return_url') ?: route('payos.return')));
        $cancelUrl = (string) ($params['cancel_url'] ?? (config('services.payos.cancel_url') ?: route('payos.cancel')));
        $timeout = isset($params['timeout']) ? (int) $params['timeout'] : null;
        $retries = isset($params['retries']) ? max(0, (int) $params['retries']) : 2;
        $baseUrl = rtrim((string) config('services.payos.base_url', 'https://api-merchant.payos.vn'), '/');
        $expiredAt = isset($params['expired_at']) && (int) $params['expired_at'] > now()->addSeconds(30)->timestamp
            ? (int) $params['expired_at']
            : now()->addMinutes(10)->timestamp;

        try {
            $maxOrderAttempts = $hasExplicitOrderCode ? 1 : 2;
            $response = null;
            $json = null;

            for ($attempt = 0; $attempt < $maxOrderAttempts; $attempt++) {
                $orderCode = $hasExplicitOrderCode
                    ? (int) $params['order_code']
                    : (int) (now()->format('ymdHis').str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT));
                $rawDesc = strtoupper((string) ($params['description'] ?? ('CGV'.substr((string) $orderCode, -6))));
                $cleanDesc = trim((string) preg_replace('/[^A-Z0-9 ]/', '', $rawDesc));
                // Giới hạn tối đa 9 ký tự cho mọi loại tài khoản ngân hàng liên kết payOS
                $description = substr($cleanDesc !== '' ? $cleanDesc : ('CGV'.substr((string) $orderCode, -6)), 0, 9);

                $signature = $this->buildCreateSignature($amount, $cancelUrl, $description, $orderCode, $returnUrl);

                $payload = [
                    'orderCode' => $orderCode,
                    'amount' => $amount,
                    'description' => $description,
                    'cancelUrl' => $cancelUrl,
                    'returnUrl' => $returnUrl,
                    'expiredAt' => $expiredAt,
                    'signature' => $signature,
                ];

                if (! empty($params['items']) && is_array($params['items'])) {
                    $payload['items'] = $params['items'];
                }

                $response = $this->httpClient($timeout, $retries)
                    ->post("{$baseUrl}/v2/payment-requests", $payload);
                $json = $response->json();

                // Nếu trùng mã orderCode ngẫu nhiên (code 231), tự sinh orderCode mới và gọi lại 1 lần
                if (! $hasExplicitOrderCode && is_array($json) && (string) ($json['code'] ?? '') === '231' && $attempt + 1 < $maxOrderAttempts) {
                    continue;
                }

                break;
            }

            if (! $response || $response->failed() || ! is_array($json) || ($json['code'] ?? '') !== '00' || empty($json['data'])) {
                $desc = is_array($json) ? ($json['desc'] ?? 'Lỗi tạo link payOS') : 'HTTP '.($response?->status() ?? 0);
                Log::warning('payOS createPaymentLink rejected', [
                    'status' => $response?->status(),
                    'code' => is_array($json) ? ($json['code'] ?? null) : null,
                    'desc' => $desc,
                ]);

                return [
                    'ok' => false,
                    'configured' => true,
                    'message' => "payOS từ chối tạo QR ({$desc}).",
                ];
            }

            $data = $json['data'];
            $bin = (string) ($data['bin'] ?? '');
            $qrCode = (string) ($data['qrCode'] ?? '');

            $data['bankName'] = self::bankNameFromBin($bin);
            $data['qrSvg'] = $qrCode !== '' ? CgvFormat::qrSvg($qrCode, 156, 1) : null;

            return [
                'ok' => true,
                'configured' => true,
                'data' => $data,
            ];
        } catch (Throwable $e) {
            Log::warning('payOS createPaymentLink exception', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'configured' => true,
                'message' => $this->formatConnectionErrorMessage($e, 'Không kết nối được tới payOS'),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getPaymentStatus(int|string $orderCode, ?int $timeoutSeconds = null): array
    {
        $cfg = $this->configStatus();
        if (! $cfg['configured']) {
            return ['ok' => false, 'configured' => false, 'message' => $cfg['reason']];
        }

        try {
            $baseUrl = rtrim((string) config('services.payos.base_url', 'https://api-merchant.payos.vn'), '/');
            $response = $this->httpClient($timeoutSeconds ?? 12, 1)
                ->get("{$baseUrl}/v2/payment-requests/{$orderCode}");

            $json = $response->json();
            if ($response->failed() || ! is_array($json) || ($json['code'] ?? '') !== '00' || empty($json['data'])) {
                $desc = is_array($json) ? ($json['desc'] ?? 'Không kiểm tra được trạng thái payOS') : 'HTTP '.$response->status();
                Log::warning('payOS getPaymentStatus failed', [
                    'orderCode' => $orderCode,
                    'status' => $response->status(),
                    'desc' => $desc,
                ]);

                return [
                    'ok' => false,
                    'configured' => true,
                    'message' => $desc,
                ];
            }

            return [
                'ok' => true,
                'configured' => true,
                'data' => $json['data'],
            ];
        } catch (Throwable $e) {
            Log::warning('payOS getPaymentStatus exception', [
                'orderCode' => $orderCode,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'configured' => true,
                'message' => $this->formatConnectionErrorMessage($e, 'Không thể truy vấn payOS'),
            ];
        }
    }

    /**
     * Xác thực chữ ký Webhook payOS theo chuẩn ksort + HMAC_SHA256.
     *
     * @param  array<string, mixed>  $webhookBody
     */
    public function verifyWebhookSignature(array $webhookBody): bool
    {
        $checksumKey = trim((string) config('services.payos.checksum_key', ''));
        if ($checksumKey === '' || empty($webhookBody['data']) || ! is_array($webhookBody['data']) || empty($webhookBody['signature'])) {
            return false;
        }

        $data = $webhookBody['data'];
        ksort($data);

        $parts = [];
        foreach ($data as $key => $value) {
            if ($value === null || $value === 'null' || $value === 'undefined') {
                $strVal = '';
            } elseif (is_array($value)) {
                $sorted = array_map(fn ($item) => is_array($item) ? self::sortRecursive($item) : $item, $value);
                $strVal = json_encode($sorted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
            } elseif (is_bool($value)) {
                $strVal = $value ? 'true' : 'false';
            } else {
                $strVal = (string) $value;
            }
            $parts[] = $key.'='.$strVal;
        }

        $expected = hash_hmac('sha256', implode('&', $parts), $checksumKey);

        return hash_equals($expected, (string) $webhookBody['signature']);
    }

    /**
     * Nhận diện payload kiểm thử xác minh Webhook URL từ trang quản trị my.payos.vn
     * (payOS gửi mẫu orderCode=123 / description=VQRIO123 và yêu cầu HTTP 200).
     *
     * @param  array<string, mixed>  $webhookBody
     */
    public function isVerificationWebhook(array $webhookBody): bool
    {
        $data = is_array($webhookBody['data'] ?? null) ? $webhookBody['data'] : [];
        $orderCode = (int) ($data['orderCode'] ?? 0);
        $description = trim((string) ($data['description'] ?? ''));
        $paymentLinkId = trim((string) ($data['paymentLinkId'] ?? ''));

        return $orderCode === 123
            || in_array($description, ['VQRIO123', 'Ma giao dich thu nghiem'], true)
            || $paymentLinkId === '124c33293c43417ab7879e14c8d9eb18';
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function rememberPendingContext(int|string $orderCode, array $context): void
    {
        $context['orderCode'] = (int) $orderCode;
        $context['expiresAt'] = $context['expiresAt'] ?? now()->addMinutes(10)->timestamp;
        Cache::put("payos_pending:{$orderCode}", $context, now()->addHours(24));
        session(['payos_pending_order' => $context]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPendingContext(int|string $orderCode): ?array
    {
        $cached = Cache::get("payos_pending:{$orderCode}");
        if (is_array($cached)) {
            return $cached;
        }

        $sess = session('payos_pending_order');
        if (is_array($sess) && (string) ($sess['orderCode'] ?? '') === (string) $orderCode) {
            return $sess;
        }

        return null;
    }

    /**
     * Kiểm tra mã payOS có gắn với đơn chờ nào (trong Cache/Session hoặc trong bảng don_hang) hay không.
     */
    public function hasTrackedOrder(int|string $orderCode): bool
    {
        $reference = 'PAYOS-'.$orderCode;

        return $this->orderRepo->findOrderByPaymentReference($reference) !== null
            || $this->getPendingContext($orderCode) !== null
            || $this->orderRepo->findOrderByGatewayCode($reference) !== null;
    }

    /**
     * Tạo hoặc tái sử dụng mã VietQR payOS cho bản nháp đặt vé trực tuyến hiện tại.
     *
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function getOrCreateForBookingDraft(string $showtimeId, array $draft, array $summary, ?string $customerId = null, bool $forceNew = false, array $options = []): array
    {
        $amount = (int) ($summary['totalPayable'] ?? 0);
        if ($amount <= 0) {
            session()->forget('payos_pending_order');

            return [
                'ok' => false,
                'configured' => true,
                'zero_amount' => true,
                'message' => 'Đơn hàng 0 đ không cần thanh toán qua VietQR.',
            ];
        }

        $seats = array_values($summary['seats'] ?? []);
        sort($seats);
        $combos = $draft['comboQuantities'] ?? [];
        ksort($combos);
        $voucher = strtoupper(trim((string) ($draft['voucherCode'] ?? '')));
        $redeem = ! empty($draft['redeemPoints']);
        $holdOrderId = (string) ($draft['holdOrderId'] ?? session('active_hold_order_id') ?? '');
        $holdOrder = $holdOrderId !== '' ? DonHang::find($holdOrderId) : null;

        $fingerprint = md5(json_encode([
            'showtime' => $showtimeId,
            'holdOrderId' => $holdOrderId,
            'seats' => $seats,
            'combos' => $combos,
            'voucher' => $voucher,
            'redeem' => $redeem,
            'amount' => $amount,
        ]));

        $existing = session('payos_pending_order');
        $notExpired = empty($existing['expiresAt']) || time() < ((int) $existing['expiresAt'] - 60);
        if (
            ! $forceNew
            && $notExpired
            && is_array($existing)
            && ($existing['flow'] ?? '') === 'booking'
            && ($existing['fingerprint'] ?? '') === $fingerprint
            && ! empty($existing['payos']['qrCode'])
        ) {
            $cachedPayos = $existing['payos'];
            $cachedPayos['qrSvg'] = CgvFormat::qrSvg((string) $cachedPayos['qrCode'], 156, 1);

            return [
                'ok' => true,
                'configured' => true,
                'data' => $cachedPayos,
            ];
        }

        $items = [
            [
                'name' => 'Ve '.$showtimeId.' ('.implode(',', $seats).')',
                'quantity' => max(1, count($seats)),
                'price' => (int) ($summary['ticketSubtotal'] ?? $amount),
            ],
        ];

        $createParams = [
            'amount' => $amount,
            'items' => $items,
        ];
        if ($holdOrder?->han_giu_cho && $holdOrder->han_giu_cho->gt(now()->addSeconds(30))) {
            $createParams['expired_at'] = $holdOrder->han_giu_cho->timestamp;
        }
        if (isset($options['timeout'])) {
            $createParams['timeout'] = (int) $options['timeout'];
        }
        if (isset($options['retries'])) {
            $createParams['retries'] = (int) $options['retries'];
        }

        $res = $this->createPaymentLink($createParams);

        if (! empty($res['ok']) && ! empty($res['data'])) {
            $orderCode = $res['data']['orderCode'];
            $reference = 'PAYOS-'.$orderCode;

            // Gắn mã tra cứu payOS trực tiếp vào đơn giữ chỗ trong DB để nhận diện cả khi thanh toán trễ sau khi Cache hết hạn
            if ($holdOrder && in_array($holdOrder->trang_thai, [DonHang::STATUS_PENDING, DonHang::STATUS_PENDING_GATEWAY], true)) {
                $holdOrder->update([
                    'ma_tra_cuu_cong' => $reference,
                    'trang_thai_cong' => 'QR_CREATED',
                ]);
            }

            $this->rememberPendingContext($orderCode, [
                'flow' => 'booking',
                'fingerprint' => $fingerprint,
                'ma_suat' => $showtimeId,
                'ma_kh' => $customerId ?? 'KH01',
                'seats' => $seats,
                'combo_quantities' => $combos,
                'voucher_code' => $voucher,
                'redeem_points' => $redeem,
                'payment_method' => $draft['paymentMethod'] ?? 'VietQR / Ngân hàng (payOS)',
                'hold_order_id' => $holdOrderId !== '' ? $holdOrderId : null,
                'is_pos' => false,
                'amount' => $amount,
                'expiresAt' => $holdOrder?->han_giu_cho?->timestamp ?? now()->addMinutes(10)->timestamp,
                'payos' => collect($res['data'])->except('qrSvg')->all(),
            ]);
        }

        return $res;
    }

    /**
     * Xuất vé / lưu hóa đơn F&B idempotent sau khi payOS xác nhận PAID (webhook, polling hoặc returnUrl).
     * Xử lý cả trường hợp nhận tiền trễ khi quá hạn giữ chỗ hoặc ghế đã bị khách khác đặt -> ghi nhận Cần hoàn tiền / tự động hoàn qua payOS Payout.
     *
     * @param  array<string, mixed>  $paymentMeta
     */
    public function finalizePaidOrder(int|string $orderCode, array $paymentMeta = []): ?DonHang
    {
        $reference = 'PAYOS-'.$orderCode;
        $existing = $this->orderRepo->findOrderByPaymentReference($reference);
        if ($existing) {
            return $existing;
        }

        $lock = Cache::lock("payos_finalize:{$orderCode}", 10);

        return $lock->block(5, function () use ($orderCode, $reference, $paymentMeta) {
            $recheck = $this->orderRepo->findOrderByPaymentReference($reference);
            if ($recheck) {
                return $recheck;
            }

            $context = $this->getPendingContext($orderCode);
            $dbOrder = $this->orderRepo->findOrderByGatewayCode($reference);
            if (! $dbOrder && ! empty($context['hold_order_id'])) {
                $dbOrder = DonHang::find((string) $context['hold_order_id']);
            }

            if (! $context && ! $dbOrder) {
                throw new RuntimeException("Không tìm thấy thông tin đơn chờ cho mã payOS #{$orderCode}.");
            }

            // Idempotent nếu đơn đã được gắn cờ Cần hoàn tiền hoặc Hoàn tiền trước đó
            if ($dbOrder && ($dbOrder->needsRefund() || $dbOrder->isFullyRefunded())) {
                return $dbOrder->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets']);
            }

            $flow = $context['flow'] ?? 'booking';
            if ($flow === 'concessions') {
                $don = $this->bookingService->createConcessionOrder(
                    $context['combo_quantities'] ?? [],
                    $context['payment_method'] ?? 'QR / Ví điện tử (payOS)',
                    $context['ma_nv'] ?? 'NV01',
                    $reference
                );
                $this->enrichOrderCounterAccount($don, $orderCode, $paymentMeta);
                $this->clearSessionAfterFinalize($orderCode, $flow, $don->ma_don);

                return $don->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets']);
            }

            // Kiểm tra trước trường hợp đơn giữ chỗ đã hết hạn hoặc bị hủy trong DB (tiền về trễ)
            $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
            if ($dbOrder) {
                $holdAlreadyExpired = in_array($dbOrder->trang_thai, [DonHang::STATUS_EXPIRED, DonHang::STATUS_CANCELLED], true)
                    || ($dbOrder->trang_thai === DonHang::STATUS_PENDING && $dbOrder->han_giu_cho && $dbOrder->han_giu_cho->lte($nowVn));

                if ($holdAlreadyExpired) {
                    $lateDon = $this->handleLatePaymentNeedsRefund(
                        $orderCode,
                        $context,
                        $dbOrder,
                        $paymentMeta,
                        'Tiền chuyển khoản payOS về sau khi hết thời gian giữ ghế — ghế đã được giải phóng nên hệ thống chuyển sang quy trình hoàn tiền.'
                    );
                    $this->clearSessionAfterFinalize($orderCode, $flow, $lateDon->ma_don);

                    return $lateDon;
                }
            }

            // Xác định danh sách ghế & combo từ context hoặc fallback từ DB hold order
            $seats = $context['seats'] ?? [];
            if (count($seats) === 0 && $dbOrder && $dbOrder->ghe_tom_tat) {
                $seats = array_values(array_filter(array_map('trim', explode(',', (string) $dbOrder->ghe_tom_tat))));
            }
            $combos = $context['combo_quantities'] ?? [];
            if (count($combos) === 0 && $dbOrder) {
                $dbOrder->loadMissing('chiTietCombos');
                foreach ($dbOrder->chiTietCombos as $line) {
                    $combos[$line->ma_combo] = (int) $line->so_luong;
                }
            }

            try {
                $don = $this->bookingService->completeOrder([
                    'ma_suat' => $context['ma_suat'] ?? $dbOrder?->ma_suat,
                    'ma_kh' => $context['ma_kh'] ?? $dbOrder?->ma_kh,
                    'ma_nv' => $context['ma_nv'] ?? $dbOrder?->ma_nv,
                    'member_phone' => $context['member_phone'] ?? null,
                    'seats' => $seats,
                    'combo_quantities' => $combos,
                    'voucher_code' => $context['voucher_code'] ?? ($dbOrder?->ma_voucher ?? ''),
                    'redeem_points' => (bool) ($context['redeem_points'] ?? false),
                    'payment_method' => $context['payment_method'] ?? ($dbOrder?->phuong_thuc ?? 'VietQR / Ngân hàng (payOS)'),
                    'hold_order_id' => $context['hold_order_id'] ?? $dbOrder?->ma_don,
                    'is_pos' => (bool) ($context['is_pos'] ?? false),
                    'payment_reference' => $reference,
                ]);

                $this->enrichOrderCounterAccount($don, $orderCode, $paymentMeta);
                $this->clearSessionAfterFinalize($orderCode, $flow, $don->ma_don);

                return $don->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets']);
            } catch (SeatConflictException|RuntimeException $e) {
                // Khách ĐÃ chuyển tiền thành công qua payOS nhưng ghế bị mất / quá hạn giữ chỗ / suất đã đóng / voucher hết lượt -> chuyển sang Cần hoàn tiền
                $lateDon = $this->handleLatePaymentNeedsRefund(
                    $orderCode,
                    $context,
                    $dbOrder,
                    $paymentMeta,
                    'Đã nhận tiền payOS nhưng không thể xuất vé ('.$e->getMessage().'). Đơn được chuyển sang trạng thái Cần hoàn tiền.'
                );
                $this->clearSessionAfterFinalize($orderCode, $flow, $lateDon->ma_don);

                return $lateDon;
            }
        });
    }

    /**
     * Ghi nhận trường hợp thanh toán trễ quá giờ giữ chỗ / xung đột ghế -> gắn cờ Cần hoàn tiền và tự động hoàn qua payOS Payout nếu đủ điều kiện.
     *
     * @param  array<string, mixed>|null  $context
     * @param  array<string, mixed>  $paymentMeta
     */
    public function handleLatePaymentNeedsRefund(
        int|string $orderCode,
        ?array $context,
        ?DonHang $dbOrder,
        array $paymentMeta,
        string $reason
    ): DonHang {
        $reference = 'PAYOS-'.$orderCode;
        $nowVn = Carbon::now('Asia/Ho_Chi_Minh');

        $don = DB::transaction(function () use ($orderCode, $reference, $context, $dbOrder, $paymentMeta, $reason, $nowVn): DonHang {
            $existingRefOrder = $this->orderRepo->findOrderByPaymentReference($reference);
            if ($existingRefOrder) {
                return $existingRefOrder;
            }

            $locked = $dbOrder ? DonHang::lockForUpdate()->find($dbOrder->ma_don) : null;
            $paidAmount = (int) ($paymentMeta['amount'] ?? 0);
            if ($paidAmount <= 0) {
                $paidAmount = (int) ($context['amount'] ?? ($locked?->tong_thanh_toan ?? 0));
            }

            if (! $locked) {
                $maDon = 'DH-LATE-'.$nowVn->format('ymd').'-'.substr((string) $orderCode, -4).random_int(10, 99);
                $seatsStr = ! empty($context['seats']) ? implode(', ', (array) $context['seats']) : null;
                $locked = DonHang::create([
                    'ma_don' => mb_substr($maDon, 0, 25),
                    'ma_kh' => $context['ma_kh'] ?? null,
                    'ma_nv' => $context['ma_nv'] ?? null,
                    'kenh_ban' => ! empty($context['is_pos']) ? 'Quầy' : 'Trực tuyến',
                    'thoi_gian_tao' => $nowVn,
                    'tong_tien_ve' => $paidAmount,
                    'tong_tien_combo' => 0,
                    'tien_giam_gia' => 0,
                    'tong_thanh_toan' => $paidAmount,
                    'so_tien_da_hoan' => 0,
                    'so_tien_can_hoan' => $paidAmount,
                    'phuong_thuc' => $context['payment_method'] ?? 'VietQR / Ngân hàng (payOS)',
                    'ma_tra_cuu_cong' => $reference,
                    'ma_suat' => $context['ma_suat'] ?? null,
                    'ghe_tom_tat' => $seatsStr,
                    'ten_nguoi_giu' => 'Khách thanh toán trễ payOS',
                    'trang_thai' => DonHang::STATUS_NEEDS_REFUND,
                ]);
            }

            $trackingCode = $locked->ma_yeu_cau ?: ('HT-LATE-'.substr((string) $orderCode, -6));
            $rawBin = $paymentMeta['counter_bank_id'] ?? $locked->tai_khoan_hoan_bin;
            $bankName = $paymentMeta['counter_bank_name'] ?? null;
            $bankBin = self::normalizeToNapasBin($rawBin, $bankName) ?: $rawBin;
            $bankAcc = $paymentMeta['counter_account_number'] ?? $locked->tai_khoan_hoan_so;
            $bankName = $bankName ?: ($bankBin ? self::bankNameFromBin((string) $bankBin) : null);
            $accHolder = $paymentMeta['counter_account_name'] ?? $locked->tai_khoan_hoan_ten;

            $locked->update([
                'ma_tra_cuu_cong' => $reference,
                'trang_thai' => DonHang::STATUS_NEEDS_REFUND,
                'trang_thai_cong' => 'LATE_PAID_NEED_REFUND',
                'ly_do_cong' => mb_substr($reason, 0, 255),
                'ly_do_hoan_tien' => mb_substr($reason, 0, 255),
                'so_tien_can_hoan' => $paidAmount,
                'tong_thanh_toan' => (int) $locked->tong_thanh_toan > 0 ? (int) $locked->tong_thanh_toan : $paidAmount,
                'han_giu_cho' => null,
                'ma_yeu_cau' => $trackingCode,
                'yeu_cau_ho_tro' => 'Thanh toán trễ sau khi quá hạn giữ ghế — cần hoàn tiền '.CgvFormat::vnd($paidAmount),
                'trang_thai_ho_tro' => 'Cần hoàn tiền',
                'thoi_gian_ho_tro' => $locked->thoi_gian_ho_tro ?? $nowVn,
                'tai_khoan_hoan_bin' => $bankBin,
                'tai_khoan_hoan_so' => $bankAcc,
                'tai_khoan_hoan_ten' => $accHolder,
            ]);
            self::rememberCustomerRefundBank($locked->ma_kh, $bankBin, $bankAcc, $accHolder);

            $this->orderRepo->recordPaymentTransaction([
                'ma_giao_dich' => 'LP-'.$nowVn->format('Ymd').'-'.random_int(1000, 9999),
                'ma_don' => $locked->ma_don,
                'so_ghe' => $locked->ghe_tom_tat,
                'pham_vi_hoan' => GiaoDich::SCOPE_LATE_PAYMENT,
                'loai_giao_dich' => GiaoDich::TYPE_LATE_PAYMENT,
                'phuong_thuc' => $locked->phuong_thuc ?: 'VietQR / Ngân hàng (payOS)',
                'so_tien' => $paidAmount,
                'thoi_gian' => $nowVn,
                'ma_tham_chieu' => $reference,
                'payos_order_code' => (string) $orderCode,
                'so_tai_khoan_nhan' => $bankAcc,
                'ma_ngan_hang_nhan' => $bankBin,
                'ten_ngan_hang_nhan' => $bankName,
                'ten_chu_tai_khoan' => $accHolder,
                'ly_do' => mb_substr($reason, 0, 255),
                'trang_thai' => 'Thành công',
            ]);

            return $locked->fresh();
        }, 3);

        // Nếu hệ thống đã bật tự động hoàn tiền qua Kênh chi payOS Payout và nhận đủ tài khoản đối ứng -> thực hiện hoàn ngay
        $payoutCfg = $this->payoutConfigStatus();
        $amountToRefund = (int) $don->so_tien_can_hoan;
        if (
            $don->needsRefund()
            && $amountToRefund > 0
            && $payoutCfg['configured']
            && $payoutCfg['auto_refund_late_payment']
            && ! empty($don->tai_khoan_hoan_bin)
            && ! empty($don->tai_khoan_hoan_so)
        ) {
            $payoutRef = 'RF-LATE-'.substr((string) $orderCode, -6).'-'.random_int(10, 99);
            $payoutRes = $this->createPayout([
                'reference_id' => $payoutRef,
                'idempotency_key' => 'AUTO-REFUND-PAYOS-'.$orderCode,
                'amount' => $amountToRefund,
                'description' => 'Hoan tien tre CGV '.substr((string) $orderCode, -6),
                'to_bin' => $don->tai_khoan_hoan_bin,
                'to_account_number' => $don->tai_khoan_hoan_so,
            ]);

            $don = DB::transaction(function () use ($don, $orderCode, $amountToRefund, $payoutRef, $payoutRes): DonHang {
                $locked = DonHang::lockForUpdate()->findOrFail($don->ma_don);
                if (! $locked->needsRefund()) {
                    return $locked;
                }

                $now = Carbon::now('Asia/Ho_Chi_Minh');
                if (! empty($payoutRes['ok'])) {
                    $payoutId = (string) ($payoutRes['payout_id'] ?? $payoutRef);
                    $this->orderRepo->recordPaymentTransaction([
                        'ma_giao_dich' => 'RF-'.$now->format('Ymd').'-'.random_int(1000, 9999),
                        'ma_don' => $locked->ma_don,
                        'so_ghe' => $locked->ghe_tom_tat,
                        'pham_vi_hoan' => GiaoDich::SCOPE_LATE_PAYMENT,
                        'loai_giao_dich' => GiaoDich::TYPE_REFUND,
                        'phuong_thuc' => 'payOS Payout (Tự động)',
                        'so_tien' => $amountToRefund,
                        'thoi_gian' => $now,
                        'ma_tham_chieu' => $payoutRef,
                        'payos_order_code' => (string) $orderCode,
                        'payos_payout_id' => $payoutId,
                        'so_tai_khoan_nhan' => $locked->tai_khoan_hoan_so,
                        'ma_ngan_hang_nhan' => $locked->tai_khoan_hoan_bin,
                        'ten_ngan_hang_nhan' => self::bankNameFromBin((string) $locked->tai_khoan_hoan_bin),
                        'ten_chu_tai_khoan' => $locked->tai_khoan_hoan_ten,
                        'ly_do' => 'Tự động hoàn tiền thanh toán trễ quá hạn giữ ghế qua payOS Payout',
                        'phan_hoi_cong' => $payoutRes['raw'] ?? null,
                        'trang_thai' => 'Thành công',
                    ]);

                    $locked->update([
                        'trang_thai' => DonHang::STATUS_REFUNDED,
                        'trang_thai_cong' => 'AUTO_REFUNDED',
                        'so_tien_da_hoan' => $amountToRefund,
                        'so_tien_can_hoan' => 0,
                        'thoi_gian_hoan_cuoi' => $now,
                        'trang_thai_ho_tro' => 'Đã hoàn tiền',
                        'phan_hoi_ho_tro' => 'Hệ thống đã tự động hoàn '.CgvFormat::vnd($amountToRefund).' về tài khoản '.$locked->tai_khoan_hoan_so.' qua payOS Payout (Mã chi: '.$payoutId.').',
                    ]);
                } else {
                    // Ghi nhận thất bại vào bảng giaodich để nhân viên xử lý hoàn thủ công, không làm mất trạng thái Cần hoàn tiền
                    $this->orderRepo->recordLedgerEntry([
                        'ma_giao_dich' => 'RFF-'.$now->format('Ymd').'-'.random_int(1000, 9999),
                        'ma_don' => $locked->ma_don,
                        'so_ghe' => $locked->ghe_tom_tat,
                        'pham_vi' => GiaoDich::SCOPE_LATE_PAYMENT,
                        'loai_giao_dich' => GiaoDich::TYPE_REFUND,
                        'phuong_thuc' => 'payOS Payout (Tự động)',
                        'so_tien' => $amountToRefund,
                        'ma_tham_chieu' => $payoutRef,
                        'payos_order_code' => (string) $orderCode,
                        'so_tai_khoan_nhan' => $locked->tai_khoan_hoan_so,
                        'ma_ngan_hang_nhan' => $locked->tai_khoan_hoan_bin,
                        'ten_ngan_hang_nhan' => self::bankNameFromBin((string) $locked->tai_khoan_hoan_bin),
                        'ten_chu_tai_khoan' => $locked->tai_khoan_hoan_ten,
                        'ly_do' => 'Hoàn tự động payOS Payout thất bại — chuyển hoàn thủ công',
                        'phan_hoi_cong' => (string) ($payoutRes['message'] ?? 'Lỗi kết nối payOS Payout'),
                        'trang_thai' => 'Cần hoàn thủ công',
                        'thoi_gian' => $now,
                    ]);

                    $locked->update([
                        'phan_hoi_ho_tro' => 'Hoàn tự động qua payOS Payout chưa thành công ('.($payoutRes['message'] ?? 'lỗi cổng').'). Nhân viên vui lòng thực hiện hoàn lại tại quầy hoặc chuyển khoản thủ công.',
                    ]);
                }

                return $locked->fresh();
            }, 3);
        }

        return $don->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets']);
    }

    /**
     * Lưu thông tin tài khoản đối ứng từ payOS lên đơn hàng & sổ giao dịch để sẵn sàng hoàn tiền nếu cần.
     *
     * @param  array<string, mixed>  $paymentMeta
     */
    private function enrichOrderCounterAccount(DonHang $don, int|string $orderCode, array $paymentMeta): void
    {
        $rawBin = $paymentMeta['counter_bank_id'] ?? null;
        $bankName = $paymentMeta['counter_bank_name'] ?? null;
        $bin = self::normalizeToNapasBin($rawBin, $bankName) ?: ($rawBin ?: null);
        $acc = $paymentMeta['counter_account_number'] ?? null;
        $holder = $paymentMeta['counter_account_name'] ?? null;
        $bankName = $bankName ?: ($bin ? self::bankNameFromBin((string) $bin) : null);

        $orderUpdates = ['ma_tra_cuu_cong' => 'PAYOS-'.$orderCode];
        if ($bin) {
            $orderUpdates['tai_khoan_hoan_bin'] = $bin;
        }
        if ($acc) {
            $orderUpdates['tai_khoan_hoan_so'] = $acc;
        }
        if ($holder) {
            $orderUpdates['tai_khoan_hoan_ten'] = $holder;
        }
        $don->update($orderUpdates);
        self::rememberCustomerRefundBank($don->ma_kh, $bin, $acc, $holder);

        $ref = 'PAYOS-'.$orderCode;
        GiaoDich::where('ma_tham_chieu', $ref)->update([
            'payos_order_code' => (string) $orderCode,
            'ma_ngan_hang_nhan' => $bin,
            'ten_ngan_hang_nhan' => $bankName,
            'so_tai_khoan_nhan' => $acc,
            'ten_chu_tai_khoan' => $holder,
        ]);
        GiaoDichThanhToan::where('ma_tham_chieu', $ref)->update([
            'ma_ngan_hang_nhan' => $bin,
            'so_tai_khoan_nhan' => $acc,
            'ten_chu_tai_khoan' => $holder,
        ]);
    }

    /**
     * Lưu thông tin tài khoản ngân hàng gần nhất của khách hàng để tự điền lại cho các lần hoàn tiền sau.
     */
    public static function rememberCustomerRefundBank(?string $maKh, ?string $bankBin, ?string $accountNumber, ?string $accountName = null): void
    {
        if (! $maKh) {
            return;
        }
        $customer = \App\Models\KhachHang::find($maKh);
        if (! $customer) {
            return;
        }

        $cleanBin = self::normalizeToNapasBin($bankBin);
        $cleanAcc = preg_replace('/\s+/', '', trim((string) $accountNumber));
        $cleanName = trim((string) $accountName);

        $updates = [];
        if ($cleanBin) {
            $updates['tai_khoan_hoan_bin'] = $cleanBin;
        }
        if ($cleanAcc !== '') {
            $updates['tai_khoan_hoan_so'] = $cleanAcc;
        }
        if ($cleanName !== '') {
            $updates['tai_khoan_hoan_ten'] = $cleanName;
        }
        if (count($updates) > 0) {
            $customer->update($updates);
        }
    }

    /**
     * Quy đổi mã ngân hàng từ payOS (CITAD 8 số như 01201001 hoặc tên ngân hàng) sang mã BIN NAPAS 6 số (9704xx).
     */
    public static function normalizeToNapasBin(?string $bankId, ?string $bankName = null): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $bankId);
        if (strlen((string) $digits) === 6) {
            return (string) $digits;
        }

        if (strlen((string) $digits) === 8) {
            $citadOrg = substr((string) $digits, 2, 3);
            $citadMap = [
                '201' => '970415', // VietinBank
                '202' => '970418', // BIDV
                '203' => '970436', // Vietcombank
                '204' => '970405', // Agribank
                '302' => '970426', // MSB
                '303' => '970403', // Sacombank
                '305' => '970431', // Eximbank
                '306' => '970428', // Nam A Bank
                '307' => '970416', // ACB
                '309' => '970432', // VPBank
                '310' => '970407', // Techcombank
                '311' => '970422', // MB Bank
                '314' => '970441', // VIB
                '321' => '970437', // HDBank
                '323' => '970425', // ABBank
                '327' => '970454', // BVBank
                '333' => '970448', // OCB
                '348' => '970443', // SHB
                '353' => '970452', // KienlongBank
                '357' => '970449', // LPBank
                '358' => '970423', // TPBank
            ];
            if (isset($citadMap[$citadOrg])) {
                return $citadMap[$citadOrg];
            }
        }

        $nameLower = mb_strtolower(trim((string) $bankName));
        if ($nameLower !== '') {
            foreach ([
                'vietin' => '970415',
                'vietcombank' => '970436',
                'bidv' => '970418',
                'agribank' => '970405',
                'techcom' => '970407',
                'mb' => '970422',
                'acb' => '970416',
                'vpbank' => '970432',
                'tpbank' => '970423',
                'vib' => '970441',
                'sacom' => '970403',
                'hdbank' => '970437',
                'ocb' => '970448',
                'msb' => '970426',
                'shb' => '970443',
                'exim' => '970431',
                'nam a' => '970428',
                'lpbank' => '970449',
                'lienviet' => '970449',
                'kienlong' => '970452',
                'bvbank' => '970454',
            ] as $kw => $bin) {
                if (str_contains($nameLower, $kw)) {
                    return $bin;
                }
            }
        }

        return null;
    }

    private function clearSessionAfterFinalize(int|string $orderCode, string $flow, string $maDon): void
    {
        Cache::put("payos_done:{$orderCode}", $maDon, now()->addHours(3));
        if ($flow === 'booking') {
            session()->forget(['booking_draft', 'active_hold_order_id']);
        }
        if ((string) session('payos_pending_order.orderCode') === (string) $orderCode) {
            session()->forget('payos_pending_order');
        }
    }

    public static function bankNameFromBin(string $bin): string
    {
        $normalized = self::normalizeToNapasBin($bin) ?: trim($bin);

        return match ($normalized) {
            '970422' => 'MB Bank',
            '970436' => 'Vietcombank',
            '970415' => 'VietinBank',
            '970418' => 'BIDV',
            '970407' => 'Techcombank',
            '970416' => 'ACB',
            '970432' => 'VPBank',
            '970423' => 'TPBank',
            '970405' => 'Agribank',
            '970441' => 'VIB',
            '970403' => 'Sacombank',
            '970437' => 'HDBank',
            '970448' => 'OCB',
            '970426' => 'MSB',
            '970454' => 'BVBank',
            '970443' => 'SHB',
            '970431' => 'Eximbank',
            '970428' => 'Nam A Bank',
            '970449' => 'LPBank',
            '970452' => 'KienlongBank',
            default => $bin !== '' ? "Ngân hàng (BIN {$bin})" : 'Ngân hàng liên kết payOS',
        };
    }

    /**
     * Danh sách mã BIN ngân hàng Việt Nam phổ biến (dùng cho form chọn ngân hàng nhận hoàn tiền payOS Payout).
     *
     * @return array<string, string>
     */
    public static function supportedBankBins(): array
    {
        return [
            '970422' => 'MB Bank (970422)',
            '970436' => 'Vietcombank (970436)',
            '970415' => 'VietinBank (970415)',
            '970418' => 'BIDV (970418)',
            '970407' => 'Techcombank (970407)',
            '970416' => 'ACB (970416)',
            '970432' => 'VPBank (970432)',
            '970423' => 'TPBank (970423)',
            '970405' => 'Agribank (970405)',
            '970441' => 'VIB (970441)',
            '970403' => 'Sacombank (970403)',
            '970437' => 'HDBank (970437)',
            '970448' => 'OCB (970448)',
            '970426' => 'MSB (970426)',
            '970443' => 'SHB (970443)',
            '970452' => 'KienlongBank (970452)',
        ];
    }

    /**
     * @param  array<string, mixed>  $arr
     * @return array<string, mixed>
     */
    private static function sortRecursive(array $arr): array
    {
        ksort($arr);
        foreach ($arr as $k => $v) {
            if (is_array($v)) {
                $arr[$k] = self::sortRecursive($v);
            }
        }

        return $arr;
    }
}
