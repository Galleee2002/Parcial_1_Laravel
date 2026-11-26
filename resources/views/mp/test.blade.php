<x-layouts.main>
    <x-slot:title>Prueba de integración con Mercado Pago</x-slot:title>

    <header class="flex flex-col items-center text-center">
        <p class="text-sm uppercase tracking-widest text-blue-600">Prueba</p>
        <h1 class="mt-2 text-3xl font-semibold">Prueba de integración con Mercado Pago</h1>
    </header>

    <div class="mx-auto mt-12 max-w-3xl">
        <table class="w-full text-left">
            <thead>
                <tr class="border-b-2 border-zinc-900 text-sm text-zinc-500">
                    <th class="py-3 font-medium">Producto</th>
                    <th class="py-3 font-medium">Precio</th>
                    <th class="py-3 font-medium">Cantidad</th>
                    <th class="py-3 text-right font-medium">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($services as $service)
                    <tr class="border-b border-zinc-200">
                        <td class="py-4">{{ $service->title }}</td>
                        <td class="py-4">${{ $service->price }}</td>
                        <td class="py-4">1</td>
                        <td class="py-4 text-right">${{ $service->price }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td class="py-4 font-semibold" colspan="3">Total a pagar</td>
                    <td class="py-4 text-right text-xl font-semibold">${{ $services->sum('price') }}</td>
                </tr>
            </tbody>
        </table>

        <form action="#" method="get" id="form-mp" class="mt-8">
            <button class="rounded bg-blue-600 px-5 py-3 text-sm font-medium text-white hover:bg-blue-500" type="submit">Pagar con Mercado Pago</button>
        </form>
    </div>

    <script>
        document.getElementById('form-mp').addEventListener('submit', function (ev) {
            ev.preventDefault();
            location.href = '{{ $checkout_url }}';
        });
    </script>
</x-layouts.main>
