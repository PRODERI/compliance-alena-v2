{{--
    Herramientas de captura para soporte (v1: components/support/capture-tools):
    - "Capturar pantalla": imagen PNG de una pantalla o pestaña (navegadores de computador).
    - "Grabar video": hasta 1 minuto, en WebM (navegadores de computador).
    - "Usar la cámara": foto o video desde el celular.
    Los archivos se suben a la propiedad `captures` de la página (App\Filament\Resources\Support\Concerns\CollectsCaptures).
--}}
@php
    $livewire = $getLivewire();
    $captures = collect($livewire->captures ?? [])->filter(fn ($file) => $file instanceof \Illuminate\Http\UploadedFile)->values();
@endphp

<div
    x-data="{
        screen: !!(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia),
        recording: false,
        busy: false,
        seconds: 0,
        maxSeconds: 60,
        error: '',
        info: '',
        recorder: null,
        stream: null,
        timer: null,
        chunks: [],
        stamp() {
            const d = new Date(), p = (n) => String(n).padStart(2, '0');
            return d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + '-' + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds());
        },
        clock() {
            const p = (n) => String(n).padStart(2, '0');
            return p(Math.floor(this.seconds / 60)) + ':' + p(this.seconds % 60);
        },
        fail(e) {
            this.busy = false;
            this.error = (e && (e.name === 'NotAllowedError' || e.name === 'AbortError'))
                ? 'No se compartió la pantalla. Para capturarla, acepta el permiso del navegador.'
                : 'No se pudo completar. Inténtalo de nuevo.';
        },
        send(file) {
            this.busy = true; this.error = ''; this.info = 'Adjuntando ' + file.name + '…';
            $wire.uploadMultiple('captures', [file],
                () => { this.busy = false; this.info = 'Listo: ' + file.name + ' quedó adjunto.'; },
                () => { this.busy = false; this.info = ''; this.error = 'No se pudo adjuntar. Revisa que el archivo no sea muy grande.'; }
            );
        },
        stopStream() {
            if (this.stream) { this.stream.getTracks().forEach((t) => t.stop()); }
            this.stream = null;
        },
        async screenshot() {
            if (this.busy || this.recording) return;
            this.busy = true; this.error = ''; this.info = '';
            let stream = null;
            try {
                stream = await navigator.mediaDevices.getDisplayMedia({ video: true, audio: false, preferCurrentTab: true });
                const video = document.createElement('video');
                video.srcObject = stream; video.muted = true;
                await video.play();
                await new Promise((r) => setTimeout(r, 300));
                const canvas = document.createElement('canvas');
                canvas.width = video.videoWidth; canvas.height = video.videoHeight;
                canvas.getContext('2d').drawImage(video, 0, 0);
                stream.getTracks().forEach((t) => t.stop()); stream = null;
                const blob = await new Promise((ok) => canvas.toBlob(ok, 'image/png'));
                this.send(new File([blob], 'captura-' + this.stamp() + '.png', { type: 'image/png' }));
            } catch (e) {
                if (stream) stream.getTracks().forEach((t) => t.stop());
                this.fail(e);
            }
        },
        async startRecording() {
            if (this.busy || this.recording) return;
            this.error = ''; this.info = '';
            try {
                this.stream = await navigator.mediaDevices.getDisplayMedia({ video: true, audio: false });
                const mime = ['video/webm;codecs=vp8', 'video/webm;codecs=vp9', 'video/webm'].find((t) => window.MediaRecorder && MediaRecorder.isTypeSupported(t));
                if (!mime) { this.stopStream(); this.error = 'Tu navegador no puede grabar video.'; return; }
                this.chunks = [];
                this.recorder = new MediaRecorder(this.stream, { mimeType: mime, videoBitsPerSecond: 1000000 });
                this.recorder.ondataavailable = (ev) => { if (ev.data && ev.data.size) this.chunks.push(ev.data); };
                this.recorder.onstop = () => {
                    clearInterval(this.timer); this.timer = null;
                    this.recording = false;
                    this.stopStream();
                    if (!this.chunks.length) { this.error = 'La grabación quedó vacía.'; return; }
                    const blob = new Blob(this.chunks, { type: 'video/webm' });
                    this.chunks = [];
                    this.send(new File([blob], 'grabacion-' + this.stamp() + '.webm', { type: 'video/webm' }));
                };
                this.stream.getVideoTracks()[0].addEventListener('ended', () => this.stopRecording());
                this.seconds = 0;
                this.recording = true;
                this.recorder.start(1000);
                this.timer = setInterval(() => { this.seconds++; if (this.seconds >= this.maxSeconds) this.stopRecording(); }, 1000);
            } catch (e) {
                this.stopStream();
                this.recording = false;
                this.fail(e);
            }
        },
        stopRecording() {
            if (this.recorder && this.recorder.state !== 'inactive') this.recorder.stop();
        },
        fromCamera(event) {
            const file = event.target.files && event.target.files[0];
            event.target.value = '';
            if (file) this.send(file);
        },
    }"
    x-on:beforeunload.window="stopStream()"
    class="alena-capture"
>
    <p class="alena-capture-help">{{ __('ui.capture.help') }}</p>

    <div class="alena-capture-buttons">
        <template x-if="screen">
            <div class="alena-capture-buttons">
                <x-filament::button type="button" color="gray" icon="heroicon-o-camera" x-show="!recording" x-on:click="screenshot()" x-bind:disabled="busy">
                    {{ __('ui.capture.screenshot') }}
                </x-filament::button>
                <x-filament::button type="button" color="gray" icon="heroicon-o-video-camera" x-show="!recording" x-on:click="startRecording()" x-bind:disabled="busy">
                    {{ __('ui.capture.record') }}
                </x-filament::button>
            </div>
        </template>

        <label class="fi-btn fi-size-md fi-color fi-color-gray alena-capture-camera" x-show="!recording">
            <x-filament::icon icon="heroicon-o-device-phone-mobile" class="h-5 w-5" />
            <span>{{ __('ui.capture.camera') }}</span>
            <input type="file" accept="image/*,video/*" capture="environment" class="sr-only" x-on:change="fromCamera($event)">
        </label>

        <div x-show="recording" x-cloak class="alena-capture-recording" role="status" aria-live="polite">
            <span class="alena-dot alena-dot-red"></span>
            <span>{{ __('ui.capture.recording') }} <span x-text="clock()"></span> / 01:00</span>
            <x-filament::button type="button" color="danger" x-on:click="stopRecording()">{{ __('ui.capture.stop') }}</x-filament::button>
        </div>
    </div>

    <p x-show="busy" x-cloak class="alena-capture-status" role="status">{{ __('ui.capture.processing') }}</p>
    <p x-show="info && !busy" x-cloak x-text="info" class="alena-capture-status alena-capture-ok" role="status"></p>
    <p x-show="error" x-cloak x-text="error" class="alena-capture-status alena-capture-error" role="alert"></p>

    @if ($captures->isNotEmpty())
        <ul class="alena-capture-list" aria-label="{{ __('ui.capture.attached') }}">
            @foreach ($captures as $index => $file)
                <li>
                    <x-filament::icon :icon="str_starts_with((string) $file->getMimeType(), 'video/') ? 'heroicon-o-film' : 'heroicon-o-photo'" class="h-5 w-5" />
                    <span>{{ $file->getClientOriginalName() }}</span>
                    <x-filament::link tag="button" type="button" color="danger" wire:click="removeCapture({{ $index }})">{{ __('ui.capture.remove') }}</x-filament::link>
                </li>
            @endforeach
        </ul>
    @endif
</div>
