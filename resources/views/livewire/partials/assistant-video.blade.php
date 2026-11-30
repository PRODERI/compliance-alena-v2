<figure class="alena-assistant-video">
    <video controls playsinline preload="metadata" src="{{ $url }}" @if ($poster) poster="{{ $poster }}" @endif title="{{ $title }}"></video>
    <figcaption>{{ __('assistant.sections.video_caption', ['title' => $title]) }}</figcaption>
</figure>
