<?php

use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Models\Company;
use App\Models\ServiceRequest;
use App\Services\ConceptPdf;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\View;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
});

/**
 * Datos con los que se arma el concepto en PDF (sin leer el PDF).
 *
 * @return array<string, mixed>
 */
function conceptData(ServiceRequest $request): array
{
    $data = [];
    View::composer('pdf.concept', function ($view) use (&$data) {
        $data = $view->getData();
    });
    app(ConceptPdf::class)->render($request);

    return $data;
}

it('en el cliente se asignan oficiales activos y se elige quién firma los conceptos', function () {
    $company = Company::factory()->create();
    $officer = userWithRole('Oficial de Cumplimiento');
    $inactive = userWithRole('Oficial de Cumplimiento');
    $inactive->update(['is_active' => false]);
    $operator = userWithRole('Operador');

    actingAs(userWithRole('Root'));
    livewire(EditCompany::class, ['record' => $company->getKey()])
        ->assertFormFieldExists('complianceOfficers', function (Select $field) use ($officer, $inactive, $operator) {
            $options = array_keys($field->getOptions());

            return in_array($officer->id, $options, true) && ! in_array($inactive->id, $options, true) && ! in_array($operator->id, $options, true);
        })
        ->fillForm(['complianceOfficers' => [$officer->id], 'concept_signer_id' => $officer->id])
        ->call('save')
        ->assertHasNoFormErrors();

    $company->refresh();
    expect($company->complianceOfficers->pluck('id')->all())->toBe([$officer->id])
        ->and($company->concept_signer_id)->toBe($officer->id)
        ->and($officer->assignedCompanies()->whereKey($company->id)->exists())->toBeTrue();
});

it('el administrador del propio cliente también puede firmar los conceptos, sin volverse oficial asignado', function () {
    $company = Company::factory()->create();
    $admin = userWithRole('Admin', $company);
    $inactiveAdmin = userWithRole('Admin', $company);
    $inactiveAdmin->update(['is_active' => false]);
    $client = userWithRole('Standard', $company);
    $otherAdmin = userWithRole('Admin');
    $officer = userWithRole('Oficial de Cumplimiento');

    actingAs(userWithRole('Root'));
    livewire(EditCompany::class, ['record' => $company->getKey()])
        ->assertFormFieldExists('complianceOfficers', fn (Select $field) => ! array_key_exists($admin->id, $field->getOptions()))
        ->assertFormFieldEnabled('concept_signer_id')
        ->assertFormFieldExists('concept_signer_id', fn (Select $field) => array_keys($field->getOptions()) === [$admin->id])
        ->fillForm(['complianceOfficers' => [$officer->id]])
        ->assertFormFieldExists('concept_signer_id', function (Select $field) use ($admin, $officer, $inactiveAdmin, $client, $otherAdmin) {
            $options = array_keys($field->getOptions());

            return in_array($admin->id, $options, true) && in_array($officer->id, $options, true)
                && array_intersect([$inactiveAdmin->id, $client->id, $otherAdmin->id], $options) === [];
        })
        ->fillForm(['concept_signer_id' => $admin->id])
        ->call('save')
        ->assertHasNoFormErrors();

    $company->refresh();
    expect($company->concept_signer_id)->toBe($admin->id)
        ->and($company->complianceOfficers->pluck('id')->all())->toBe([$officer->id]);

    $request = ServiceRequest::factory()->for($client)->status(ServiceRequestStatus::Done)->create(['result' => 'Favorable']);
    expect(conceptData($request)['signer']?->id)->toBe($admin->id);
});

it('el concepto lo firma el oficial activo del cliente; si no, el operador', function () {
    $company = Company::factory()->create();
    $officer = userWithRole('Oficial de Cumplimiento');
    $operator = userWithRole('Operador');
    $company->complianceOfficers()->attach($officer);

    $request = ServiceRequest::factory()->for(userWithRole('Standard', $company))->status(ServiceRequestStatus::Done)
        ->create(['result' => 'Favorable', 'user_operador_id' => $operator->id]);

    // Sin firmante elegido: firma el operador, como en v1.
    expect(conceptData($request)['signer']?->id)->toBe($operator->id);

    // No hace falta una firma cargada en el perfil: el concepto lleva un recuadro de firma electrónica.
    $company->update(['concept_signer_id' => $officer->id]);
    $data = conceptData($request->fresh());
    expect($data['signer']?->id)->toBe($officer->id)
        ->and($data)->not->toHaveKey('signature');

    // Si el oficial está inactivo, vuelve a firmar el operador.
    $officer->update(['is_active' => false]);
    expect(conceptData($request->fresh())['signer']?->id)->toBe($operator->id);
});

it('el recuadro de firma muestra los datos del firmante, sin su cargo del perfil; el código va solo junto al QR', function () {
    $company = Company::factory()->create();
    $officer = userWithRole('Oficial de Cumplimiento');
    $officer->profile()->updateOrCreate([], ['workstation' => 'USUARIO']);
    $company->complianceOfficers()->attach($officer);
    $company->update(['concept_signer_id' => $officer->id]);

    $request = ServiceRequest::factory()->for(userWithRole('Standard', $company))->status(ServiceRequestStatus::Done)
        ->create(['result' => 'Favorable']);
    $data = conceptData($request);

    $html = view('pdf.concept', $data)->render();

    expect($html)->toContain(e($officer->fullName()))
        ->toContain(__('concept.signer_role'))
        ->toContain(e($officer->email))
        ->toContain(__('concept.signed_badge'))
        ->and(str_contains($html, 'USUARIO'))->toBeFalse()
        ->and(substr_count($html, $data['verification']->code))->toBe(1);
});
