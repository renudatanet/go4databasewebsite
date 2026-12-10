<?php

namespace App\AeoMonitor\Fixes\Targets;

use App\AeoMonitor\Fixes\FixTarget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/** One column of one row, limited to the tables and columns fixes may touch. */
final class RecordTarget implements FixTarget
{
    /** The only places a fix may write. */
    public const ALLOWED = [
        'pages' => ['meta_tags', 'meta_description'],
        'blogs' => ['meta_tags', 'meta_description'],
    ];

    public function __construct(private string $table, private int $id, private string $columnName, private string $label)
    {
        if (!in_array($columnName, self::ALLOWED[$table] ?? [], true)) {
            throw new InvalidArgumentException("Fixes may not write {$table}.{$columnName}.");
        }
    }

    public static function fromKey(string $key, string $column, string $label): self
    {
        [$table, $id] = explode(':', $key, 2) + [null, null];

        return new self((string) $table, (int) $id, $column, $label);
    }

    public function type(): string
    {
        return 'record';
    }

    public function key(): string
    {
        return $this->table . ':' . $this->id;
    }

    public function column(): string
    {
        return $this->columnName;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function read(): ?string
    {
        $value = DB::table($this->table)->where('id', $this->id)->value($this->columnName);

        return $value === null ? null : (string) $value;
    }

    public function write(?string $value): void
    {
        $values = [$this->columnName => $value];
        if (Schema::hasColumn($this->table, 'updated_at')) {
            $values['updated_at'] = now();
        }
        DB::table($this->table)->where('id', $this->id)->update($values);
    }
}
