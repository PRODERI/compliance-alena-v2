<?php

namespace App\Services\Concepts;

use App\Models\ConceptVerification;
use App\Models\ServiceRequest;
use Illuminate\Support\Facades\DB;

/**
 * Códigos de verificación de los conceptos. Cada concepto emitido tiene uno; si el resultado de la solicitud cambia,
 * el anterior queda reemplazado. El código es aleatorio (no se deduce del de la solicitud) y sin caracteres que se
 * confundan al escribirlo (0/O, 1/I).
 */
class ConceptVerifications
{
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function current(ServiceRequest $request): ConceptVerification
    {
        return DB::transaction(function () use ($request) {
            $active = ConceptVerification::query()->where('service_request_id', $request->getKey())
                ->whereNull('replaced_at')->latest('id')->lockForUpdate()->first();

            if ($active && $active->result === (string) $request->result) {
                return $active;
            }

            $active?->update(['replaced_at' => now()]);

            $verification = new ConceptVerification(['code' => $this->newCode(), 'result' => (string) $request->result, 'issued_at' => now()]);
            $verification->serviceRequest()->associate($request)->save();

            return $verification;
        });
    }

    public function find(string $code): ?ConceptVerification
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9-]/', '', $code));

        return $code === '' ? null : ConceptVerification::query()->with('serviceRequest')->where('code', $code)->first();
    }

    /** "COMERCIALIZADORA EJEMPLO S.A.S." → "COM••• EJE••• S.A.S.": confirma de quién es sin exponer el nombre completo. */
    public static function maskName(string $name): string
    {
        return collect(preg_split('/\s+/', trim(mb_strtoupper($name))) ?: [])
            ->map(fn (string $word) => mb_strlen($word) <= 3 || str_contains($word, '.') ? $word : mb_substr($word, 0, 3).'•••')
            ->implode(' ');
    }

    /** Solo los últimos 3 dígitos del documento. */
    public static function maskIdentification(string $identification): string
    {
        $digits = trim($identification);

        return mb_strlen($digits) <= 3 ? '•••' : str_repeat('•', min(6, mb_strlen($digits) - 3)).mb_substr($digits, -3);
    }

    private function newCode(): string
    {
        do {
            $random = '';
            for ($i = 0; $i < 8; $i++) {
                $random .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $code = config('compliance.concept.verification_prefix').'-'.substr($random, 0, 4).'-'.substr($random, 4);
        } while (ConceptVerification::query()->where('code', $code)->exists());

        return $code;
    }
}
