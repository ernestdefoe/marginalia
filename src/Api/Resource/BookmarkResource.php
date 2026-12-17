<?php

namespace ErnestDefoe\Marginalia\Api\Resource;

use Carbon\Carbon;
use ErnestDefoe\Marginalia\Api\Listing;
use ErnestDefoe\Marginalia\Model\Bookmark;
use ErnestDefoe\Marginalia\Source\Sources;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Tobyz\JsonApiServer\Context as BaseContext;
use Tobyz\JsonApiServer\Exception\BadRequestException;
use Tobyz\JsonApiServer\Pagination\Pagination;

/**
 * A reader's bookmarks. 🚨 Every query is the actor's own rows: the scope
 * below is the only way in, so a bookmark is never serialised to anyone but
 * the person who made it, whichever endpoint or include asks.
 *
 * @extends AbstractDatabaseResource<Bookmark>
 */
class BookmarkResource extends AbstractDatabaseResource
{
    public function __construct(private Sources $sources, private Listing $listing)
    {
    }

    public function type(): string
    {
        return 'marginalia-bookmarks';
    }

    public function model(): string
    {
        return Bookmark::class;
    }

    public function scope(Builder $query, BaseContext $context): void
    {
        $this->listing->own($query, $context->getActor(), 'marginalia_bookmarks');
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Create::make()
                ->authenticated()
                ->can('marginalia.highlight'),

            Endpoint\Delete::make()
                ->authenticated()
                ->can('delete'),

            Endpoint\Index::make()
                ->authenticated()
                ->paginate(30, 200)
                ->query(function ($query, ?Pagination $pagination, Context $context, array $filters) {
                    /** @var Builder<Bookmark> $query */
                    $this->listing->filter($query, $filters, $context->getActor(), withText: false);
                    $query->orderByDesc('id');

                    if ($pagination && method_exists($pagination, 'apply')) {
                        $pagination->apply($query);
                    }

                    return $context->withQuery($query);
                })
                ->after(fn (Context $context, iterable $models) => $this->sources->label($models, $context->getActor())),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('source')
                ->writableOnCreate()
                ->default('post')
                ->in($this->sources->names())
                ->maxLength(40),

            Schema\Integer::make('sourceId')
                ->property('source_id')
                ->writableOnCreate()
                ->required()
                ->min(1),

            Schema\Arr::make('sourceLabel')
                ->visible(fn (Bookmark $b) => $b->marginaliaLabel !== null)
                ->get(fn (Bookmark $b) => $b->marginaliaLabel),

            Schema\DateTime::make('createdAt')
                ->property('created_at'),
        ];
    }

    public function creating(object $model, BaseContext $context): ?object
    {
        /** @var Bookmark $model */
        $actor = $context->getActor();
        $name = (string) ($model->source ?: 'post');
        $source = $this->sources->get($name);

        if (! $source || ! $model->source_id || ! $source->canMark($actor, $model->source_id)) {
            throw new BadRequestException('sourceId');
        }

        // Bookmarking twice is not an error: hand back the one that exists.
        $existing = Bookmark::query()
            ->where('user_id', $actor->id)
            ->where('source', $name)
            ->where('source_id', $model->source_id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $model->user_id = $actor->id;
        $model->source = $name;
        $model->post_id = $name === 'post' ? $model->source_id : null;
        $model->created_at = Carbon::now();

        return $model;
    }

    /**
     * Two taps that cross on the wire both pass the check in creating(); the
     * second one meets the unique index. Not an error: it gets the row the
     * first one made.
     */
    public function create(object $model, BaseContext $context): object
    {
        /** @var Bookmark $model */
        try {
            return parent::create($model, $context);
        } catch (UniqueConstraintViolationException) {
            return Bookmark::query()
                ->where('user_id', $model->user_id)
                ->where('source', $model->source)
                ->where('source_id', $model->source_id)
                ->firstOrFail();
        }
    }
}
