@php
    $counts = $this->counts();
    $url = $this->listUrl();
    $cards = [
        ['green', 'heroicon-o-check-circle'],
        ['yellow', 'heroicon-o-clock'],
        ['red', 'heroicon-o-exclamation-triangle'],
    ];
@endphp

<x-filament-widgets::widget>
    <x-filament::section :heading="__('ui.dashboard.semaforo_heading')" :description="__('ui.dashboard.semaforo_description')">
        <div class="alena-semaforo">
            @foreach ($cards as [$color, $icon])
                @php($tag = $url ? 'a' : 'div')
                <{{ $tag }} @if ($url) href="{{ $url }}" @endif class="alena-semaforo-card alena-semaforo-{{ $color }}">
                    <span class="alena-semaforo-label">
                        <x-filament::icon :icon="$icon" class="h-5 w-5" />
                        {{ __("ui.semaforo.{$color}") }}
                    </span>
                    <span class="alena-semaforo-count">{{ $counts[$color] }}</span>
                    <span class="alena-semaforo-text">{{ __("ui.semaforo.{$color}_help") }}</span>
                </{{ $tag }}>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
