<x-layouts.admin>
    <x-slot:title>Dashboard</x-slot:title>

    <section>
        <h1 class="text-3xl font-semibold">Dashboard</h1>

        <div class="mt-8 grid gap-6 md:grid-cols-2">
            <article class="rounded border border-zinc-200 bg-white p-6">
                <h2 class="text-lg font-semibold">Plan con más suscriptores</h2>

                @if ($topService && $topService->users_count > 0)
                    <dl class="mt-4">
                        <div>
                            <dt class="text-sm text-zinc-500">Plan</dt>
                            <dd class="text-lg font-medium">{{ $topService->title }}</dd>
                        </div>
                        <div class="mt-4 border-t border-zinc-200 pt-4">
                            <dt class="text-sm text-zinc-500">Suscriptores</dt>
                            <dd class="text-lg font-medium">{{ $topService->users_count }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="mt-4 text-zinc-600">Sin contrataciones.</p>
                @endif
            </article>

            <article class="rounded border border-zinc-200 bg-white p-6">
                <h2 class="text-lg font-semibold">Mes con mayor facturación</h2>

                @if ($topMonth)
                    <dl class="mt-4">
                        <div>
                            <dt class="text-sm text-zinc-500">Mes</dt>
                            <dd class="text-lg font-medium">{{ $topMonth['month'] }}</dd>
                        </div>
                        <div class="mt-4 border-t border-zinc-200 pt-4">
                            <dt class="text-sm text-zinc-500">Facturación</dt>
                            <dd class="text-lg font-medium">${{ $topMonth['total'] }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="mt-4 text-zinc-600">Sin contrataciones.</p>
                @endif
            </article>
        </div>

        <div class="mt-10 grid gap-8 lg:grid-cols-2">
            <section>
                <h2 class="text-xl font-semibold">Suscriptores por plan</h2>

                <table class="mt-4 w-full border-collapse overflow-hidden rounded border border-zinc-200 bg-white text-left text-sm">
                    <thead class="bg-zinc-100 text-zinc-700">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Plan</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Suscriptores</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($services as $service)
                            <tr class="border-t border-zinc-200">
                                <td class="px-4 py-3">{{ $service->title }}</td>
                                <td class="px-4 py-3">{{ $service->users_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <section>
                <h2 class="text-xl font-semibold">Facturación por mes</h2>

                @if (count($billingByMonth) > 0)
                    <table class="mt-4 w-full border-collapse overflow-hidden rounded border border-zinc-200 bg-white text-left text-sm">
                        <thead class="bg-zinc-100 text-zinc-700">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">Mes</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Facturación</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($billingByMonth as $month => $total)
                                <tr class="border-t border-zinc-200">
                                    <td class="px-4 py-3">{{ $month }}</td>
                                    <td class="px-4 py-3">${{ $total }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="mt-4 text-zinc-600">Sin contrataciones.</p>
                @endif
            </section>
        </div>
    </section>
</x-layouts.admin>
