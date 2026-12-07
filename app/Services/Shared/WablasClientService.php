<?php

namespace App\Services\Shared;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * HTTP Client terpusat untuk berkomunikasi dengan Wablas API v2.
 */
class WablasClientService
{
    /**
     * Membangun nilai header Authorization Wablas (`TOKEN.SECRET_KEY` atau `TOKEN`).
     */
    public function buildAuthorizationHeader(string $token, ?string $secretKey = null): string
    {
        $cleanToken = trim($token);
        $cleanSecret = trim((string) ($secretKey ?? ''));

        return $cleanSecret !== '' ? "{$cleanToken}.{$cleanSecret}" : $cleanToken;
    }

    /**
     * Memvalidasi & menormalkan base URL Wablas.
     */
    public function normalizeBaseUrl(?string $baseUrl): ?string
    {
        $url = rtrim(trim((string) ($baseUrl ?? '')), '/');
        if ($url === '') {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['https', 'http'], true) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return $url;
    }

    /**
     * Mengirim pesan teks via Wablas API v2 (`POST /api/v2/send-message`).
     *
     * @param  array{base_url: string, token: string, secret_key?: string|null, timeout?: int}  $config
     * @return array{ok: bool, http_status: int|null, message_id: string|null, message: string, response: array<string, mixed>|null}
     */
    public function sendMessage(array $config, string $phone, string $message): array
    {
        $baseUrl = $this->normalizeBaseUrl($config['base_url'] ?? null);
        $token = trim((string) ($config['token'] ?? ''));

        if ($baseUrl === null || $token === '') {
            return [
                'ok' => false,
                'http_status' => null,
                'message_id' => null,
                'message' => 'Base URL atau API Token Wablas belum dikonfigurasi.',
                'response' => null,
            ];
        }

        $endpoint = $baseUrl.'/api/v2/send-message';
        $timeout = max(5, min(60, (int) ($config['timeout'] ?? 20)));
        $authHeader = $this->buildAuthorizationHeader($token, $config['secret_key'] ?? null);

        try {
            $response = Http::withHeaders([
                'Authorization' => $authHeader,
                'Accept' => 'application/json',
            ])
                ->timeout($timeout)
                ->retry(2, 400, throw: false)
                ->post($endpoint, [
                    'data' => [
                        [
                            'phone' => $phone,
                            'message' => $message,
                        ],
                    ],
                ]);

            return $this->parseApiResponse($response->status(), $response->json(), $response->successful());
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'http_status' => null,
                'message_id' => null,
                'message' => 'Koneksi ke server Wablas gagal: '.$exception->getMessage(),
                'response' => null,
            ];
        }
    }

    /**
     * Mengirim dokumen via URL (`POST /api/send-document`).
     *
     * @param  array{base_url: string, token: string, secret_key?: string|null, timeout?: int}  $config
     * @return array{ok: bool, http_status: int|null, message_id: string|null, message: string, response: array<string, mixed>|null}
     */
    public function sendDocument(
        array $config,
        string $phone,
        string $documentUrl,
        ?string $caption = null,
        ?string $filename = null
    ): array {
        $baseUrl = $this->normalizeBaseUrl($config['base_url'] ?? null);
        $token = trim((string) ($config['token'] ?? ''));

        if ($baseUrl === null || $token === '') {
            return [
                'ok' => false,
                'http_status' => null,
                'message_id' => null,
                'message' => 'Base URL atau API Token Wablas belum dikonfigurasi.',
                'response' => null,
            ];
        }

        $endpoint = $baseUrl.'/api/send-document';
        $timeout = max(5, min(60, (int) ($config['timeout'] ?? 20)));
        $authHeader = $this->buildAuthorizationHeader($token, $config['secret_key'] ?? null);

        $payload = array_filter([
            'phone' => $phone,
            'document' => $documentUrl,
            'caption' => $caption !== null && trim($caption) !== '' ? trim($caption) : null,
            'filename' => $filename !== null && trim($filename) !== '' ? mb_substr(trim($filename), 0, 60) : null,
        ], static fn ($value): bool => $value !== null);

        try {
            $response = Http::withHeaders([
                'Authorization' => $authHeader,
                'Accept' => 'application/json',
            ])
                ->timeout($timeout)
                ->asForm()
                ->post($endpoint, $payload);

            return $this->parseApiResponse($response->status(), $response->json(), $response->successful());
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'http_status' => null,
                'message_id' => null,
                'message' => 'Gagal mengirim dokumen ke Wablas: '.$exception->getMessage(),
                'response' => null,
            ];
        }
    }

    /**
     * Memeriksa status koneksi dan kuota device Wablas (`GET /api/device/info`).
     *
     * @param  array{base_url: string, token: string, secret_key?: string|null, timeout?: int}  $config
     * @return array{ok: bool, http_status: int|null, message: string, data: array<string, mixed>|null}
     */
    public function getDeviceInfo(array $config): array
    {
        $baseUrl = $this->normalizeBaseUrl($config['base_url'] ?? null);
        $token = trim((string) ($config['token'] ?? ''));

        if ($baseUrl === null || $token === '') {
            return [
                'ok' => false,
                'http_status' => null,
                'message' => 'Base URL atau API Token Wablas belum diisi.',
                'data' => null,
            ];
        }

        $endpoint = $baseUrl.'/api/device/info';
        $timeout = max(5, min(30, (int) ($config['timeout'] ?? 20)));
        $authHeader = $this->buildAuthorizationHeader($token, $config['secret_key'] ?? null);

        try {
            $response = Http::withHeaders([
                'Authorization' => $authHeader,
                'Accept' => 'application/json',
            ])
                ->timeout($timeout)
                ->get($endpoint);

            $json = is_array($response->json()) ? $response->json() : [];
            $isOk = $response->successful() && (bool) ($json['status'] ?? false);

            return [
                'ok' => $isOk,
                'http_status' => $response->status(),
                'message' => (string) ($json['message'] ?? ($isOk ? 'Device Wablas terhubung.' : 'Gagal memeriksa info device Wablas.')),
                'data' => is_array($json['data'] ?? null) ? $json['data'] : ($json !== [] ? $json : null),
            ];
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'http_status' => null,
                'message' => 'Tidak dapat menghubungi server Wablas: '.$exception->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Menyeragamkan parsing JSON respon API Wablas.
     *
     * @return array{ok: bool, http_status: int, message_id: string|null, message: string, response: array<string, mixed>|null}
     */
    private function parseApiResponse(int $httpStatus, mixed $json, bool $httpSuccess): array
    {
        $payload = is_array($json) ? $json : null;
        $apiStatus = is_array($payload) ? (bool) ($payload['status'] ?? false) : false;
        $isOk = $httpSuccess && $apiStatus;

        $messageId = null;
        if (is_array($payload)) {
            $firstMessage = $payload['data']['messages'][0] ?? $payload['data'][0] ?? null;
            if (is_array($firstMessage) && isset($firstMessage['id'])) {
                $messageId = (string) $firstMessage['id'];
            } elseif (isset($payload['data']['id'])) {
                $messageId = (string) $payload['data']['id'];
            } elseif (isset($payload['id'])) {
                $messageId = (string) $payload['id'];
            }
        }

        $message = is_array($payload) && isset($payload['message']) && is_string($payload['message'])
            ? trim($payload['message'])
            : ($isOk ? 'Pesan berhasil dikirim.' : "HTTP {$httpStatus} dari API Wablas.");

        return [
            'ok' => $isOk,
            'http_status' => $httpStatus,
            'message_id' => $messageId,
            'message' => $message,
            'response' => $payload,
        ];
    }
}

