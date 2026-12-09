<?php

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

/**
 * Client untuk WA Gateway (n8n webhook -> Evolution API).
 *
 * Semua credential disimpan di server. Request dari browser tidak pernah
 * membawa API key; browser hanya berbicara ke route Laravel.
 */
class WhatsappGateway
{
    private string $base;
    private ?string $apiKey;

    public function __construct()
    {
        $this->base = rtrim(
            (string) config('whatsapp.base', 'https://agent.sidbm.net/webhook-test'),
            '/'
        );
        $this->apiKey = config('whatsapp.api_key');
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== null && trim((string) $this->apiKey) !== '';
    }

    public function base(): string
    {
        return $this->base;
    }

    /**
     * Buat instance WhatsApp baru.
     *
     * @return array{status:int,body:mixed,raw:string}
     */
    public function createInstance(string $instance, string $lokasi): array
    {
        return $this->request('POST', '/create-instance', [], [
            'instance' => $instance,
            'lokasi' => $lokasi,
        ]);
    }

    /**
     * Ambil state + QR instance.
     *
     * @return array{status:int,body:mixed,raw:string}
     */
    public function instanceState(string $instance): array
    {
        return $this->request('GET', '/instance-state', ['instance' => $instance]);
    }

    /**
     * Hapus instance di gateway.
     *
     * @return array{status:int,body:mixed,raw:string}
     */
    public function deleteInstance(string $instance): array
    {
        return $this->request('DELETE', '/delete-instance', ['instance' => $instance]);
    }

    /**
     * Kirim satu pesan.
     *
     * @return array{status:int,body:mixed,raw:string}
     */
    public function sendMessage(string $instance, string $number, string $text, ?int $delay = null): array
    {
        $payload = [
            'instance' => $instance,
            'number' => $number,
            'text' => $text,
        ];

        if ($delay !== null) {
            $payload['delay'] = $delay;
        }

        return $this->request('POST', '/send-message', [], $payload);
    }

    /**
     * Kirim banyak pesan sekaligus.
     *
     * @param  array<int, array{number:string,text:string}>  $messages
     * @return array{status:int,body:mixed,raw:string}
     */
    public function sendMessages(string $instance, array $messages): array
    {
        return $this->request('POST', '/send-messages', [], [
            'instance' => $instance,
            'messages' => $messages,
        ]);
    }

    /**
     * Ambil riwayat pesan instance.
     *
     * @return array{status:int,body:mixed,raw:string}
     */
    public function history(string $instance): array
    {
        return $this->request('GET', '/history-message', ['instance' => $instance]);
    }

    /**
     * Normalisasi bentuk response n8n.
     *
     * Mendukung:
     * - {"instance": {"name","status","qr"}}
     * - {"data": {"instance": {...}}}
     * - {"data": {"name","status","qr"}}
     * - {"instance": "nama", "status": "connecting", "qr": "..."}
     *
     * @return array{name:?string,state:?string,qr:?string,pairingCode:?string}
     */
    public function instanceData(mixed $body): array
    {
        if (! is_array($body)) {
            return ['name' => null, 'state' => null, 'qr' => null, 'pairingCode' => null];
        }

        $data = isset($body['data']) && is_array($body['data']) ? $body['data'] : [];
        $instance = $body['instance'] ?? ($data['instance'] ?? null);

        if (is_string($instance)) {
            $instance = ['name' => $instance];
        } elseif (! is_array($instance)) {
            $instance = [];
        }

        $qrcode = is_array($instance['qrcode'] ?? null) ? $instance['qrcode'] : [];
        $dataQrcode = is_array($data['qrcode'] ?? null) ? $data['qrcode'] : [];
        $bodyQrcode = is_array($body['qrcode'] ?? null) ? $body['qrcode'] : [];

        $name = $instance['name']
            ?? $instance['instanceName']
            ?? $data['name']
            ?? $data['instanceName']
            ?? (is_string($body['instance'] ?? null) ? $body['instance'] : null);

        $state = $instance['status']
            ?? $instance['state']
            ?? $instance['connectionStatus']
            ?? $data['status']
            ?? $data['state']
            ?? $data['connectionStatus']
            ?? $body['status']
            ?? $body['state']
            ?? null;

        $qr = $instance['qr']
            ?? $qrcode['base64']
            ?? $data['qr']
            ?? $data['base64']
            ?? $dataQrcode['base64']
            ?? $body['qr']
            ?? $bodyQrcode['base64']
            ?? null;

        $pairingCode = $instance['pairingCode']
            ?? $qrcode['pairingCode']
            ?? $data['pairingCode']
            ?? $dataQrcode['pairingCode']
            ?? $body['pairingCode']
            ?? $bodyQrcode['pairingCode']
            ?? $qrcode['code']
            ?? $dataQrcode['code']
            ?? null;

        return [
            'name' => is_string($name) ? $name : null,
            'state' => is_string($state) ? $state : null,
            'qr' => is_string($qr) ? $qr : null,
            'pairingCode' => is_string($pairingCode) ? $pairingCode : null,
        ];
    }

    public function isSuccess(array $result): bool
    {
        $status = (int) ($result['status'] ?? 0);
        if ($status < 200 || $status >= 300) {
            return false;
        }

        $body = $result['body'] ?? null;
        if (! is_array($body) && trim((string) ($result['raw'] ?? '')) !== '') {
            // Response 2xx tapi bukan JSON (mis. halaman challenge Cloudflare).
            return false;
        }

        if (is_array($body) && array_key_exists('success', $body) && $body['success'] === false) {
            return false;
        }

        return true;
    }

    public function errorMessage(array $result): string
    {
        $body = $result['body'] ?? null;

        if (is_array($body)) {
            $candidates = [
                $body['message'] ?? null,
                $body['msg'] ?? null,
                $body['error'] ?? null,
                $body['response']['message'] ?? null,
            ];

            foreach ($candidates as $candidate) {
                if (is_array($candidate)) {
                    return (string) json_encode($candidate);
                }
                if (is_string($candidate) && trim($candidate) !== '') {
                    return trim($candidate);
                }
            }
        }

        $raw = trim((string) ($result['raw'] ?? ''));
        if ($raw !== '') {
            return mb_substr($raw, 0, 500);
        }

        $status = (int) ($result['status'] ?? 0);

        return $status > 0 ? 'HTTP '.$status : 'Tidak ada respon dari gateway.';
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $payload
     * @return array{status:int,body:mixed,raw:string}
     */
    private function request(string $method, string $path, array $query = [], ?array $payload = null): array
    {
        if (! $this->isConfigured()) {
            return [
                'status' => 0,
                'body' => null,
                'raw' => 'WA_GATEWAY_API_KEY belum di-set di .env',
            ];
        }

        $options = [
            'query' => $query,
            'headers' => $this->headers(),
            'timeout' => 30,
            'http_errors' => false,
        ];

        if ($payload !== null) {
            $options['json'] = $payload;
        }

        try {
            $response = $this->client()->request($method, $this->base.$path, $options);
            $raw = (string) $response->getBody();
            $status = $response->getStatusCode();
            $body = json_decode($raw, true);

            $log = [
                'method' => $method,
                'path' => $path,
                'status' => $status,
                'success' => is_array($body) ? ($body['success'] ?? null) : null,
            ];

            if ($status >= 200 && $status < 300) {
                Log::debug('WA gateway request', $log);
            } else {
                Log::warning('WA gateway request gagal', $log + ['raw' => mb_substr($raw, 0, 500)]);
            }

            return [
                'status' => $status,
                'body' => $body,
                'raw' => $raw,
            ];
        } catch (\Throwable $e) {
            Log::error('WA gateway request error', [
                'method' => $method,
                'path' => $path,
                'class' => get_class($e),
                'message' => $e->getMessage(),
            ]);

            return [
                'status' => 0,
                'body' => null,
                'raw' => $e->getMessage(),
            ];
        }
    }

    private function client(): Client
    {
        return new Client([
            'headers' => [
                // Cloudflare WAF enpii memblokir User-Agent GuzzleHttp/7.
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'Authorization' => 'Basic '.base64_encode((string) $this->apiKey),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }
}
