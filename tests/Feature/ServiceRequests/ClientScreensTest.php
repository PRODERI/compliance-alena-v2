<?php

use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\ServiceRequests\Pages\CreateServiceRequest;
use App\Filament\Resources\ServiceRequests\Pages\ListServiceRequests;
use App\Models\Company;
use App\Models\ServiceRequest;
use App\Services\DocumentStorage;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
    Mail::fake();
    Queue::fake();
    config(['compliance.documents.disk' => 'documents_test', 'filesystems.disks.documents_test' => ['driver' => 'local', 'root' => storage_path('framework/testing/documents')]]);
    Storage::fake('documents_test');
});

it('crea una solicitud desde el formulario, con los archivos en la carpeta de v1', function () {
    $client = userWithRole('Standard');
    actingAs($client);

    livewire(CreateServiceRequest::class)
        ->fillForm([
            'type_service' => 'Debida Diligencia',
            'type_document' => 'Cedula de Ciudadania',
            'identification_number' => '1032456789',
            'name_of_the_evaluated' => 'Pedro Pérez',
            'person_type' => 'Natural',
            'counterparty' => 'Proveedor',
            'address' => 'Calle 1 # 2-3',
            'city' => 'Cali',
            'documents.identification_document_file' => UploadedFile::fake()->create('cedula.pdf', 10, 'application/pdf'),
            'documents.rut_file' => UploadedFile::fake()->create('rut.pdf', 10, 'application/pdf'),
            'documents.knowledge_format_file' => UploadedFile::fake()->create('formato.pdf', 10, 'application/pdf'),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $request = ServiceRequest::sole();
    $rut = $request->documents()->where('kind', 'rut_file')->sole();

    expect($rut->path)->toStartWith('CONSULTORES/'.$client->company->name.'/'.now()->format('Y/m').'/1032456789/Formatos/rut_file-');
    Storage::disk('documents_test')->assertExists($rut->path);
});

it('el último paso resume todo lo que se va a enviar', function () {
    actingAs(userWithRole('Standard'));

    livewire(CreateServiceRequest::class)
        ->fillForm([
            'type_service' => 'Debida Diligencia', 'type_document' => 'Cedula de Ciudadania', 'identification_number' => '1032456789',
            'name_of_the_evaluated' => 'pedro pérez', 'person_type' => 'Natural', 'counterparty' => 'Proveedor', 'address' => 'Calle 1 # 2-3', 'city' => 'Cali',
            'documents.rut_file' => UploadedFile::fake()->create('rut-pedro.pdf', 10, 'application/pdf'),
            'customer_comment' => 'Es un proveedor nuevo',
        ])
        ->assertSee(__('ui.steps.review.evaluated'))
        ->assertSee('PEDRO PÉREZ')
        ->assertSee('1032456789')
        ->assertSee(__('ui.steps.review.documents', ['count' => 1]))
        ->assertSee('rut-pedro.pdf')
        ->assertSee('Es un proveedor nuevo')
        ->assertSee(__('ui.steps.review.submit'));
});

it('el formulario pide los documentos obligatorios', function () {
    actingAs(userWithRole('Standard'));

    livewire(CreateServiceRequest::class)
        ->fillForm([
            'type_service' => 'Debida Diligencia', 'type_document' => 'Cedula de Ciudadania', 'identification_number' => '1032456789',
            'name_of_the_evaluated' => 'X', 'person_type' => 'Natural', 'counterparty' => 'Proveedor', 'address' => 'Calle 1 # 2-3', 'city' => 'Cali',
        ])
        ->call('create')
        ->assertHasFormErrors(['documents.rut_file' => 'required']);
});

it('el representante legal se ve y es obligatorio solo para Cliente o Proveedor persona jurídica', function (string $counterparty, string $personType, bool $shown) {
    actingAs(userWithRole('Standard'));

    $form = livewire(CreateServiceRequest::class)
        ->fillForm(['type_service' => 'Debida Diligencia', 'person_type' => $personType, 'counterparty' => $counterparty]);

    if ($shown) {
        $form->assertFormFieldVisible('legal_representative_name')
            ->assertFormFieldVisible('legal_representative_identification')
            ->call('create')
            ->assertHasFormErrors(['legal_representative_name' => 'required', 'legal_representative_identification' => 'required']);
    } else {
        $form->assertFormFieldHidden('legal_representative_name')
            ->assertFormFieldHidden('legal_representative_identification');
    }
})->with([
    'Proveedor jurídica' => ['Proveedor', 'Juridica', true],
    'Cliente jurídica' => ['Cliente', 'Juridica', true],
    'Proveedor natural' => ['Proveedor', 'Natural', false],
    'Empleado jurídica' => ['Empleado', 'Juridica', false],
]);

it('el formulario avisa si ya hay una solicitud rechazada de esa persona en la empresa', function () {
    $client = userWithRole('Standard');
    $rejected = ServiceRequest::factory()->for(userWithRole('Standard', $client->company))->status(ServiceRequestStatus::Rejected)
        ->create(['type_document' => 'Cedula de Ciudadania', 'identification_number' => '1032456789']);
    actingAs($client);

    livewire(CreateServiceRequest::class)
        ->fillForm([
            'type_service' => 'Debida Diligencia', 'type_document' => 'Cedula de Ciudadania', 'identification_number' => '1032456789',
            'name_of_the_evaluated' => 'X', 'person_type' => 'Natural', 'counterparty' => 'Proveedor', 'address' => 'Calle 1 # 2-3', 'city' => 'Cali',
        ])
        ->call('create')
        ->assertHasFormErrors(['identification_number'])
        ->assertSee($rejected->code);

    expect(ServiceRequest::query()->count())->toBe(1);
});

it('Mis solicitudes muestra lo mismo que v1 para cada rol', function (string $role, string $sees) {
    $company = Company::factory()->create();
    $colleague = ServiceRequest::factory()->for(userWithRole('Standard', $company))->create();
    $stranger = ServiceRequest::factory()->create();

    $actor = userWithRole($role, $role === 'Admin' ? $company : null);
    if ($role === 'Oficial de Cumplimiento') {
        $actor->assignedCompanies()->attach($company);
    }
    $own = ServiceRequest::factory()->for($actor)->create();

    actingAs($actor);
    $list = livewire(ListServiceRequests::class)->assertCanNotSeeTableRecords([$stranger]);

    // Soporte opera todo (bandejas, reportes), pero aquí solo ve lo que pidió, como en v1.
    $sees === 'own'
        ? $list->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$colleague])
        : $list->assertCanSeeTableRecords([$colleague]);
})->with([
    'soporte administrativo' => ['soporte_administrativo', 'own'],
    'Standard' => ['Standard', 'own'],
    'Admin de cliente' => ['Admin', 'company'],
    'Oficial (empresas asignadas)' => ['Oficial de Cumplimiento', 'company'],
]);

it('quien opera todo sigue viendo todas las solicitudes fuera de Mis solicitudes', function () {
    $support = userWithRole('soporte_administrativo');
    $stranger = ServiceRequest::factory()->create();

    expect(ServiceRequest::query()->visibleTo($support)->whereKey($stranger->id)->exists())->toBeTrue();
});

it('cada quien ve sus solicitudes y los contadores por estado', function () {
    $client = userWithRole('Standard');
    $mine = ServiceRequest::factory()->for($client)->count(2)->create();
    ServiceRequest::factory()->for($client)->status(ServiceRequestStatus::Done)->create();
    $other = ServiceRequest::factory()->create();

    actingAs($client);
    livewire(ListServiceRequests::class)
        ->assertCanSeeTableRecords($mine)
        ->assertCanNotSeeTableRecords([$other])
        ->set('activeTab', 'pending')
        ->assertCountTableRecords(2);
});

it('cancela una solicitud pendiente desde la lista', function () {
    $client = userWithRole('Standard');
    $request = ServiceRequest::factory()->for($client)->create();

    actingAs($client);
    livewire(ListServiceRequests::class)->callAction(TestAction::make('cancel')->table($request));

    expect($request->fresh()?->status)->toBe(ServiceRequestStatus::CancelledByClient);
});

it('quien no crea solicitudes no ve Mis solicitudes', function () {
    actingAs(userWithRole('Empleados'))->get('/service-requests')->assertForbidden();
});

describe('descarga de documentos', function () {
    it('descarga con enlace firmado y registra la lectura del informe por el cliente', function () {
        $client = userWithRole('Standard');
        $request = ServiceRequest::factory()->for($client)->create();
        Storage::disk('documents_test')->put('informes/r.pdf', 'pdf');
        $document = $request->documents()->create(['kind' => 'result_document', 'disk' => 'documents_test', 'path' => 'informes/r.pdf']);

        actingAs($client)->get(app(DocumentStorage::class)->signedUrl($document))->assertOk()->assertDownload('r.pdf');

        expect($request->reads()->count())->toBe(1);
    });

    it('Abrir muestra un PDF en el navegador; Descargar lo descarga', function () {
        $client = userWithRole('Standard');
        $request = ServiceRequest::factory()->for($client)->create();
        Storage::disk('documents_test')->put('docs/rut.pdf', "%PDF-1.4\n%%EOF");
        $document = $request->documents()->create(['kind' => 'rut_file', 'disk' => 'documents_test', 'path' => 'docs/rut.pdf']);
        $storage = app(DocumentStorage::class);

        actingAs($client);
        expect(get($storage->signedUrl($document, inline: true))->assertOk()->headers->get('Content-Disposition'))->toStartWith('inline')
            ->and(get($storage->signedUrl($document))->assertOk()->headers->get('Content-Disposition'))->toStartWith('attachment');

        // "ver" va dentro de la firma: agregarlo a un enlace de descarga lo invalida.
        get($storage->signedUrl($document).'&ver=1')->assertForbidden();
    });

    it('Abrir un archivo que no es PDF ni imagen lo descarga', function () {
        $client = userWithRole('Standard');
        $request = ServiceRequest::factory()->for($client)->create();
        Storage::disk('documents_test')->put('docs/nota.html', '<html><script>alert(1)</script></html>');
        $document = $request->documents()->create(['kind' => 'other_file', 'disk' => 'documents_test', 'path' => 'docs/nota.html']);

        actingAs($client)->get(app(DocumentStorage::class)->signedUrl($document, inline: true))->assertOk()->assertDownload('nota.html');
    });

    it('sin firma o de otra persona no se descarga', function () {
        $request = ServiceRequest::factory()->create();
        Storage::disk('documents_test')->put('x.pdf', 'pdf');
        $document = $request->documents()->create(['kind' => 'rut_file', 'disk' => 'documents_test', 'path' => 'x.pdf']);

        actingAs($request->user)->get("/documentos/{$document->id}")->assertForbidden();
        actingAs(userWithRole('Standard'))->get(app(DocumentStorage::class)->signedUrl($document))->assertForbidden();
    });

    it('un invitado va al inicio de sesión', function () {
        $document = ServiceRequest::factory()->create()->documents()->create(['kind' => 'rut_file', 'disk' => 'documents_test', 'path' => 'x.pdf']);

        get(app(DocumentStorage::class)->signedUrl($document))->assertRedirect('/login');
    });
});
