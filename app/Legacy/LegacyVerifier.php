<?php

namespace App\Legacy;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Compara la copia de v1 con v2 después de importar (P7): conteos por tabla y por estado, archivos y
 * miembros esperados, una muestra de solicitudes y actas campo a campo y, si se pide, que los archivos
 * existan en el disco. Cada diferencia es un fallo; el comando sale con código distinto de 0.
 */
class LegacyVerifier
{
    /** @var list<array{check: string, v1: string, v2: string, ok: bool}> */
    private array $checks = [];

    public function __construct(private LegacyJson $json) {}

    /** @return list<array{check: string, v1: string, v2: string, ok: bool}> */
    public function run(int $sampleRequests = 50, int $sampleMeetings = 20, int $checkFiles = 0): array
    {
        $this->checks = [];
        $legacy = $this->legacy();

        foreach ([
            'companies' => 'companies',
            'users' => 'users',
            'profiles' => 'profiles',
            'service_requests' => 'service_requests',
            'service_read_documents' => 'document_reads',
            'metting_documents' => 'meeting_documents',
            'assistants' => 'meeting_assistants',
            'assistant_metting_document' => 'meeting_signatures',
            'metting_document_evidences' => 'meeting_evidences',
            'activity_log' => 'activity_log',
            'support_tickets' => 'support_tickets',
            'support_ticket_messages' => 'support_ticket_messages',
            'support_ticket_attachments' => 'support_ticket_attachments',
            'support_ticket_events' => 'support_ticket_events',
            'support_attention_log' => 'support_attention_log',
            'support_canned_responses' => 'support_canned_responses',
        ] as $v1 => $v2) {
            $this->compare("Filas de {$v2}", $legacy->table($v1)->count(), DB::table($v2)->count());
        }

        foreach ($legacy->table('support_tickets')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status') as $status => $total) {
            $this->compare("Tickets de soporte en estado {$status}", (int) $total, DB::table('support_tickets')->where('status', $status)->count());
        }

        foreach ($legacy->table('service_requests')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status') as $status => $total) {
            $this->compare("Solicitudes en estado {$status}", (int) $total, DB::table('service_requests')->where('status', $status)->count());
        }

        $expectedDocuments = 0;
        $expectedMembers = 0;
        $legacy->table('service_requests')->orderBy('id')
            ->select(['id', 'formats', 'result_document', 'concept_document', 'custom_concept_document', 'members'])
            ->chunk(500, function ($rows) use (&$expectedDocuments, &$expectedMembers) {
                foreach ($rows as $r) {
                    $expectedDocuments += count($this->json->documents($r->formats, $r->result_document, $r->concept_document, $r->custom_concept_document));
                    $expectedMembers += count($this->json->members($r->members));
                }
            });
        $this->compare('Archivos de solicitudes', $expectedDocuments, DB::table('service_request_documents')->count());
        $this->compare('Miembros de solicitudes', $expectedMembers, DB::table('service_request_members')->count());

        $this->sampleRequests($sampleRequests);
        $this->sampleMeetings($sampleMeetings);

        if ($checkFiles > 0) {
            $this->checkFiles($checkFiles);
        }

        return $this->checks;
    }

    private function sampleRequests(int $size): void
    {
        $fields = ['code', 'status', 'result', 'type_service', 'identification_number', 'user_id', 'created_at', 'date_end_service'];
        $differences = 0;
        $sample = $this->legacy()->table('service_requests')->inRandomOrder()->limit($size)->get();

        foreach ($sample as $v1) {
            $v2 = DB::table('service_requests')->find($v1->id);
            $paths = collect($this->json->documents($v1->formats, $v1->result_document, $v1->concept_document, $v1->custom_concept_document))->pluck('path')->sort()->values()->all();
            $v2Paths = DB::table('service_request_documents')->where('service_request_id', $v1->id)->orderBy('path')->pluck('path')->all();

            // date_end_service es DATETIME en hora local de v1: se compara ya pasada a UTC, como la guarda v2.
            $expected = fn (string $f) => $f === 'date_end_service' ? $this->json->localToUtc($v1->{$f}) : $v1->{$f};
            $same = $v2 !== null
                && collect($fields)->every(fn (string $f) => $this->normalize($expected($f)) === $this->normalize($v2->{$f}))
                && $paths === $v2Paths;

            $differences += $same ? 0 : 1;
        }

        $this->compare("Muestra de {$sample->count()} solicitudes, campo a campo", 0, $differences, 'diferencias');
    }

    private function sampleMeetings(int $size): void
    {
        $differences = 0;
        $sample = $this->legacy()->table('metting_documents')->inRandomOrder()->limit($size)->get();

        foreach ($sample as $v1) {
            /** @var \stdClass|null $v2 */
            $v2 = DB::table('meeting_documents')->find($v1->id);
            $signatures = $this->legacy()->table('assistant_metting_document')->where('metting_document_id', $v1->id)->count();

            $same = $v2 !== null
                && $v1->code === $v2->code
                && $v1->name === $v2->name
                && (int) $v1->status_id === (int) $v2->signature_status
                && $signatures === DB::table('meeting_signatures')->where('meeting_document_id', $v1->id)->count();

            $differences += $same ? 0 : 1;
        }

        $this->compare("Muestra de {$sample->count()} actas, campo a campo", 0, $differences, 'diferencias');
    }

    private function checkFiles(int $size): void
    {
        $missing = 0;
        $sample = DB::table('service_request_documents')->where('disk', '!=', 'url')->inRandomOrder()->limit($size)->get(['disk', 'path']);

        foreach ($sample as $document) {
            $missing += Storage::disk($document->disk)->exists($document->path) ? 0 : 1;
        }

        $this->compare("Archivos de una muestra de {$sample->count()} que no están en el disco", 0, $missing, 'faltantes');

        $missing = 0;
        $attachments = DB::table('support_ticket_attachments')->get(['disk', 'path']);
        foreach ($attachments as $attachment) {
            $missing += Storage::disk($attachment->disk)->exists($attachment->path) ? 0 : 1;
        }

        $this->compare("Adjuntos de soporte ({$attachments->count()}) que no están en el disco", 0, $missing, 'faltantes');
    }

    private function compare(string $check, int $v1, int $v2, string $unit = ''): void
    {
        $this->checks[] = ['check' => $check, 'v1' => trim("{$v1} {$unit}"), 'v2' => trim("{$v2} {$unit}"), 'ok' => $v1 === $v2];
    }

    private function normalize(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private function legacy(): ConnectionInterface
    {
        return DB::connection((string) config('legacy.connection'));
    }
}
