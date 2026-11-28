<?php

namespace App\Services\Assistant;

use RuntimeException;

/** El asistente no pudo responder: falta la clave, el proveedor falló o se pasó el límite. */
class AssistantUnavailable extends RuntimeException {}
