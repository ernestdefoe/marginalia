<?php

namespace ErnestDefoe\Marginalia\Source;

use ErnestDefoe\Marginalia\Model\Bookmark;
use ErnestDefoe\Marginalia\Model\Highlight;
use Flarum\User\User;
use Illuminate\Support\Collection;

/**
 * Every registered source, by name.
 */
class Sources
{
    /** @var array<string, Source> */
    private array $sources = [];

    /**
     * @param iterable<Source> $sources
     */
    public function __construct(iterable $sources)
    {
        foreach ($sources as $source) {
            $this->sources[$source->name()] = $source;
        }
    }

    public function get(string $name): ?Source
    {
        return $this->sources[$name] ?? null;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->sources);
    }

    /**
     * Label a page of highlights or bookmarks: one labels() call per source
     * present, so a page of fifty rows costs the same as a page of one.
     *
     * @param iterable<Highlight|Bookmark> $rows
     * @return iterable<Highlight|Bookmark>
     */
    public function label(iterable $rows, User $actor): iterable
    {
        $bySource = Collection::make($rows)->groupBy('source');

        foreach ($bySource as $name => $group) {
            $source = $this->get((string) $name);
            $labels = $source ? $source->labels($actor, $group->pluck('source_id')->filter()->unique()->values()->all()) : [];

            foreach ($group as $row) {
                $row->marginaliaLabel = $labels[(int) $row->source_id] ?? null;
            }
        }

        return $rows;
    }
}
