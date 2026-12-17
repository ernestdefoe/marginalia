<?php

namespace ErnestDefoe\Marginalia\Api;

use ErnestDefoe\Marginalia\Model\Highlight;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The shared part of listing a reader's own highlights and bookmarks.
 */
class Listing
{
    /** How many of a reader's newest highlights a text search reads through. */
    public const SEARCH_WINDOW = 5000;

    /**
     * Rows belonging to the actor, and to nobody else — admins included.
     */
    public function own(Builder $query, User $actor, string $table): void
    {
        $query->where($table.'.user_id', (int) $actor->id);
    }

    /**
     * filter[source], filter[sourceId], filter[color], filter[kind] (notes)
     * and filter[q], the text search.
     *
     * @param array<string, mixed> $filters
     */
    public function filter(Builder $query, array $filters, User $actor, bool $withText): void
    {
        if (isset($filters['source']) && is_string($filters['source'])) {
            $query->where('source', $filters['source']);
        }

        if (isset($filters['sourceId'])) {
            $query->where('source_id', (int) $filters['sourceId']);
        }

        if (! $withText) {
            return;
        }

        if (isset($filters['color']) && is_string($filters['color'])) {
            $query->where('color', $filters['color']);
        }

        if (($filters['kind'] ?? null) === 'notes') {
            $query->whereNotNull('note')->where('note', '!=', '');
        }

        $q = isset($filters['q']) && is_string($filters['q']) ? trim($filters['q']) : '';

        if ($q !== '') {
            $query->whereKey($this->matching($actor, $q));
        }
    }

    /**
     * 🚨 The text search runs here, in PHP, over the reader's own rows only —
     * not as `LIKE '%…%'`. A leading-wildcard LIKE cannot use an index, is
     * case-sensitive on PostgreSQL and collation-dependent on MySQL, and gets
     * Persian, Arabic or accented text wrong in different ways on each. This
     * reads the reader's newest marks through the (user_id, …) index in
     * chunks and compares case-insensitively with mbstring, the same on
     * every database.
     *
     * @return list<int>
     */
    private function matching(User $actor, string $q): array
    {
        $needle = mb_strtolower($q);
        $ids = [];

        $seen = 0;

        Highlight::query()
            ->where('user_id', (int) $actor->id)
            ->select(['id', 'quoted', 'note'])
            ->chunkByIdDesc(500, function (Collection $rows) use ($needle, &$ids, &$seen) {
                foreach ($rows as $row) {
                    if (str_contains(mb_strtolower($row->quoted.' '.($row->note ?? '')), $needle)) {
                        $ids[] = (int) $row->id;
                    }
                }

                $seen += $rows->count();

                return $seen < self::SEARCH_WINDOW;
            });

        return $ids;
    }
}
