<?php

namespace App\AeoMonitor\Fixes;

use RuntimeException;

/** A fix or undo that was refused, with a message fit for the admin. */
final class FixException extends RuntimeException
{
}
