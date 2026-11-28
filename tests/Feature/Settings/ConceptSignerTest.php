<?php

use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Models\Company;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ConceptPdf;
use Filament\Forms\Components\Select;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
    Storage::fake(config('compliance.signatures.disk'));
});

/** Firma cargada en el perfil del usuario. */
function withSignature(User $user): User
{
    $path = UploadedFile::fake()->image('firma.png', 120, 40)->store('signatures', config('compliance.signatures.disk'));
    $user->profile()->updateOrCreate([], ['signature_path' => $path]);

    return $user->refresh();
}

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

it('el concepto lo firma el oficial del cliente si tiene firma; si no, el operador', function () {
    $company = Company::factory()->create();
    $officer = withSignature(userWithRole('Oficial de Cumplimiento'));
    $operator = withSignature(userWithRole('Operador'));
    $company->complianceOfficers()->attach($officer);

    $request = ServiceRequest::factory()->for(userWithRole('Standard', $company))->status(ServiceRequestStatus::Done)
        ->create(['result' => 'Favorable', 'user_operador_id' => $operator->id]);

    // Sin firmante elegido: firma el operador, como en v1.
    expect(conceptData($request)['operator']?->id)->toBe($operator->id);

    $company->update(['concept_signer_id' => $officer->id]);
    $data = conceptData($request->fresh());
    expect($data['operator']?->id)->toBe($officer->id)
        ->and($data['signature'])->toStartWith('data:image/');

    // Si el oficial no tiene firma cargada o está inactivo, vuelve a firmar el operador.
    $officer->profile()->update(['signature_path' => null]);
    expect(conceptData($request->fresh())['operator']?->id)->toBe($operator->id);
});
