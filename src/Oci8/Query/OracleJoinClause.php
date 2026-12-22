<?php

namespace Yajra\Oci8\Query;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;

class OracleJoinClause extends JoinClause
{
    public function __construct(Builder $parentQuery, $type, $table)
    {
        parent::__construct($parentQuery, $type, $table);

        $this->operators[] = '#';
    }

    protected function newJoinClause(Builder $parentQuery, $type, $table): self
    {
        // Grouped conditions recreate the parent using the query builder's constructor.
        return new self($this->newParentQuery(), $type, $table);
    }
}
