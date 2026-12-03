<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Contratación de un plan: un pago único por Mercado Pago y una fila en la pivot.
 */
class SubscriptionsController extends Controller
{
    /**
     * Muestra el plan actual y los planes activos para contratar.
     */
    public function show()
    {
        if ($redirect = $this->redirectIfAdministrator()) {
            return $redirect;
        }

        return view('subscriptions.show', [
            'current' => Auth::user()->services()->first(),
            'services' => Service::where('is_active', true)->get(),
        ]);
    }

    /**
     * Valida el plan elegido, crea la orden en Mercado Pago y muestra el botón de pago.
     */
    public function process(Request $request)
    {
        if ($redirect = $this->redirectIfAdministrator()) {
            return $redirect;
        }

        $data = $request->validate([
            'service_id' => 'required|integer|exists:services,id',
        ], [
            'service_id.required' => 'Tenés que elegir un plan.',
            'service_id.integer' => 'El plan elegido no es válido.',
            'service_id.exists' => 'El plan elegido no existe.',
        ]);

        $service = Service::findOrFail($data['service_id']);

        if (! $service->is_active) {
            return redirect()
                ->route('subscriptions.show')
                ->with('feedback.message', 'Ese plan no está disponible.')
                ->with('feedback.type', 'danger');
        }

        $current = Auth::user()->services()->first();

        if ($current && (int) $current->id === (int) $service->id) {
            return redirect()
                ->route('subscriptions.show')
                ->with('feedback.message', 'Ya tenés el plan '.$service->title.'.')
                ->with('feedback.type', 'danger');
        }

        $price = (string) $service->price;

        $payload = [
            'type' => 'online',
            'processing_mode' => 'manual',
            'total_amount' => $price,
            'external_reference' => 'user_'.Auth::id().'_service_'.$service->id,
            'payer' => [
                'email' => Auth::user()->email,
            ],
            'items' => [
                [
                    'title' => $service->title,
                    'unit_price' => $price,
                    'quantity' => 1,
                ],
            ],
            'config' => [
                'online' => [
                    'success_url' => route('subscriptions.success'),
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
                'Authorization: Bearer '.config('mercadopago.access-token'),
                'X-Idempotency-Key: '.bin2hex(random_bytes(16)),
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);

        $response = curl_exec($ch);
        $data = $response ? json_decode($response, true) : null;
        $checkoutUrl = $data['checkout_url'] ?? null;

        if (! $checkoutUrl) {
            return redirect()
                ->route('subscriptions.show')
                ->with('feedback.message', 'No se pudo iniciar el pago. Intentá de nuevo.')
                ->with('feedback.type', 'danger');
        }

        session(['subscription.service_id' => $service->id]);

        return view('subscriptions.pay', [
            'service' => $service,
            'checkout_url' => $checkoutUrl,
        ]);
    }

    /**
     * Crea la fila de la suscripción al volver de Mercado Pago.
     */
    public function success(Request $request)
    {
        if ($redirect = $this->redirectIfAdministrator()) {
            return $redirect;
        }

        $serviceId = session('subscription.service_id');

        if (! $serviceId || $request->query() === []) {
            return redirect()
                ->route('subscriptions.show')
                ->with('feedback.message', 'No se pudo confirmar la suscripción.')
                ->with('feedback.type', 'danger');
        }

        $service = Service::find($serviceId);

        if (! $service) {
            session()->forget('subscription.service_id');

            return redirect()
                ->route('subscriptions.show')
                ->with('feedback.message', 'No se pudo confirmar la suscripción.')
                ->with('feedback.type', 'danger');
        }

        $user = Auth::user();
        $user->services()->detach();
        $user->services()->attach($service->id);
        session()->forget('subscription.service_id');

        return redirect()
            ->route('subscriptions.show')
            ->with('feedback.message', 'Ya estás suscripto al plan '.$service->title.'.');
    }

    /**
     * Pide confirmación antes de cancelar el plan actual.
     */
    public function delete()
    {
        if ($redirect = $this->redirectIfAdministrator()) {
            return $redirect;
        }

        $current = Auth::user()->services()->first();

        if (! $current) {
            return redirect()
                ->route('subscriptions.show')
                ->with('feedback.message', 'No tenés un plan para cancelar.')
                ->with('feedback.type', 'danger');
        }

        return view('subscriptions.delete', [
            'service' => $current,
        ]);
    }

    /**
     * Quita el plan actual del usuario.
     */
    public function destroy()
    {
        if ($redirect = $this->redirectIfAdministrator()) {
            return $redirect;
        }

        $user = Auth::user();
        $current = $user->services()->first();

        if (! $current) {
            return redirect()
                ->route('subscriptions.show')
                ->with('feedback.message', 'No tenés un plan para cancelar.')
                ->with('feedback.type', 'danger');
        }

        $user->services()->detach();

        return redirect()
            ->route('subscriptions.show')
            ->with('feedback.message', 'Cancelaste el plan '.$current->title.'.');
    }

    /**
     * El administrador no contrata planes.
     */
    private function redirectIfAdministrator()
    {
        if (Auth::user()->role !== 'administrador') {
            return null;
        }

        return redirect()
            ->route('home')
            ->with('feedback.message', 'El administrador no contrata planes.')
            ->with('feedback.type', 'danger');
    }
}
