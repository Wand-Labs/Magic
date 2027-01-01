<?php

namespace App\Support;

use Illuminate\Database\PostgresConnection;

/** The database connection, with its reads of metas going through MetaCache and its writes told to it. */
class MetaCachedConnection extends PostgresConnection
{
    public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
    {
        // insert … returning runs as a select, and a with … can write too.
        if (! preg_match('/^\s*select\b/i', $query)) {
            $rows = parent::select($query, $bindings, $useReadPdo, $fetchUsing);
            $this->tell($query);

            return $rows;
        }
        if ($fetchUsing !== [] || $this->pretending()) {
            return parent::select($query, $bindings, $useReadPdo, $fetchUsing);
        }

        return MetaCache::rows($query, $this->prepareBindings($bindings), fn () => parent::select($query, $bindings, $useReadPdo));
    }

    public function statement($query, $bindings = [])
    {
        return tap(parent::statement($query, $bindings), fn () => $this->tell($query));
    }

    public function affectingStatement($query, $bindings = [])
    {
        return tap(parent::affectingStatement($query, $bindings), fn () => $this->tell($query));
    }

    public function unprepared($query)
    {
        return tap(parent::unprepared($query), fn () => $this->tell($query));
    }

    private function tell(string $sql): void
    {
        if (! $this->pretending()) {
            MetaCache::ran($sql);
        }
    }
}
