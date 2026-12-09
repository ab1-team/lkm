<?php

namespace App\Http\Controllers;

use App\Models\Whatsapp;
use App\Services\WhatsappGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class WhatsappController extends Controller
{
    public function __construct(private WhatsappGateway $gateway)
    {
    }

    /**
     * Polling state instance WhatsApp milik lokasi yang sedang login.
     */
    public function instanceState(Request $request): JsonResponse
    {
        $instance = $this->instanceFor($request);

        if (! $instance) {
            return response()->json([
                'success' => false,
                'state' => 'unknown',
                'qr' => null,
                'msg' => 'Instance WhatsApp belum dibuat.',
            ]);
        }

        if (! $this->gateway->isConfigured()) {
            return response()->json([
                'success' => false,
                'state' => 'unknown',
                'qr' => null,
                'msg' => 'WA_GATEWAY_API_KEY belum di-set di .env',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $result = $this->gateway->instanceState($instance);

        if (! $this->gateway->isSuccess($result)) {
            return response()->json([
                'success' => false,
                'state' => 'unknown',
                'qr' => null,
                'msg' => $this->gateway->errorMessage($result),
            ], Response::HTTP_BAD_GATEWAY);
        }

        $data = $this->gateway->instanceData($result['body']);
        $state = $data['state'] ?: 'unknown';

        \Log::debug('WhatsApp instance state', [
            'instance' => $instance,
            'state' => $state,
            'has_qr' => $data['qr'] !== null,
        ]);

        if ($state === 'open') {
            Whatsapp::where('instance_name', $instance)->update(['status' => 'connected']);
        }

        return response()->json([
            'success' => true,
            'state' => $state,
            'qr' => $state === 'open' ? null : $data['qr'],
        ]);
    }

    /**
     * Kirim satu pesan WhatsApp.
     */
    public function sendMessage(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'number' => 'required',
            'text' => 'required',
            'instance' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'msg' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $instance = $this->instanceFor($request);
        if (! $instance) {
            return response()->json([
                'success' => false,
                'msg' => 'Instance WhatsApp belum dibuat.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $number = $this->normalizeNumber((string) $request->input('number'));
        if ($number === '') {
            return response()->json([
                'success' => false,
                'msg' => 'Nomor WhatsApp tidak valid.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $delay = random_int(1500, 3500);
        $result = $this->gateway->sendMessage(
            $instance,
            $number,
            (string) $request->input('text'),
            $delay
        );

        if (! $this->gateway->isSuccess($result)) {
            return response()->json([
                'success' => false,
                'msg' => $this->gateway->errorMessage($result),
            ], Response::HTTP_BAD_GATEWAY);
        }

        return response()->json([
            'success' => true,
            'delay' => $delay,
        ]);
    }

    /**
     * Kirim banyak pesan WhatsApp sekaligus.
     */
    public function sendMessages(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'messages' => 'required|array|min:1',
            'messages.*.number' => 'required',
            'messages.*.text' => 'required',
            'instance' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'msg' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $instance = $this->instanceFor($request);
        if (! $instance) {
            return response()->json([
                'success' => false,
                'msg' => 'Instance WhatsApp belum dibuat.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $messages = [];
        foreach ($request->input('messages', []) as $message) {
            $number = $this->normalizeNumber((string) ($message['number'] ?? ''));
            if ($number === '') {
                return response()->json([
                    'success' => false,
                    'msg' => 'Ada nomor WhatsApp yang tidak valid.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $messages[] = [
                'number' => $number,
                'text' => (string) ($message['text'] ?? ''),
            ];
        }

        $result = $this->gateway->sendMessages($instance, $messages);

        if (! $this->gateway->isSuccess($result)) {
            return response()->json([
                'success' => false,
                'msg' => $this->gateway->errorMessage($result),
            ], Response::HTTP_BAD_GATEWAY);
        }

        return response()->json([
            'success' => true,
            'count' => count($messages),
        ]);
    }

    /**
     * Riwayat pesan keluar. Body n8n diteruskan apa adanya.
     */
    public function historyMessage(Request $request)
    {
        $instance = $this->instanceFor($request);

        if (! $instance) {
            return response()->json([
                'success' => false,
                'msg' => 'Instance WhatsApp belum dibuat.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (! $this->gateway->isConfigured()) {
            return response()->json([
                'success' => false,
                'msg' => 'WA_GATEWAY_API_KEY belum di-set di .env',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $result = $this->gateway->history($instance);

        if ((int) $result['status'] === 0) {
            return response()->json([
                'success' => false,
                'msg' => $this->gateway->errorMessage($result),
            ], Response::HTTP_BAD_GATEWAY);
        }

        return response($result['raw'], $result['status'], [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * Instance milik lokasi yang sedang login.
     *
     * Parameter `instance` dari browser hanya dipakai jika sama dengan
     * instance yang tersimpan untuk lokasi tersebut, sehingga user tidak
     * bisa mengintip / mengirim lewat instance lokasi lain.
     */
    private function instanceFor(Request $request): ?string
    {
        $lokasi = Session::get('lokasi');
        $stored = null;

        if ($lokasi !== null && $lokasi !== '') {
            $stored = optional(
                Whatsapp::where('lokasi', $lokasi)->first()
            )->instance_name;
        }

        $requested = $request->input('instance');
        $requested = is_string($requested) ? trim($requested) : '';

        if ($requested !== '' && $stored && $requested === $stored) {
            return $requested;
        }

        if (is_string($stored) && trim($stored) !== '') {
            return trim($stored);
        }

        return null;
    }

    private function normalizeNumber(string $number): string
    {
        $number = preg_replace('/[^0-9]/', '', $number) ?? '';

        if ($number === '') {
            return '';
        }

        if (str_starts_with($number, '62')) {
            return $number;
        }

        if (str_starts_with($number, '0')) {
            return '62'.substr($number, 1);
        }

        if (str_starts_with($number, '8')) {
            return '62'.$number;
        }

        return '62'.$number;
    }
}
