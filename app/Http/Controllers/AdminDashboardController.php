<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Support\Carbon;

/**
 * Dashboard inicial del panel: estadísticas de las suscripciones.
 */
class AdminDashboardController extends Controller
{
    /**
     * Muestra el plan con más suscriptores y el mes con mayor facturación.
     * La facturación suma el precio del plan por cada fila de la pivot, agrupada por el mes de su created_at.
     */
    public function index()
    {
        $services = Service::withCount('users')
            ->orderBy('users_count', 'desc')
            ->get();

        $topService = $services->first();

        $billingByMonth = [];

        foreach (Service::with('users')->get() as $service) {
            foreach ($service->users as $user) {
                $month = Carbon::parse($user->pivot->created_at)->format('Y-m');

                $billingByMonth[$month] = ($billingByMonth[$month] ?? 0) + $service->price;
            }
        }

        krsort($billingByMonth);

        $topMonth = null;

        if ($billingByMonth !== []) {
            $topMonthKey = array_keys($billingByMonth, max($billingByMonth))[0];

            $topMonth = [
                'month' => $topMonthKey,
                'total' => $billingByMonth[$topMonthKey],
            ];
        }

        return view('admin.dashboard', [
            'topService' => $topService,
            'services' => $services,
            'billingByMonth' => $billingByMonth,
            'topMonth' => $topMonth,
        ]);
    }
}
