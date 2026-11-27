<?php

namespace App\Actions\ServiceRequests;

use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** El operador se asigna una solicitud pendiente (v1: "Asignarme"). */
class TakeRequest extends Operation
{
    public function handle(User $operator, ServiceRequest $request): ServiceRequest
    {
        DB::transaction(function () use ($operator, $request) {
            $request = ServiceRequest::query()->lockForUpdate()->findOrFail($request->getKey());

            if ($request->user_operador_id !== null) {
                throw ValidationException::withMessages(['status' => 'Otro operador ya tomó esta solicitud.']);
            }

            $this->ensureTransition($request, ServiceRequestStatus::InProcess);
            $request->update(['status' => ServiceRequestStatus::InProcess, 'user_operador_id' => $operator->id]);
        });

        $request->refresh();
        $this->notifyClient($request);

        return $request;
    }
}
