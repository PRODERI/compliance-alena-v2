{{-- Último paso de Nueva solicitud: todo lo que se va a enviar, para revisarlo antes. Datos de ServiceRequestForm::reviewSummary. --}}
@php
    use Filament\Support\Icons\Heroicon;

    $dash = '—';
@endphp

<div class="alena-report">
    <section class="alena-report-result alena-report-neutral">
        <div class="alena-report-result-head">
            <x-filament::icon :icon="Heroicon::OutlinedUserCircle" class="alena-report-result-icon" />
            <div>
                <p class="alena-report-caption">{{ __('ui.steps.review.evaluated') }}</p>
                <p class="alena-report-result-label">{{ $evaluated ?: $dash }}</p>
            </div>
        </div>

        <dl class="alena-report-facts">
            <div>
                <dt>{{ $documentType ?: __('ui.steps.review.document') }}</dt>
                <dd>{{ $identification ?: $dash }}</dd>
            </div>
            <div>
                <dt>{{ __('ui.steps.review.service') }}</dt>
                <dd>{{ $service ?: $dash }}</dd>
            </div>
            <div>
                <dt>{{ __('ui.steps.review.person_type') }}</dt>
                <dd>{{ $personType ?: $dash }}</dd>
            </div>
            <div>
                <dt>{{ __('ui.steps.review.counterparty') }}</dt>
                <dd>{{ $counterparty ?: $dash }}</dd>
            </div>
        </dl>
    </section>

    <section class="alena-report-block">
        <h3 class="alena-report-title">{{ __('ui.steps.review.contact') }}</h3>
        <dl class="alena-info-grid">
            @foreach ($contact as $label => $value)
                <div>
                    <dt>{{ $label }}</dt>
                    <dd @class(['alena-info-empty' => blank($value)])>{{ filled($value) ? $value : $dash }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="alena-report-block">
        <h3 class="alena-report-title">{{ __('ui.steps.review.documents', ['count' => count($documents)]) }}</h3>

        @forelse ($documents as $document)
            <div class="alena-report-doc">
                <span class="alena-report-doc-icon">
                    <x-filament::icon :icon="Heroicon::OutlinedPaperClip" />
                </span>
                <span class="alena-report-doc-text">
                    <span class="alena-report-doc-label">{{ $document['label'] }}</span>
                    <span class="alena-report-doc-help">{{ implode(', ', $document['files']) }}</span>
                </span>
                <span class="alena-report-doc-action">
                    <x-filament::icon :icon="Heroicon::OutlinedCheckCircle" class="alena-report-doc-action-icon" />
                    {{ __('ui.steps.review.attached') }}
                </span>
            </div>
        @empty
            <p class="alena-report-empty">{{ __('ui.steps.review.no_documents') }}</p>
        @endforelse
    </section>

    @if ($members !== [])
        <section class="alena-report-block">
            <h3 class="alena-report-title">{{ __('ui.steps.review.members', ['count' => count($members)]) }}</h3>
            <div class="alena-info-members">
                @foreach ($members as $member)
                    <div class="alena-info-member">
                        <span class="alena-report-doc-icon">
                            <x-filament::icon :icon="Heroicon::OutlinedUser" />
                        </span>
                        <span class="alena-report-doc-text">
                            <span class="alena-report-doc-label">{{ $member['name'] ?: $dash }}</span>
                            <span class="alena-report-doc-help">{{ $member['detail'] }}</span>
                        </span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if (filled($comment))
        <section class="alena-report-block">
            <h3 class="alena-report-title">{{ __('ui.steps.review.comment') }}</h3>
            <p class="alena-info-text">{{ $comment }}</p>
        </section>
    @endif
</div>
