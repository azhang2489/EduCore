<?php

namespace App\Exceptions;

use RuntimeException;

/** Error de regla de negocio al matricular: el mensaje se puede mostrar al usuario. */
class EnrollmentException extends RuntimeException {}
