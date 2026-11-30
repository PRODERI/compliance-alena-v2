@php
    use Filament\Support\Icons\Heroicon;

    /** @var \App\Models\ServiceRequest $request */
    $status = $request->status;
    $dash = '—';
    $timezone = config('compliance.display_timezone');

    $counterparty = filled($request->counterparty)
        ? $request->counterparty.(filled($request->counterparty_detail) ? ' ('.$request->counterparty_detail.')' : '')
        : null;

    // Datos de la persona o empresa en tarjetas, como en v1 (cuatro por fila en pantallas de portátil).
    $cards = [
        ['icon' => Heroicon::OutlinedUser, 'label' => __('ui.info_modal.person_type'), 'value' => $personType],
        ['icon' => Heroicon::OutlinedArrowsRightLeft, 'label' => __('ui.info_modal.counterparty'), 'value' => $counterparty],
        ...(filled($request->legal_representative_name) ? [
            ['icon' => Heroicon::OutlinedIdentification, 'label' => __('ui.info_modal.legal_representative'), 'value' => $request->legal_representative_name.' · '.$request->legal_representative_identification],
        ] : []),
        ['icon' => Heroicon::OutlinedBriefcase, 'label' => __('ui.info_modal.workstation'), 'value' => $request->workstation],
        ['icon' => Heroicon::OutlinedMapPin, 'label' => __('ui.info_modal.city'), 'value' => $request->city],
        ['icon' => Heroicon::OutlinedPhone, 'label' => __('ui.info_modal.phone'), 'value' => implode(' · ', array_filter([$request->phone_1, $request->phone_2]))],
        ['icon' => Heroicon::OutlinedHome, 'label' => __('ui.info_modal.address'), 'value' => $request->address],
    ];
@endphp

<div class="alena-report alena-info-wide">
    <section class="alena-report-result alena-report-{{ $tone }}">
        <div class="alena-report-result-head">
            <x-filament::icon :icon="$status->getIcon()" class="alena-report-result-icon" />
            <div>
                <p class="alena-report-caption">{{ __('ui.info_modal.evaluated') }}</p>
                <p class="alena-report-result-label">{{ $request->name_of_the_evaluated }}</p>
            </div>
        </div>

        <dl class="alena-report-facts alena-info-facts">
            <div>
                <dt>{{ $documentType ?? __('ui.info_modal.document') }}</dt>
                <dd>{{ $request->identification_number }}</dd>
            </div>
            <div>
                <dt>{{ __('ui.info_modal.status') }}</dt>
                <dd>{{ $status->getLabel() }}</dd>
            </div>
            <div>
                <dt>{{ __('ui.info_modal.service') }}</dt>
                <dd>{{ $request->type_service }}</dd>
            </div>
            <div>
                <dt>{{ __('ui.info_modal.requested') }}</dt>
                <dd>{{ $request->created_at?->timezone($timezone)->format('d/m/Y h:i A') }}</dd>
            </div>
        </dl>
    </section>

    <section class="alena-report-block">
        <h3 class="alena-report-title">{{ __('ui.info_modal.contact') }}</h3>
        <dl class="alena-info-cards">
            @foreach ($cards as $card)
                <div class="alena-info-card">
                    <span class="alena-info-card-icon"><x-filament::icon :icon="$card['icon']" /></span>
                    <div>
                        <dt>{{ $card['label'] }}</dt>
                        <dd @class(['alena-info-empty' => blank($card['value'])])>{{ filled($card['value']) ? $card['value'] : $dash }}</dd>
                    </div>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="alena-report-block">
        <h3 class="alena-report-title">{{ __('ui.info_modal.comments') }}</h3>
        <div class="alena-info-comments alena-info-comments-wide">
            <div>
                <p class="alena-report-caption">{{ __('ui.info_modal.customer_comment') }}</p>
                <p @class(['alena-info-text', 'alena-info-empty' => blank($request->customer_comment)])>{{ filled($request->customer_comment) ? $request->customer_comment : __('ui.info_modal.none') }}</p>
            </div>
            <div>
                <p class="alena-report-caption">{{ __('ui.info_modal.operator_comment') }}</p>
                @if (filled($request->operador_to_customer_comment))
                    <div class="alena-info-text">{!! str($request->operador_to_customer_comment)->sanitizeHtml() !!}</div>
                @else
                    <p class="alena-info-text alena-info-empty">{{ __('ui.info_modal.none') }}</p>
                @endif
            </div>
            @if (filled($request->ddi_requested_docs))
                <div class="alena-info-comments-full">
                    <p class="alena-report-caption">{{ __('ui.info_modal.ddi_docs') }}</p>
                    <p class="alena-info-text">{{ $request->ddi_requested_docs }}</p>
                </div>
            @endif
            @if ($showInternalNotes ?? false)
                <div class="alena-info-comments-full">
                    <p class="alena-report-caption">{{ __('ui.internal_notes.label') }} · {{ __('ui.internal_notes.help') }}</p>
                    <p @class(['alena-info-text', 'alena-info-empty' => blank($request->operador_comment)])>{{ filled($request->operador_comment) ? $request->operador_comment : __('ui.info_modal.none') }}</p>
                </div>
            @endif
        </div>
    </section>

    @if ($request->members->isNotEmpty())
        <section class="alena-report-block">
            <h3 class="alena-report-title">{{ __('ui.info_modal.members') }}</h3>
            <div class="alena-info-members">
                @foreach ($request->members as $member)
                    <div class="alena-info-member">
                        <span class="alena-report-doc-icon">
                            <x-filament::icon :icon="Heroicon::OutlinedUser" />
                        </span>
                        <span class="alena-report-doc-text">
                            <span class="alena-report-doc-label">{{ $member->name }}</span>
                            <span class="alena-report-doc-help">
                                {{ $member->type_document }} {{ $member->identification_number }}
                                @if (filled($member->role)) · {{ \App\Models\CatalogItem::labelFor(\App\Enums\Catalog::MemberRoles, $member->role) }}@endif
                            </span>
                        </span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <section class="alena-report-block">
        <div class="alena-info-title-row">
            <h3 class="alena-report-title">{{ __('ui.info_modal.documents') }}</h3>
            @if ($documents !== [])
                <span class="alena-report-chip">{{ trans_choice('ui.info_modal.files', count($documents), ['count' => count($documents)]) }}</span>
            @endif
        </div>

        @if ($documents === [])
            <p class="alena-report-empty">{{ __('ui.info_modal.no_documents') }}</p>
        @else
            <div class="alena-info-docs-wrap">
                <table class="alena-info-docs">
                    <thead>
                        <tr>
                            <th>{{ __('ui.info_modal.doc_type') }}</th>
                            <th>{{ __('ui.info_modal.doc_file') }}</th>
                            <th>{{ __('ui.info_modal.doc_uploaded') }}</th>
                            <th><span class="sr-only">{{ __('ui.info_modal.open') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($documents as $document)
                            <tr>
                                <td>
                                    <span class="alena-info-doc-type">
                                        <span class="alena-report-doc-icon"><x-filament::icon :icon="Heroicon::OutlinedDocumentText" /></span>
                                        {{ $document['label'] }}
                                    </span>
                                </td>
                                <td class="alena-info-doc-file">{{ $document['file'] ?? $dash }}</td>
                                <td class="alena-info-doc-date">{{ $document['uploaded'] ?? $dash }}</td>
                                <td class="alena-info-doc-action">
                                    <a href="{{ $document['open_url'] }}" target="_blank" rel="noopener" class="alena-report-doc-action">
                                        <x-filament::icon :icon="Heroicon::OutlinedEye" class="alena-report-doc-action-icon" />
                                        {{ __('ui.info_modal.open') }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
