<?php

namespace ErnestDefoe\Marginalia;

use ErnestDefoe\Marginalia\Model\Bookmark;
use ErnestDefoe\Marginalia\Model\Highlight;
use ErnestDefoe\Marginalia\Source\Sources;
use Flarum\User\User;

/**
 * One reader's highlights, notes and bookmarks, as data: for the export
 * download and for the GDPR export. Read in chunks and labelled a chunk at a
 * time, so a long history costs a handful of queries, not one per row.
 */
class Export
{
    /**
     * At most this many of a reader's newest highlights, and as many
     * bookmarks, go into one download: the export is built inside a web
     * request, so it is bounded. A longer history says so in the file.
     */
    public const CAP = 10000;

    public function __construct(private Sources $sources)
    {
    }

    /**
     * @return array{highlights: list<array<string, mixed>>, bookmarks: list<array<string, mixed>>, truncated: bool}
     */
    public function rows(User $user): array
    {
        $highlights = [];
        $bookmarks = [];

        Highlight::query()->where('user_id', $user->id)->lazyByIdDesc(500)->take(self::CAP)->chunk(500)->each(function ($chunk) use ($user, &$highlights) {
            foreach ($this->sources->label($chunk->values()->all(), $user) as $h) {
                /** @var Highlight $h */
                $highlights[] = [
                    'source' => $h->source,
                    'source_id' => $h->source_id,
                    'where' => $h->marginaliaLabel ? $this->where($h->marginaliaLabel) : null,
                    'quote' => $h->quoted,
                    'note' => $h->note,
                    'color' => $h->color,
                    'public' => (bool) $h->is_public,
                    'created_at' => $h->created_at?->toIso8601String(),
                    'updated_at' => $h->updated_at?->toIso8601String(),
                ];
            }
        });

        Bookmark::query()->where('user_id', $user->id)->lazyByIdDesc(500)->take(self::CAP)->chunk(500)->each(function ($chunk) use ($user, &$bookmarks) {
            foreach ($this->sources->label($chunk->values()->all(), $user) as $b) {
                /** @var Bookmark $b */
                $bookmarks[] = [
                    'source' => $b->source,
                    'source_id' => $b->source_id,
                    'where' => $b->marginaliaLabel ? $this->where($b->marginaliaLabel) : null,
                    'created_at' => $b->created_at?->toIso8601String(),
                ];
            }
        });

        $truncated = count($highlights) >= self::CAP
            && Highlight::query()->where('user_id', $user->id)->count() > self::CAP;

        return ['highlights' => $highlights, 'bookmarks' => $bookmarks, 'truncated' => $truncated];
    }

    /**
     * The same, as a Markdown document: grouped by where each passage is,
     * quotes as block quotes, notes beneath them.
     *
     * @param array{highlights: list<array<string, mixed>>, bookmarks: list<array<string, mixed>>, truncated: bool} $rows
     */
    public function markdown(array $rows, string $title, string $bookmarksHeading, string $unavailable, string $truncated): string
    {
        $out = ['# '.$title, ''];

        if ($rows['truncated']) {
            $out[] = '*'.$truncated.'*';
            $out[] = '';
        }
        $groups = [];

        foreach ($rows['highlights'] as $row) {
            $key = $row['where']['title'] ?? $unavailable;
            $groups[$key][] = $row;
        }

        foreach ($groups as $heading => $items) {
            $context = $items[0]['where']['context'] ?? null;
            $out[] = '## '.$this->line((string) $heading).($context ? ' — '.$this->line((string) $context) : '');
            $out[] = '';

            foreach ($items as $item) {
                foreach (preg_split('/\R/u', (string) $item['quote']) ?: [] as $line) {
                    $out[] = '> '.$line;
                }

                if ($item['note']) {
                    $out[] = '';
                    $out[] = trim((string) $item['note']);
                }

                $out[] = '';
                $out[] = '*'.trim(($item['color'] ? $item['color'].' · ' : '').substr((string) $item['created_at'], 0, 10)).'*';
                $out[] = '';
            }
        }

        if ($rows['bookmarks']) {
            $out[] = '## '.$bookmarksHeading;
            $out[] = '';

            foreach ($rows['bookmarks'] as $row) {
                $out[] = '- '.$this->line((string) ($row['where']['title'] ?? $unavailable))
                    .(! empty($row['where']['context']) ? ' — '.$this->line((string) $row['where']['context']) : '');
            }

            $out[] = '';
        }

        return implode("\n", $out);
    }

    /** @param array<string, mixed> $label */
    private function where(array $label): array
    {
        return ['title' => $label['title'] ?? '', 'context' => $label['context'] ?? null];
    }

    /** A title on one line, with nothing that starts Markdown of its own. */
    private function line(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
