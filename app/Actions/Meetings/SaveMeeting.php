<?php

namespace App\Actions\Meetings;

use App\Enums\MeetingSignatureStatus;
use App\Models\MeetingAssistant;
use App\Models\MeetingDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Crea o edita un acta con sus asistentes y evidencias (v1: NewMettingForm / EditMettingForm). Los
 * asistentes se reutilizan por correo y se actualiza su nombre y cargo. Al editar, las firmas se
 * reinician y el acta vuelve a "Ningún asistente ha firmado", como en v1.
 */
class SaveMeeting
{
    /**
     * Datos: name, company_id, date, date_start, date_end, modality, objective, work_schedule,
     * performed_activities, conclusions_and_commitments, assistants (fullname, position, email, type),
     * evidences (rutas ya guardadas en el disco de evidencias) y evidence_names (ruta → nombre original).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, array $data, ?MeetingDocument $meeting = null): MeetingDocument
    {
        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'company_id' => ['required', Rule::exists('companies', 'id')],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'date_start' => ['required'],
            'date_end' => ['required'],
            'modality' => ['required', 'string'],
            'objective' => ['required', 'string'],
            'work_schedule' => ['required', 'string'],
            'performed_activities' => ['required', 'string'],
            'conclusions_and_commitments' => ['required', 'string'],
            'assistants' => ['required', 'array', 'min:1'],
            'assistants.*.fullname' => ['required', 'string', 'max:255', 'distinct'],
            'assistants.*.position' => ['required', 'string', 'max:255'],
            'assistants.*.email' => ['required', 'email', 'max:255', 'distinct:ignore_case'],
            'assistants.*.type' => ['required', 'string'],
            'evidences' => ['nullable', 'array'],
            'evidences.*' => ['string'],
            'evidence_names' => ['nullable', 'array'],
        ], [], ['assistants.*.email' => 'correo del asistente', 'assistants.*.fullname' => 'nombre del asistente'])->validate();

        return DB::transaction(function () use ($actor, $data, $meeting) {
            $meeting ??= new MeetingDocument([
                'code' => $this->newCode(),
                'user_id' => $actor->id,
            ]);

            $meeting->fill([
                ...array_intersect_key($data, array_flip([
                    'name', 'company_id', 'date', 'date_start', 'date_end', 'modality', 'objective',
                    'work_schedule', 'performed_activities', 'conclusions_and_commitments',
                ])),
                'signature_status' => MeetingSignatureStatus::NoneSigned,
            ])->save();

            $assistants = [];
            foreach ($data['assistants'] as $row) {
                $assistant = MeetingAssistant::query()->firstOrNew(['email' => mb_strtolower(trim($row['email']))]);
                $assistant->fill(['fullname' => trim($row['fullname']), 'position' => trim($row['position'])])->save();
                $assistants[$assistant->id] = [
                    'type' => $row['type'],
                    'approved' => null, 'ip_address' => null, 'browser' => null, 'device' => null, 'comment' => null, 'approval_date' => null,
                ];
            }
            $meeting->assistants()->sync($assistants);

            $evidences = array_values($data['evidences'] ?? []);
            $meeting->evidences()->whereNotIn('path', $evidences)->delete();
            foreach ($evidences as $path) {
                $meeting->evidences()->firstOrCreate(['path' => $path], [
                    'disk' => (string) config('compliance.meetings.evidences.disk'),
                    'original_name' => (string) ($data['evidence_names'][$path] ?? basename($path)),
                    'uploaded_by' => $actor->id,
                ]);
            }

            return $meeting;
        });
    }

    private function newCode(): string
    {
        do {
            $code = uniqid((string) config('compliance.meetings.code_prefix'));
        } while (MeetingDocument::withTrashed()->where('code', $code)->exists());

        return $code;
    }
}
