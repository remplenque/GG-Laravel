{{-- Logo de Go Gym (public/logo.svg): las dos G cargadas en una barra con
     discos. Es el mismo archivo del favicon y de los íconos de la app.
     alt vacío cuando al lado ya dice "Go Gym" (no se lee dos veces). --}}
@props(['alt' => 'Go Gym'])

<img src="{{ asset('logo.svg') }}" alt="{{ $alt }}" width="512" height="512" decoding="async"
     {{ $attributes->merge(['class' => 'shrink-0 shadow-[0_8px_22px_-10px_rgb(47_107_255/0.9)]']) }}>
