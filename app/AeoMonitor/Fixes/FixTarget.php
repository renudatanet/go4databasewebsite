<?php

namespace App\AeoMonitor\Fixes;

/**
 * One database text a fix may change: a static option or one column of one
 * row. It can only read and write that one value; nothing else is reachable.
 */
interface FixTarget
{
    /** "option" or "record"; stored with the fix for undo. */
    public function type(): string;

    /** The option name, or "table:id". */
    public function key(): string;

    /** The option name again, or the column. */
    public function column(): string;

    /** Where it is, in words, e.g. "About page — meta title (Page Settings)". */
    public function label(): string;

    public function read(): ?string;

    /** null puts back an empty (NULL) field exactly, for undo. */
    public function write(?string $value): void;
}
