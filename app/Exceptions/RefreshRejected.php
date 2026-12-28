<?php

namespace App\Exceptions;

use RuntimeException;

/** El mensaje es un motivo estable para el log de seguridad; nunca se muestra al usuario. */
class RefreshRejected extends RuntimeException {}
