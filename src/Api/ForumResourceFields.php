<?php

namespace ErnestDefoe\Marginalia\Api;

use ErnestDefoe\Marginalia\Source\Sources;
use Flarum\Api\Context;
use Flarum\Api\Schema;

/**
 * The frontend has to know whether this reader may mark anything at all, or
 * the toolbar appears for guests and then fails on save.
 */
class ForumResourceFields
{
    public function __construct(private Sources $sources)
    {
    }

    public function __invoke(): array
    {
        return [
            // For the source filter on the highlights page: 'post', plus
            // 'syllabus-lesson' while Syllabus is on, plus any other source.
            Schema\Arr::make('marginaliaSources')
                ->visible(fn ($forum, Context $context) => ! $context->getActor()->isGuest())
                ->get(fn () => $this->sources->names()),

            Schema\Boolean::make('canMarginaliaHighlight')
                ->get(fn ($forum, Context $context) => $context->getActor()->hasPermission('marginalia.highlight')),
        ];
    }
}
