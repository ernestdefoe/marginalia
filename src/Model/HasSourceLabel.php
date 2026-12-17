<?php

namespace ErnestDefoe\Marginalia\Model;

/**
 * Where a highlight or bookmark lives, as a title and a route, worked out for
 * a whole page of rows at once by Source\Sources::label() and kept here until
 * the row is serialised. Not a column: it depends on who is asking.
 */
trait HasSourceLabel
{
    /** @var array{title: string, context: string|null, number?: int, route: array{name: string, params: array<string, string|int>}}|null */
    public ?array $marginaliaLabel = null;
}
