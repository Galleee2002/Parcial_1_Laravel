<x-layouts.main>
    <x-slot:title>Suscripción</x-slot:title>

    <header class="flex flex-col items-center text-center">
        <p class="text-sm uppercase tracking-widest text-blue-600">Tu plan</p>
        <h1 class="mt-2 text-3xl font-semibold">Suscripción</h1>
        <p class="mt-2 max-w-md text-zinc-600">Un plan activo por cuenta. Cambiarlo reemplaza al anterior.</p>
    </header>

    @if ($errors->any())
        <div class="mx-auto mt-8 max-w-3xl rounded border border-red-200 bg-red-50 px-4 py-3 text-red-800">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="mx-auto mt-12 max-w-3xl rounded-md border-2 border-dashed border-zinc-300 p-6">
        <h2 class="text-xl font-semibold">Plan actual</h2>

        @if ($current)
            <p class="mt-4 text-lg font-medium">{{ $current->title }}</p>
            <p class="mt-1 text-zinc-600">${{ $current->price }}</p>
            <p class="mt-2 text-sm text-zinc-500">
                Suscripto desde
                <time datetime="{{ $current->pivot->created_at }}">{{ $current->pivot->created_at }}</time>
            </p>
            <a class="mt-4 inline-block text-sm font-medium text-red-700 underline" href="{{ route('subscriptions.delete') }}">Cancelar plan</a>
        @else
            <p class="mt-4 text-zinc-600">No tenés un plan activo.</p>
        @endif
    </section>

    <section class="mx-auto mt-12 max-w-3xl">
        <h2 class="text-xl font-semibold">Planes</h2>

        <div class="mt-4 border-y-2 border-zinc-900">
            @foreach ($services as $service)
                <article class="border-b border-zinc-200 py-6 last:border-b-0">
                    <div class="flex items-baseline gap-4">
                        <h3 class="text-xl font-semibold">{{ $service->title }}</h3>
                        <span class="flex-1 border-b-2 border-dotted border-zinc-300"></span>
                        <p class="text-xl font-semibold">${{ $service->price }}</p>
                    </div>
                    <p class="mt-2 max-w-xl text-zinc-600">{{ $service->short_description }}</p>

                    <div class="mt-4">
                        @if ($current && (int) $current->id === (int) $service->id)
                            <p class="text-sm font-medium text-blue-600">Plan actual</p>
                        @else
                            <form action="{{ route('subscriptions.process') }}" method="post">
                                @csrf
                                <button class="rounded bg-blue-600 px-5 py-3 text-sm font-medium text-white hover:bg-blue-500" type="submit" name="service_id" value="{{ $service->id }}">Contratar</button>
                            </form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>
</x-layouts.main>
