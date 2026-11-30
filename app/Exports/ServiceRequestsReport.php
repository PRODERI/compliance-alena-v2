<?php

namespace App\Exports;

use App\Enums\Catalog;
use App\Enums\ServiceRequestDocumentKind;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestDocument;
use App\Models\ServiceRequestMember;
use App\Support\SpreadsheetCell;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * "Generar informes" (v1: Exports/Reports/generarReports). Mismas columnas DD que v1, sin las de
 * proveedor (D2) ni contables (D3). La columna Operador solo aparece para quien opera solicitudes (en v1,
 * para todos menos el Admin de cliente). Además de v1: representante legal, dirección y miembros adicionales. Los documentos no se enlazan con URLs públicas (§1.3): la
 * columna "Informe" lleva a la solicitud en la plataforma, que pide sesión.
 *
 * @implements WithMapping<ServiceRequest>
 */
class ServiceRequestsReport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    /** @param  Builder<ServiceRequest>  $query */
    public function __construct(private Builder $query, private bool $withOperator) {}

    /** @return Builder<ServiceRequest> */
    public function query(): Builder
    {
        return $this->query->clone()->with(['user.company', 'operator', 'documents', 'members'])->reorder()->oldest();
    }

    /** @return list<string> */
    public function headings(): array
    {
        return array_values(array_filter([
            'Code',
            'Fecha de solicitud',
            $this->withOperator ? 'Operador' : null,
            'Empresa',
            'Usuario',
            'Tipo de servicio',
            'Evaluado',
            'Identificación',
            'Contraparte',
            'Representante legal',
            'Identificación del representante legal',
            'Cargo',
            'Dirección',
            'Ciudad',
            'Miembros adicionales',
            'Comentario del Cliente',
            'Formatos',
            'Informe',
            'Concepto',
            '¿Es PEP?',
            'Fecha de finalizado el servicio',
            'Persona de contacto',
            'Cargo de la persona de contacto',
            'Correo de la persona de contacto',
            'Estado',
            'Fecha paso a DDI',
            'Motivo paso a DDI',
            'Comentario del Operador',
            'Observación',
        ], fn (?string $heading) => $heading !== null));
    }

    /**
     * @param  ServiceRequest  $row
     * @return list<string|null>
     */
    public function map($row): array
    {
        $reports = $row->documents->filter(fn (ServiceRequestDocument $d) => $d->kind === ServiceRequestDocumentKind::ResultReport->value);

        $values = [
            $row->code,
            $this->date($row->created_at),
            $this->withOperator ? ($row->operator?->fullName() ?? '') : false,
            $row->user->company->name ?? '',
            $row->user->fullName(),
            CatalogItem::labelFor(Catalog::ServiceTypes, $row->type_service),
            $row->name_of_the_evaluated,
            $row->identification_number,
            trim($row->counterparty.($row->counterparty_detail ? " ({$row->counterparty_detail})" : '')),
            $row->legal_representative_name,
            $row->legal_representative_identification,
            $row->workstation,
            $row->address,
            $row->city,
            $row->members->map(fn (ServiceRequestMember $member) => $this->member($member))->implode('; '),
            $row->customer_comment,
            $row->documents->filter(fn (ServiceRequestDocument $d) => $d->systemKind() === null)
                ->map(fn (ServiceRequestDocument $d) => CatalogItem::labelFor(Catalog::DocumentKinds, $d->kind))->unique()->implode(', '),
            $reports->isNotEmpty() ? ServiceRequestResource::getUrl('index', ['tableSearch' => $row->code]) : '',
            CatalogItem::labelFor(Catalog::Results, $row->result),
            $row->is_pep === null ? 'No' : ($row->is_pep ? 'Sí' : 'No'),
            $this->date($row->date_end_service),
            $row->contact_person_name,
            $row->contact_person_position,
            $row->contact_person_email,
            $row->status->getLabel(),
            $this->date($row->intensified_at),
            $row->intensified_reason ?? '',
            trim(strip_tags((string) $row->operador_to_customer_comment)),
            $row->observacion ?? '',
        ];

        // Nombres, comentarios y correos los escribe el cliente: nada debe llegar a Excel como fórmula.
        return array_values(array_map(SpreadsheetCell::safe(...), array_filter($values, fn ($value) => $value !== false)));
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        $last = $sheet->getHighestColumn();

        $sheet->getStyle("A1:{$last}{$sheet->getHighestRow()}")->getBorders()->getAllBorders()->setBorderStyle('thin');

        return [
            1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => 'C5D9F1']]],
        ];
    }

    /** "ANA PÉREZ (Representante legal) · Cédula de ciudadanía 123", sin las partes que falten. */
    private function member(ServiceRequestMember $member): string
    {
        $role = CatalogItem::labelFor(Catalog::MemberRoles, $member->role) ?? $member->role;
        $document = trim((CatalogItem::labelFor(Catalog::DocumentTypes, $member->type_document) ?? (string) $member->type_document).' '.$member->identification_number);

        return implode(' · ', array_filter([
            trim($member->name.(filled($role) ? " ({$role})" : '')),
            $document,
        ]));
    }

    private function date(?CarbonInterface $date): ?string
    {
        return $date?->timezone((string) config('compliance.display_timezone'))->format('Y-m-d H:i:s');
    }
}
