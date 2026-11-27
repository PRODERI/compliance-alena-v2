@php
    /** @var \App\Models\ServiceRequest $request */
    $icon = \App\Filament\Support\Semaforo::icon(match ($tone) { 'green' => 'success', 'yellow' => 'warning', 'red' => 'danger', default => null });
@endphp

<div class="alena-report">
    <section class="alena-report-result alena-report-{{ $tone }}">
        <div class="alena-report-result-head">
            @if ($icon)
                <x-filament::icon :icon="$icon" class="alena-report-result-icon" />
            @else
                <span class="alena-dot alena-dot-{{ $tone }}"></span>
            @endif
            <div>
                <p class="alena-report-caption">{{ __('ui.reports_modal.result') }}</p>
                <p class="alena-report-result-label">{{ filled($request->result) ? $result : __('ui.reports_modal.pending') }}</p>
            </div>
        </div>

        <dl class="alena-report-facts">
            <div>
                <dt>{{ __('ui.reports_modal.evaluated') }}</dt>
                <dd>{{ $request->name_of_the_evaluated }} · {{ $request->identification_number }}</dd>
            </div>
            <div>
                <dt>{{ __('ui.reports_modal.service') }}</dt>
                <dd>{{ $request->type_service }}</dd>
            </div>
        </dl>

        @if ($request->is_pep !== null)
            <span @class(['alena-report-chip', 'alena-report-chip-warn' => $request->is_pep])>
                <x-filament::icon :icon="$request->is_pep ? \Filament\Support\Icons\Heroicon::OutlinedFlag : \Filament\Support\Icons\Heroicon::OutlinedCheck" class="alena-report-chip-icon" />
                {{ $request->is_pep ? __('ui.reports_modal.pep_yes') : __('ui.reports_modal.pep_no') }}
            </span>
        @endif
    </section>

    @if (filled($request->operador_to_customer_comment))
        <section class="alena-report-block">
            <h3 class="alena-report-title">{{ __('ui.reports_modal.observations') }}</h3>
            <div class="alena-report-observations">{!! str($request->operador_to_customer_comment)->sanitizeHtml() !!}</div>
        </section>
    @endif

    <section class="alena-report-block">
        <h3 class="alena-report-title">{{ __('ui.reports_modal.documents') }}</h3>

        @forelse ($documents as $document)
            <a href="{{ $document['url'] }}" target="_blank" rel="noopener" class="alena-report-doc">
                <span class="alena-report-doc-icon">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedDocumentText" />
                </span>
                <span class="alena-report-doc-text">
                    <span class="alena-report-doc-label">{{ $document['label'] }}</span>
                    <span class="alena-report-doc-help">{{ trans()->has('ui.reports_modal.kinds.'.$document['kind']) ? __('ui.reports_modal.kinds.'.$document['kind']) : __('ui.reports_modal.kinds.other') }}</span>
                </span>
                <span class="alena-report-doc-action">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowDownTray" class="alena-report-doc-action-icon" />
                    {{ __('ui.reports_modal.download') }}
                </span>
            </a>
        @empty
            <p class="alena-report-empty">{{ __('ui.reports_modal.no_documents') }}</p>
        @endforelse

        @if ($documents !== [])
            <p class="alena-report-help">{{ __('ui.reports_modal.documents_help') }}</p>
        @endif
    </section>
</div>
