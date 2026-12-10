<?php

namespace App\AeoMonitor\Answers;

use RuntimeException;

/** An answers run that was not started, with the reason for the admin. */
final class AnswerRunRefused extends RuntimeException
{
}
