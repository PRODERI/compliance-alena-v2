<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Tipo de archivo de una solicitud. Los de carga usan la misma clave que el JSON formats de v1;
 * los demás, el nombre de la columna de v1 de donde vienen.
 */
enum ServiceRequestDocumentKind: string implements HasLabel
{
    case Identification = 'identification_document_file';
    case Rut = 'rut_file';
    case ChamberOfCommerce = 'chamber_commerce_file';
    case FinancialStatements = 'financial_state_file';
    case BankCertification = 'bank_certification_file';
    case CommercialReferences = 'commercial_references_file';
    case ShareholdingComposition = 'shareholding_composition_file';
    case IncomeStatement = 'statement_income_file';
    case KnowledgeFormat = 'knowledge_format_file';
    case CreditApplication = 'credit_application_file';
    case PaymentSlip = 'payment_slip_file';
    case Vixor = 'vixor_file';
    case Other = 'other_file';
    case DdiAdditional = 'ddi_additional_files';
    case ResultReport = 'result_document';
    case Concept = 'concept_document';
    case CustomConcept = 'custom_concept_document';

    public function getLabel(): string
    {
        return match ($this) {
            self::Identification => 'Documento de identidad',
            self::Rut => 'RUT',
            self::ChamberOfCommerce => 'Cámara de comercio',
            self::FinancialStatements => 'Estados financieros',
            self::BankCertification => 'Certificación bancaria',
            self::CommercialReferences => 'Referencias comerciales',
            self::ShareholdingComposition => 'Composición accionaria',
            self::IncomeStatement => 'Declaración de renta',
            self::KnowledgeFormat => 'Formato de conocimiento',
            self::CreditApplication => 'Solicitud de crédito',
            self::PaymentSlip => 'Comprobante de pago',
            self::Vixor => 'Consulta Vixor',
            self::Other => 'Otros documentos',
            self::DdiAdditional => 'Documentos adicionales DDI',
            self::ResultReport => 'Informe de resultado',
            self::Concept => 'Concepto',
            self::CustomConcept => 'Concepto del oficial de cumplimiento',
        };
    }

    /** Documentos que carga el cliente (vienen del JSON formats de v1). */
    public function isClientUpload(): bool
    {
        return ! in_array($this, [self::ResultReport, self::Concept, self::CustomConcept], true);
    }
}
