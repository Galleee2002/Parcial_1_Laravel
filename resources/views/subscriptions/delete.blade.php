<x-layouts.main>
    <x-slot:title>Cancelar {{ $service->title }}</x-slot:title>

    <section class="mx-auto max-w-2xl">
        <h1 class="text-3xl font-semibold">Confirmación necesaria</h1>
        <p class="mt-2 text-zinc-600">Estás por cancelar esta contratación. Deja de figurar en tu lista.</p>

        <article class="mt-6 rounded border border-zinc-200 bg-white p-6">
            <h2 class="text-2xl font-semibold">{{ $service->title }}</h2>

            <dl class="mt-4 flex flex-col gap-3">
                <div>
                    <dt class="text-sm text-zinc-500">Precio</dt>
                    <dd>${{ $service->price }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-zinc-500">Contratado el</dt>
                    <dd>
                        <time datetime="{{ $service->pivot->created_at }}">{{ $service->pivot->created_at }}</time>
                    </dd>
                </div>
            </dl>
        </article>

        <p class="mt-6 font-medium text-red-700">Esta acción es irreversible. ¿Querés continuar?</p>

        <form class="mt-4 flex items-center gap-4" action="{{ route('subscriptions.destroy', $service->pivot->id) }}" method="post">
            @csrf
            <button class="rounded bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-500" type="submit">Cancelar contratación</button>
            <a class="text-sm underline" href="{{ route('subscriptions.show') }}">Volver</a>
        </form>
    </section>
</x-layouts.main>
