<?php

namespace App\Services\Assistant;

use Generator;
use Psr\Http\Message\StreamInterface;

/** Lee una respuesta en server-sent events y entrega el JSON de cada línea "data:" a medida que llega. */
trait ReadsServerSentEvents
{
    /** @return Generator<int, array<string, mixed>> */
    private function events(StreamInterface $body): Generator
    {
        $buffer = '';

        while (! $body->eof()) {
            $buffer .= $body->read(1024);

            while (($newline = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $newline));
                $buffer = substr($buffer, $newline + 1);

                if (str_starts_with($line, 'data:') && ($event = json_decode(trim(substr($line, 5)), true)) && is_array($event)) {
                    yield $event;
                }
            }
        }

        $line = trim($buffer);
        if (str_starts_with($line, 'data:') && ($event = json_decode(trim(substr($line, 5)), true)) && is_array($event)) {
            yield $event;
        }
    }
}
