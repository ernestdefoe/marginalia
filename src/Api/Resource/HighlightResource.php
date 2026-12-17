<?php

namespace ErnestDefoe\Marginalia\Api\Resource;

use ErnestDefoe\Marginalia\Api\Listing;
use ErnestDefoe\Marginalia\Model\Bookmark;
use ErnestDefoe\Marginalia\Model\Highlight;
use ErnestDefoe\Marginalia\Source\Sources;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Tobyz\JsonApiServer\Context as BaseContext;
use Tobyz\JsonApiServer\Exception\BadRequestException;
use Tobyz\JsonApiServer\Pagination\Pagination;
use Tobyz\JsonApiServer\Schema\Field\Attribute;

/**
 * @extends AbstractDatabaseResource<Highlight>
 */
class HighlightResource extends AbstractDatabaseResource
{
    public function __construct(
        private Sources $sources,
        private Listing $listing,
        private SettingsRepositoryInterface $settings,
        private TranslatorInterface $translator
    ) {
    }

    public function type(): string
    {
        return 'marginalia-highlights';
    }

    public function model(): string
    {
        return Highlight::class;
    }

    public function scope(Builder $query, BaseContext $context): void
    {
        $query->whereVisibleTo($context->getActor());
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Create::make()
                ->authenticated()
                ->can('marginalia.highlight'),

            // Only the author edits a mark: its note, its colour and its
            // visibility. The anchor is a record of what was marked, not a
            // field.
            Endpoint\Update::make()
                ->authenticated()
                ->can('edit'),

            Endpoint\Delete::make()
                ->authenticated()
                ->can('delete'),

            $this->ownList(),
        ];
    }

    /**
     * 🚨 The reader's OWN marks and nobody else's: the "My highlights" page,
     * and a lesson's marks when it is opened. Post marks still travel with
     * their post (Api\PostResourceFields); this is never how a post stream
     * gets them.
     */
    private function ownList(): Endpoint\Index
    {
        return Endpoint\Index::make()
            ->authenticated()
            ->paginate(30, 200)
            ->query(function ($query, ?Pagination $pagination, Context $context, array $filters) {
                /** @var Builder<Highlight> $query */
                $this->listing->own($query, $context->getActor(), 'marginalia_highlights');
                $this->listing->filter($query, $filters, $context->getActor(), withText: true);
                // Newest first by id: marks made before 1.1 have no date.
                $query->orderByDesc('id');

                if ($pagination && method_exists($pagination, 'apply')) {
                    $pagination->apply($query);
                }

                return $context->withQuery($query);
            })
            ->after(fn (Context $context, iterable $models) => $this->sources->label($models, $context->getActor()))
            // Opening one lesson asks for its marks; whether the reader
            // bookmarked it rides along, so the page makes one request.
            ->meta([
                Attribute::make('marginaliaBookmarked')->get(fn (Context $context) => $this->bookmarked($context)),
            ]);
    }

    private function bookmarked(Context $context): ?bool
    {
        $filter = (array) $context->queryParam('filter', []);

        if (! isset($filter['source'], $filter['sourceId'])) {
            return null;
        }

        return Bookmark::query()
            ->where('user_id', $context->getActor()->id)
            ->where('source', (string) $filter['source'])
            ->where('source_id', (int) $filter['sourceId'])
            ->exists();
    }

    public function fields(): array
    {
        return [
            Schema\Boolean::make('isPublic')
                ->property('is_public')
                ->writable(),

            ...$this->ownerFields(),
            ...$this->sourceFields(),
            ...$this->anchorFields(),

            Schema\DateTime::make('createdAt')
                ->property('created_at'),

            Schema\Relationship\ToOne::make('user')
                ->type('users')
                ->includable(),

            Schema\Relationship\ToOne::make('post')
                ->type('posts')
                ->nullable()
                ->writableOnCreate(),
        ];
    }

    /**
     * 🚨 Readable by its author and by nobody else, whether or not the MARK
     * is public. Publishing a mark says where somebody looked; it never
     * publishes what they wrote about it, or how they colour-coded it.
     */
    private function ownerFields(): array
    {
        $owner = fn (Highlight $h, Context $context) => $context->getActor()->id === $h->user_id;

        return [
            Schema\Str::make('note')
                ->nullable()
                ->writable()
                ->visible($owner)
                ->maxLength(2000),

            Schema\Str::make('color')
                ->nullable()
                ->writable()
                ->visible($owner)
                ->in(Highlight::COLORS),

            Schema\DateTime::make('updatedAt')
                ->property('updated_at')
                ->visible($owner),

            // Title and route of where the mark is, for the reader's own list.
            Schema\Arr::make('sourceLabel')
                ->visible(fn (Highlight $h, Context $context) => $h->marginaliaLabel !== null && $owner($h, $context))
                ->get(fn (Highlight $h) => $h->marginaliaLabel),
        ];
    }

    /** What the mark is on: set once, when it is made. */
    private function sourceFields(): array
    {
        return [
            Schema\Str::make('source')
                ->writableOnCreate()
                ->default('post')
                ->in($this->sources->names())
                ->maxLength(40),

            Schema\Integer::make('sourceId')
                ->property('source_id')
                ->nullable()
                ->writableOnCreate()
                ->min(1),
        ];
    }

    /**
     * Where the passage was and enough of it to find it again: set once, when
     * the mark is made, and never edited.
     */
    private function anchorFields(): array
    {
        return [
            Schema\Integer::make('start')
                ->writableOnCreate()
                ->min(0)
                ->default(0),

            Schema\Integer::make('length')
                ->writableOnCreate()
                ->min(0)
                ->default(0),

            Schema\Str::make('quoted')
                ->writableOnCreate()
                ->required()
                ->maxLength(2000),

            Schema\Str::make('prefix')
                ->nullable()
                ->writableOnCreate()
                ->maxLength(100),

            Schema\Str::make('suffix')
                ->nullable()
                ->writableOnCreate()
                ->maxLength(100),
        ];
    }

    /**
     * 🚨 The parameter is the json-api-server Context, not Flarum's.
     * AbstractResource declares it that way, and PHP rejects the narrower
     * hint outright — a fatal at class-load time, which on boot means the
     * whole forum 500s rather than just this extension misbehaving. The
     * object passed in IS Flarum's Context, so its helpers still work.
     */
    public function creating(object $model, BaseContext $context): ?object
    {
        /** @var Highlight $model */
        $actor = $context->getActor();
        $body = $context->body();
        $name = (string) ($model->source ?: 'post');
        $source = $this->sources->get($name);

        // A post can be named by the relationship (as every client before
        // 1.1 does) or by sourceId.
        $id = (int) ($name === 'post'
            ? (Arr::get($body, 'data.relationships.post.data.id') ?? $model->source_id)
            : $model->source_id);

        // 🚨 The item has to be checked here, not trusted from the payload.
        // Without this a member could anchor a highlight to a post in a tag
        // they cannot read, or to a locked lesson, and read its text back out
        // of their own highlight.
        if (! $source || ! $id || ! $source->canMark($actor, $id)) {
            throw new BadRequestException($name === 'post' ? 'post' : 'sourceId');
        }

        // A client that does not say (every client before 1.1) gets what the
        // forum allows: public on a post while public marks are on, else not.
        if (! Arr::has($body, 'data.attributes.isPublic')) {
            $model->is_public = $name === 'post' && $this->publicAllowed();
        }

        $model->user_id = $actor->id;
        $model->source = $name;
        $model->source_id = $id;
        $model->post_id = $name === 'post' ? $id : null;

        return $model;
    }

    /**
     * Public marks exist on posts only, and only while the forum allows them.
     */
    public function saving(object $model, BaseContext $context): ?object
    {
        /** @var Highlight $model */
        if ($model->is_public && ($model->isDirty('is_public') || ! $model->exists)) {
            if ($model->source !== 'post' || ! $this->publicAllowed()) {
                throw new ValidationException(['isPublic' => $this->translator->trans('ernestdefoe-marginalia.api.public_off')]);
            }
        }

        return $model;
    }

    private function publicAllowed(): bool
    {
        // The default (on) is registered in extend.php.
        return (bool) $this->settings->get('ernestdefoe-marginalia.public_marks');
    }
}
