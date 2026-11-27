<x-filament-widgets::widget>
    <nav class="alena-actions" aria-label="Acciones principales">
        @foreach ($this->actions() as $index => $action)
            <a href="{{ $action['url'] }}" @class(['alena-action', 'alena-action-primary' => $index === 0])>
                <x-filament::icon :icon="$action['icon']" class="alena-action-icon" />
                <span class="alena-action-title">{{ $action['title'] }}</span>
                <span class="alena-action-text">{{ $action['text'] }}</span>
            </a>
        @endforeach
    </nav>
</x-filament-widgets::widget>
