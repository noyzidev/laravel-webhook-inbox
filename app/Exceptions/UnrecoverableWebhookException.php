<?php

namespace App\Exceptions;

use RuntimeException;

/** Thrown for permanent failures: unknown event type, malformed payload, and so on. */
class UnrecoverableWebhookException extends RuntimeException {}
