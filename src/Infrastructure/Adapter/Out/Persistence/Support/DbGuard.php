<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use LogicException;

class DbGuard
{
    public function __construct(private ?string $connectionName = null) {}

    public function connection(): Connection
    {
        return DB::connection($this->connectionName);
    }

    public function requireTransaction(): void
    {
        if ($this->connection()->transactionLevel() < 1) {
            throw new LogicException('Approval write requires an active transaction');
        }
    }

    public function connectionName(): ?string
    {
        return $this->connectionName;
    }
}
