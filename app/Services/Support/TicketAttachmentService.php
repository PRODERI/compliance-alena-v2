<?php

namespace App\Services\Support;

use App\Models\Support\Attachment;
use App\Models\Support\Message;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Valida y guarda los adjuntos de un ticket en el disco privado.
 * El tipo se decide por el contenido real del archivo, nunca por lo que declara el cliente.
 */
class TicketAttachmentService
{
    private const OOXML_WORD = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private const OOXML_EXCEL = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const OOXML_POWERPOINT = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

    /** Extensión => MIME reales aceptados. Se excluye a propósito application/octet-stream. */
    public const ALLOWED = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => [self::OOXML_WORD, 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2'],
        'xlsx' => [self::OOXML_EXCEL, 'application/zip'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage', 'application/CDFV2'],
        'pptx' => [self::OOXML_POWERPOINT, 'application/zip'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
        // Grabaciones de pantalla (MediaRecorder). Solo video: audio/webm no se acepta.
        'webm' => ['video/webm'],
        'mp4' => ['video/mp4'],
        // Videos de la cámara del iPhone.
        'mov' => ['video/quicktime'],
    ];

    /** Extensiones ejecutables o interpretables que se rechazan en cualquier segmento del nombre. */
    private const DANGEROUS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps', 'inc',
        'exe', 'dll', 'com', 'msi', 'scr', 'sh', 'bash', 'bat', 'cmd', 'ps1', 'vbs', 'vbe',
        'js', 'mjs', 'jse', 'wsf', 'jar', 'cgi', 'pl', 'py', 'rb', 'asp', 'aspx', 'jsp',
        'html', 'htm', 'xhtml', 'shtml', 'svg', 'htaccess', 'lnk', 'hta',
    ];

    /**
     * @param  array<int, mixed>  $files
     * @return Collection<int, Attachment>
     */
    public function store(Ticket $ticket, ?Message $message, User $actor, array $files): Collection
    {
        if ($message && (int) $message->ticket_id !== (int) $ticket->getKey()) {
            throw new \DomainException('El mensaje no pertenece a este ticket.');
        }

        $files = array_values($files);
        $max = (int) Setting::get('attachments_max_files');
        if (count($files) > $max) {
            throw new \DomainException("Solo puedes adjuntar hasta {$max} archivos a la vez.");
        }

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                throw new \DomainException('Uno de los adjuntos no es un archivo válido.');
            }
            if ($error = $this->check($file)) {
                throw new \DomainException($error);
            }
        }

        $disk = Storage::disk(self::disk());
        $paths = [];
        /** @var Collection<int, Attachment> $created */
        $created = new Collection;

        try {
            foreach ($files as $file) {
                $extension = $this->extension($file);
                $mime = $this->detectMime($file);
                $name = Str::random(40).'.'.$extension;

                $path = $disk->putFileAs("support/tickets/{$ticket->getKey()}", $file, $name);
                if (! $path) {
                    throw new \DomainException('No se pudo guardar uno de los archivos. Inténtalo de nuevo.');
                }
                $paths[] = $path;

                $created->push(Attachment::create([
                    'ticket_id' => $ticket->getKey(),
                    'message_id' => $message?->getKey(),
                    'uploaded_by' => $actor->getKey(),
                    'disk' => self::disk(),
                    'path' => $path,
                    'original_name' => $this->sanitizeName($file->getClientOriginalName(), $extension),
                    'mime' => $mime,
                    'size' => (int) $file->getSize(),
                ]));
            }
        } catch (Throwable $e) {
            $disk->delete($paths);
            if ($created->isNotEmpty()) {
                Attachment::whereKey($created->pluck('id')->all())->delete();
            }

            throw $e;
        }

        return $created;
    }

    /** @param  Collection<int, Attachment>  $attachments */
    public function discard(Collection $attachments): void
    {
        foreach ($attachments as $attachment) {
            try {
                Storage::disk($attachment->disk ?: self::disk())->delete($attachment->path);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(string $attribute = 'files'): array
    {
        $service = new self;

        return [
            $attribute => ['array', 'max:'.(int) Setting::get('attachments_max_files')],
            "{$attribute}.*" => [
                'file',
                'max:'.(int) Setting::get('attachments_max_kb'),
                'extensions:'.implode(',', array_keys(self::ALLOWED)),
                function (string $attr, mixed $value, \Closure $fail) use ($service) {
                    if ($value instanceof UploadedFile && ($error = $service->check($value))) {
                        $fail($error);
                    }
                },
            ],
        ];
    }

    /** Mensaje de error del archivo, o null si es aceptable. */
    public function check(UploadedFile $file): ?string
    {
        $name = $this->sanitizeName($file->getClientOriginalName(), '');
        $path = $file->getRealPath();

        if (! $file->isValid() || ! $path || ! is_readable($path)) {
            return "No se pudo leer el archivo «{$name}». Inténtalo de nuevo.";
        }

        $size = (int) $file->getSize();
        if ($size <= 0) {
            return "El archivo «{$name}» está vacío.";
        }

        $maxKb = (int) Setting::get('attachments_max_kb');
        if ($size > $maxKb * 1024) {
            return "El archivo «{$name}» supera el tamaño máximo de {$maxKb} KB.";
        }

        $segments = explode('.', mb_strtolower($this->baseName($file->getClientOriginalName())));
        $extension = count($segments) > 1 ? end($segments) : '';

        foreach (array_slice($segments, 1) as $segment) {
            if (in_array($segment, self::DANGEROUS, true)) {
                return "El archivo «{$name}» tiene una extensión no permitida (.{$segment}).";
            }
        }

        if (! isset(self::ALLOWED[$extension])) {
            return "El archivo «{$name}» no es de un tipo permitido. Usa: ".implode(', ', array_keys(self::ALLOWED)).'.';
        }

        $mime = strtolower($this->detectMime($file));
        $accepted = array_map('strtolower', self::ALLOWED[$extension]);
        if (! in_array($mime, $accepted, true)) {
            return "El contenido del archivo «{$name}» no corresponde a su extensión .{$extension}.";
        }

        if (in_array($extension, ['docx', 'xlsx', 'pptx'], true) && ! $this->isOoxmlPackage((string) $file->getRealPath())) {
            return "El contenido del archivo «{$name}» no corresponde a su extensión .{$extension}.";
        }

        return null;
    }

    /** Un OOXML real es un ZIP que incluye [Content_Types].xml (evita colar un ZIP cualquiera como .docx). */
    private function isOoxmlPackage(string $path): bool
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }
        $ok = $zip->locateName('[Content_Types].xml') !== false;
        $zip->close();

        return $ok;
    }

    private function extension(UploadedFile $file): string
    {
        return strtolower(pathinfo($this->baseName($file->getClientOriginalName()), PATHINFO_EXTENSION));
    }

    private function detectMime(UploadedFile $file): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        return (string) ($finfo->file($file->getRealPath()) ?: '');
    }

    private function baseName(string $name): string
    {
        return basename(str_replace('\\', '/', $name));
    }

    private function sanitizeName(string $name, string $extension): string
    {
        $name = mb_scrub($this->baseName($name));
        $name = (string) preg_replace('/[\x00-\x1F\x7F]|["\'`]/u', '', $name);
        $name = trim($name);
        $name = mb_substr($name, 0, 255);

        if ($name === '' || $name === '.' || $name === '..') {
            return $extension !== '' ? "archivo.{$extension}" : 'archivo';
        }

        return $name;
    }

    /** Disco de los adjuntos (config/support.php). */
    public static function disk(): string
    {
        return (string) config('support.attachments_disk');
    }
}
