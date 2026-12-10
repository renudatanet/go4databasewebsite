<?php

namespace App\AeoMonitor\Answers;

use RuntimeException;

/** An assistant's API refused or failed; the message says why, without the key. */
final class EngineException extends RuntimeException
{
}
