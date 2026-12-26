<?php

declare(strict_types=1);

namespace MossytrunkInvariants\Overlap;

final class Database
{
    private const array IGNORED = ['doctrine_migration_versions', 'sessions'];

    /** @var list<string> */
    private array $tables;

    /** @var array<string, true> */
    private array $known = [];

    private string $reset = '';

    private readonly \PDOStatement $everyRow;

    private readonly \PDO $pdo;

    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(array $parameters)
    {
        $this->pdo = new \PDO("pgsql:host={$parameters['host']};dbname={$parameters['dbname']}", $parameters['user'], $parameters['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo = $this->pdo;
        $this->tables = array_values(array_diff($pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY 1")->fetchAll(\PDO::FETCH_COLUMN), self::IGNORED));
        $this->everyRow = $pdo->prepare(implode(' UNION ALL ', array_map(static fn (string $table): string => "SELECT '{$table} ' || to_jsonb(t)::text FROM public.\"{$table}\" t", $this->tables)));
    }

    public function remember(): void
    {
        $this->pdo->exec('DROP SCHEMA IF EXISTS remembered CASCADE; CREATE SCHEMA remembered');
        $delete = $insert = '';
        foreach ($this->tables as $table) {
            $this->pdo->exec("CREATE TABLE remembered.\"{$table}\" AS SELECT * FROM public.\"{$table}\"");
            $delete .= "DELETE FROM public.\"{$table}\";";
            if ($this->pdo->query("SELECT count(*) FROM public.\"{$table}\"")->fetchColumn() > 0) {
                $insert .= "INSERT INTO public.\"{$table}\" SELECT * FROM remembered.\"{$table}\";";
            }
        }
        $this->reset = "BEGIN; SET LOCAL session_replication_role = replica; {$delete}{$insert} COMMIT;";
        foreach ($this->rows() as $row) {
            preg_match_all(self::volatile(), $row, $found);
            $this->known += array_fill_keys($found[0], true);
        }
    }

    public function reset(): void
    {
        $this->pdo->exec($this->reset);
    }

    /**
     * @return list<string>
     */
    public function contents(): array
    {
        $rows = array_map(fn (string $row): string => (string) preg_replace_callback(self::volatile(), fn (array $match): string => isset($this->known[$match[0]]) ? $match[0] : '(new)', $row), $this->rows());
        sort($rows);

        return $rows;
    }

    /**
     * @return list<string>
     */
    public function rows(): array
    {
        $this->everyRow->execute();

        return $this->everyRow->fetchAll(\PDO::FETCH_COLUMN);
    }

    /**
     * @param list<string> $expected
     * @param list<string> $got
     *
     * @return list<string>
     */
    public static function differences(array $expected, array $got): array
    {
        $missing = self::byId($expected, $got);
        $added = self::byId($got, $expected);
        $lines = [];
        foreach (array_intersect_key($missing, $added) as $key => [$table, $row]) {
            foreach (array_diff_assoc(array_map(json_encode(...), $added[$key][1]), array_map(json_encode(...), $row)) as $column => $value) {
                $lines[] = "  {$table}.{$column}: ".json_encode($row[$column])." expected, {$value} got";
            }
        }
        foreach (['missing' => array_diff_key($missing, $added), 'extra' => array_diff_key($added, $missing)] as $word => $rows) {
            foreach ($rows as [$table, $row]) {
                $lines[] = "  {$table}: {$word} row ".json_encode(array_filter($row, static fn (mixed $value): bool => \is_int($value) || \in_array($value, ['return', 'purchase', 'supplier_order', 'correction'], true)));
            }
        }

        return $lines;
    }

    /**
     * @param list<string> $rows
     * @param list<string> $others
     *
     * @return array<string, array{string, array<string, mixed>}>
     */
    private static function byId(array $rows, array $others): array
    {
        $left = array_count_values($others);
        $byId = [];
        foreach ($rows as $index => $text) {
            if (($left[$text] ?? 0) > 0) {
                --$left[$text];
                continue;
            }
            [$table, $json] = explode(' ', $text, 2);
            $row = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
            $id = $row['id'] ?? '(new)';
            $byId['(new)' === $id ? "{$table} new {$index}" : "{$table} {$id}"] = [$table, $row];
        }

        return $byId;
    }

    private static function volatile(): string
    {
        return '/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}|\d{4}-\d\d-\d\dT[\d:.+]+|CM[DF]-\d{8}-[A-Z0-9]{6}/';
    }
}
