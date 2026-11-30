<?php

use App\Enums\ServiceRequestStatus as Status;

it('permite el flujo normal de v1', function (Status $from, Status $to) {
    expect($from->canTransitionTo($to))->toBeTrue();
})->with([
    'tomar' => [Status::Pending, Status::InProcess],
    'rechazar después de tomarla' => [Status::InProcess, Status::Rejected],
    'cancela el cliente' => [Status::Pending, Status::CancelledByClient],
    'cancela el operador' => [Status::InProcess, Status::Cancelled],
    'cerrar' => [Status::InProcess, Status::Done],
    'intensificar' => [Status::InProcess, Status::Intensified],
    'cerrar intensificada' => [Status::Intensified, Status::Done],
    'devolver al inicio desde finalizada' => [Status::Done, Status::Pending],
    'devolver al inicio desde rechazada' => [Status::Rejected, Status::Pending],
]);

it('bloquea las transiciones que v1 no tenía', function (Status $from, Status $to) {
    expect($from->canTransitionTo($to))->toBeFalse();
})->with([
    'cerrar sin tomar' => [Status::Pending, Status::Done],
    'intensificar sin tomar' => [Status::Pending, Status::Intensified],
    'reabrir realizada' => [Status::Done, Status::InProcess],
    'cliente cancela en proceso' => [Status::InProcess, Status::CancelledByClient],
    'rechazar sin tomarla' => [Status::Pending, Status::Rejected],
    'rechazar intensificada' => [Status::Intensified, Status::Rejected],
    'quedarse en pendiente' => [Status::Pending, Status::Pending],
]);

it('marca como finales los estados de cierre', function () {
    expect(array_values(array_filter(Status::cases(), fn (Status $s) => $s->isFinal())))
        ->toBe([Status::Done, Status::Cancelled, Status::CancelledByClient, Status::Rejected]);
});
