{{-- Colores de marca (config/branding.php) como variables CSS para el tema. --}}
<style>
    :root {
        @foreach ((array) config('branding.colors') as $name => $color)
            --alena-{{ $name }}: {{ preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $color) ? $color : 'initial' }};
        @endforeach
    }
</style>
