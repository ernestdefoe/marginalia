<?php

/*
 * Marginalia — highlight a passage in a post or a lesson, privately or
 * publicly, with a colour and a note; bookmark posts and lessons.
 */

use ErnestDefoe\Marginalia\Access\BookmarkPolicy;
use ErnestDefoe\Marginalia\Access\HighlightPolicy;
use ErnestDefoe\Marginalia\Api\Controller\ExportController;
use ErnestDefoe\Marginalia\Api\ForumResourceFields;
use ErnestDefoe\Marginalia\Api\PostResourceFields;
use ErnestDefoe\Marginalia\Api\Resource\BookmarkResource;
use ErnestDefoe\Marginalia\Api\Resource\HighlightResource;
use ErnestDefoe\Marginalia\Extend\Source;
use ErnestDefoe\Marginalia\Gdpr\MarginaliaData;
use ErnestDefoe\Marginalia\Listener\ForgetLessons;
use ErnestDefoe\Marginalia\MarginaliaServiceProvider;
use ErnestDefoe\Marginalia\Model\Bookmark;
use ErnestDefoe\Marginalia\Model\Highlight;
use ErnestDefoe\Marginalia\Source\LessonSource;
use ErnestDefoe\Marginalia\Source\PostSource;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource;
use Flarum\Extend;
use Flarum\Gdpr\Extend\UserData;
use Flarum\Post\Post;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        // 🚨 Not optional: the highlights page is a chunk in here, and
        // undeclared chunks 404.
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/less/forum.less')
        ->route('/u/{username}/highlights', 'user.marginalia'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\ServiceProvider())
        ->register(MarginaliaServiceProvider::class),

    (new Source())->add(PostSource::class),

    // 🚨 Inside Conditional: LessonSource names Syllabus's classes, which do
    // not exist on a forum without it.
    (new Extend\Conditional())
        ->whenExtensionEnabled('ernestdefoe-syllabus', fn () => [
            (new Source())->add(LessonSource::class),
            // String event names: Syllabus's model classes are only named
            // inside this closure, which runs only while Syllabus is on.
            (new Extend\Event())
                ->listen('eloquent.deleted: ErnestDefoe\\Syllabus\\Lesson', [ForgetLessons::class, 'lesson'])
                ->listen('eloquent.deleting: ErnestDefoe\\Syllabus\\Course', [ForgetLessons::class, 'course']),
        ])
        ->whenExtensionEnabled('flarum-gdpr', fn () => [
            (new UserData())->addType(MarginaliaData::class),
        ]),

    (new Extend\Settings())
        ->default('ernestdefoe-marginalia.public_marks', true)
        ->serializeToForum('marginaliaPublicMarks', 'ernestdefoe-marginalia.public_marks', 'boolval'),

    (new Extend\Model(Post::class))
        ->hasMany('marginaliaHighlights', Highlight::class, 'post_id')
        ->hasMany('marginaliaBookmarks', Bookmark::class, 'post_id'),

    new Extend\ApiResource(HighlightResource::class),
    new Extend\ApiResource(BookmarkResource::class),

    // A file download (Markdown or JSON attachment), which has no JSON:API
    // shape; it lists the signed-in reader's own rows and takes no user id,
    // so nobody can export anybody else's highlights (see README, Export).
    (new Extend\Routes('api'))
        ->get('/marginalia/export', 'marginalia.export', ExportController::class),

    // 🚨 Default-included only where the post's BODY is rendered. The
    // discussion list never draws a post body, so including marks there would
    // serialise them for two posts per row to paint nothing.
    (new Extend\ApiResource(Resource\PostResource::class))
        ->fields(PostResourceFields::class)
        ->endpoint(
            // Not Create: a new post has no marks or bookmarks to carry.
            [Endpoint\Index::class, Endpoint\Show::class, Endpoint\Update::class],
            fn (Endpoint\Index|Endpoint\Show|Endpoint\Update $endpoint) => $endpoint
                ->addDefaultInclude(['marginaliaHighlights', 'marginaliaBookmarks'])
                // 🚨 The include alone does NOT batch this. The highlights
                // field has a custom getter (the privacy filter), which hides
                // the relation from Flarum's include compiler, so every post
                // lazy loaded its own marks: one query per post in the stream.
                // Named here, it is one query per page. Bookmarks are loaded
                // for members only: a guest has none, so a guest's page asks
                // for none.
                ->eagerLoad(fn (array $included, Context $context) => $context->getActor()->isGuest()
                    ? ['marginaliaHighlights']
                    : ['marginaliaHighlights', 'marginaliaBookmarks'])
        ),

    // Anywhere a client asks for marks on posts nested under a discussion
    // (`include=firstPost.marginaliaHighlights`, and so on), batch them too:
    // the same custom getter would otherwise lazy load once per row.
    (new Extend\ApiResource(Resource\DiscussionResource::class))
        ->endpoint(
            [Endpoint\Index::class, Endpoint\Show::class],
            fn (Endpoint\Endpoint $endpoint) => $endpoint->eagerLoad(
                fn (array $included) => array_values(array_filter(
                    $included,
                    fn ($path) => is_string($path) && str_ends_with($path, '.marginaliaHighlights')
                ))
            )
        ),

    (new Extend\ApiResource(Resource\ForumResource::class))
        ->fields(ForumResourceFields::class),

    (new Extend\Policy())
        ->modelPolicy(Highlight::class, HighlightPolicy::class)
        ->modelPolicy(Bookmark::class, BookmarkPolicy::class),
];
