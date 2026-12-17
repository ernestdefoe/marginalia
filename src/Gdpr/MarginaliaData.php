<?php

namespace ErnestDefoe\Marginalia\Gdpr;

use ErnestDefoe\Marginalia\Model\Bookmark;
use ErnestDefoe\Marginalia\Model\Highlight;
use Flarum\Gdpr\Data\Type;

/**
 * A member's highlights, notes and bookmarks in their GDPR export, and gone
 * when their data is erased. Registered only while flarum/gdpr is enabled.
 *
 * The export is raw rows, not labelled: flarum/gdpr builds this class with
 * `new`, so nothing can be injected into it, and the stored quote already
 * says what was marked.
 */
class MarginaliaData extends Type
{
    public static function exportDescription(): string
    {
        return self::staticTranslator()->trans('ernestdefoe-marginalia.api.gdpr.export');
    }

    public static function anonymizeDescription(): string
    {
        return self::staticTranslator()->trans('ernestdefoe-marginalia.api.gdpr.anonymize');
    }

    public static function deleteDescription(): string
    {
        return self::staticTranslator()->trans('ernestdefoe-marginalia.api.gdpr.delete');
    }

    public function export(): ?array
    {
        $rows = [
            'highlights' => Highlight::query()->where('user_id', $this->user->id)
                ->get(['source', 'source_id', 'quoted', 'prefix', 'suffix', 'note', 'color', 'is_public', 'created_at', 'updated_at'])
                ->toArray(),
            'bookmarks' => Bookmark::query()->where('user_id', $this->user->id)
                ->get(['source', 'source_id', 'created_at'])
                ->toArray(),
        ];

        return [['marginalia/highlights.json' => $this->encodeForExport($rows)]];
    }

    /**
     * Anonymising keeps the account and its public contributions: a public
     * mark stays in the heat, without its note or colour. Everything private
     * (private marks, every note, bookmarks) goes.
     */
    public function anonymize(): void
    {
        Highlight::query()->where('user_id', $this->user->id)->where('is_public', false)->delete();
        Highlight::query()->where('user_id', $this->user->id)->update(['note' => null, 'color' => null]);
        Bookmark::query()->where('user_id', $this->user->id)->delete();
    }

    public function delete(): void
    {
        Highlight::query()->where('user_id', $this->user->id)->delete();
        Bookmark::query()->where('user_id', $this->user->id)->delete();
    }
}
