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

                if (!isset($billingByMonth[$month])) {
                    $billingByMonth[$month] = 0;
                }

                $billingByMonth[$month] = $billingByMonth[$month] + $service->price;
            }
        }

        krsort($billingByMonth);

        $topMonth = null;
        $topTotal = 0;

        foreach ($billingByMonth as $month => $total) {
            if ($topMonth === null || $total > $topTotal) {
                $topMonth = $month;
                $topTotal = $total;
            }
        }

        if ($topMonth !== null) {
            $topMonth = [
                'month' => $topMonth,
                'total' => $topTotal,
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
