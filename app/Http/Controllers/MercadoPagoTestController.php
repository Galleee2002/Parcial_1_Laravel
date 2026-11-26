<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Prueba de cobro con Mercado Pago para dos servicios fijos.
 */
class MercadoPagoTestController extends Controller
{
    /**
     * Arma la orden, la envía a Mercado Pago y muestra el botón de pago.
     */
    public function show()
    {
        $accessToken = config('mercadopago.access-token');

        $services = Service::whereIn('id', [1, 3])->get();

        $items = $services->map(fn (Service $service) => [
            'title' => $service->title,
            'unit_price' => (string) $service->price,
            'quantity' => 1,
        ])->all();

        $payload = [
            'type' => 'online',
            'processing_mode' => 'manual',
            'total_amount' => (string) $services->sum('price'),
            'external_reference' => 'servicios_1_y_3',
            'payer' => [
                'email' => Auth::user()->email,
            ],
            'items' => $items,
            'config' => [
                'online' => [
                    'success_url' => route('mp.test.success'),
                    'auto_return' => 'approved',
                ],
            ],
        ];

        $ch = curl_init('https://api.mercadopago.com/v1/orders');

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $accessToken,
                'X-Idempotency-Key: ' . bin2hex(random_bytes(16)),
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_SSL_VERIFYPEER => false,
        ]);

        $response = curl_exec($ch);

        if (!$response) {
            dd('Error al ejecutar la petición: ', curl_error($ch));
        }

        $data = json_decode($response, true);
        $checkout_url = $data['checkout_url'];

        return view('mp.test', compact('services', 'checkout_url'));
    }

    /**
     * Muestra los datos que Mercado Pago devuelve al volver del pago.
     */
    public function success(Request $request)
    {
        echo 'Respuesta de éxito recibida: ';
        dd($request->query());
    }

    /**
     * Recibe el aviso de Mercado Pago y verifica que la firma sea auténtica.
     */
    public function receiveNotification(Request $request)
    {
        Log::info('--------------------------------------------------------------');
        Log::info('Notificación de Mercado Pago.');
        Log::info('Datos del query string: ' . json_encode($request->query(), JSON_PRETTY_PRINT));
        Log::info('Datos del body: ' . json_encode($request->input(), JSON_PRETTY_PRINT));
        Log::info('Headers: ' . json_encode($request->header(), JSON_PRETTY_PRINT));

        try {
            $dataId = $request->query('data_id');
            $requestId = $request->header('x-request-id');
            $signature = $request->header('x-signature');
            $webhookKey = config('mercadopago.webhook-key');

            $signatureParts = explode(',', $signature);
            $signatureTS = substr($signatureParts[0], 3);
            $verificationHash = substr($signatureParts[1], 3);

            $manifest = "id:$dataId;request-id:$requestId;ts:$signatureTS;";
            $calculatedHash = hash_hmac('sha256', $manifest, $webhookKey);

            if (!hash_equals($calculatedHash, $verificationHash)) {
                throw new \Exception('La validación de la notificación falló.');
            }

            Log::info('La verificación de autenticidad es correcta.');
        } catch (\Throwable $th) {
            Log::info('Falló la verificación de autenticidad.');
            abort(401);
        }
    }
}
