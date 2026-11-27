@php
    /** @var \App\Models\ServiceRequest $request */
    $status = $request->status;
    $dash = '—';
@endphp

<div class="alena-report">
    <section class="alena-report-result alena-report-{{ $tone }}">
        <div class="alena-report-result-head">
            <x-filament::icon :icon="$status->getIcon()" class="alena-report-result-icon" />
            <div>
                <p class="alena-report-caption">{{ __('ui.info_modal.evaluated') }}</p>
                <p class="alena-report-result-label">{{ $request->name_of_the_evaluated }}</p>
            </div>
        </div>

        <dl class="alena-report-facts">
            <div>
                <dt>{{ $documentType }}</dt>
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
                <dd>{{ $request->created_at?->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A') }}</dd>
            </div>
        </dl>

        <div class="alena-info-chips">
            @if (filled($personType))
                <span class="alena-report-chip">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedUser" class="alena-report-chip-icon" />
                    {{ $personType }}
                </span>
            @endif
            @if (filled($request->counterparty))
                <span class="alena-report-chip">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowsRightLeft" class="alena-report-chip-icon" />
                    {{ __('ui.info_modal.counterparty') }}: {{ $request->counterparty }}@if (filled($request->counterparty_detail)) ({{ $request->counterparty_detail }})@endif
                </span>
            @endif
        </div>
    </section>

    <section class="alena-report-block">
        <h3 class="alena-report-title">{{ __('ui.info_modal.contact') }}</h3>
        <dl class="alena-info-grid">
            @foreach ([
                'workstation' => $request->workstation,
                'city' => $request->city,
                'phone' => $request->phone_1,
                'address' => $request->address,
            ] as $key => $value)
                <div>
                    <dt>{{ __("ui.info_modal.{$key}") }}</dt>
                    <dd @class(['alena-info-empty' => blank($value)])>{{ filled($value) ? $value : $dash }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    @if ($request->members->isNotEmpty())
        <section class="alena-report-block">
            <h3 class="alena-report-title">{{ __('ui.info_modal.members') }}</h3>
            <div class="alena-info-members">
                @foreach ($request->members as $member)
                    <div class="alena-info-member">
                        <span class="alena-report-doc-icon">
                            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedUser" />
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
        <h3 class="alena-report-title">{{ __('ui.info_modal.comments') }}</h3>
        <div class="alena-info-comments">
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
                <div>
                    <p class="alena-report-caption">{{ __('ui.info_modal.ddi_docs') }}</p>
                    <p class="alena-info-text">{{ $request->ddi_requested_docs }}</p>
                </div>
            @endif
        </div>
    </section>

    <section class="alena-report-block">
        <h3 class="alena-report-title">{{ __('ui.info_modal.documents') }}</h3>

        @forelse ($documents as $document)
            <a href="{{ $document['url'] }}" target="_blank" rel="noopener" class="alena-report-doc">
                <span class="alena-report-doc-icon">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedPaperClip" />
                </span>
                <span class="alena-report-doc-text">
                    <span class="alena-report-doc-label">{{ $document['label'] }}</span>
                </span>
                <span class="alena-report-doc-action">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedEye" class="alena-report-doc-action-icon" />
                    {{ __('ui.info_modal.open') }}
                </span>
            </a>
        @empty
            <p class="alena-report-empty">{{ __('ui.info_modal.no_documents') }}</p>
        @endforelse
    </section>
</div>
