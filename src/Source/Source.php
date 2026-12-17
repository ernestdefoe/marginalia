<?php

namespace ErnestDefoe\Marginalia\Source;

use Flarum\User\User;

/**
 * Something a reader can highlight, annotate and bookmark.
 *
 * Posts are built in; Syllabus lessons are added when Syllabus is enabled, and
 * any other extension can add its own with the Marginalia\Extend\Source
 * extender. Marginalia never looks inside a source: it stores an anchor (a
 * quote and its context) and asks the source two questions.
 */
interface Source
{
    /**
     * The name stored with each highlight, e.g. 'post'. Lowercase letters,
     * digits and dashes; at most 40 characters.
     */
    public function name(): string;

    /**
     * May the actor highlight or bookmark this item right now? Called once,
     * when a highlight or bookmark is made.
     */
    public function canMark(User $actor, int $id): bool;

    /**
     * Titles and routes for many items at once: one or two queries for the
     * whole list, never one per item. Leave out the items the actor can no
     * longer open; Marginalia then shows the saved quote without a link.
     *
     * The route is a forum route name and its parameters, as
     * `app.route(name, params)` takes them.
     *
     * @param list<int> $ids
     * @return array<int, array{title: string, context: string|null, number?: int, route: array{name: string, params: array<string, string|int>}}>
     */
    public function labels(User $actor, array $ids): array;
}
