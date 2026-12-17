<?php

namespace ErnestDefoe\Marginalia\Source;

use Flarum\Discussion\Discussion;
use Flarum\Http\SlugManager;
use Flarum\Post\Post;
use Flarum\User\User;

/**
 * Forum posts: the source Marginalia started with.
 */
class PostSource implements Source
{
    public function __construct(private SlugManager $slugs)
    {
    }

    public function name(): string
    {
        return 'post';
    }

    public function canMark(User $actor, int $id): bool
    {
        return Post::query()->whereVisibleTo($actor)->where('type', 'comment')->whereKey($id)->exists();
    }

    public function labels(User $actor, array $ids): array
    {
        if (! $ids) {
            return [];
        }

        $slugger = $this->slugs->forResource(Discussion::class);
        $labels = [];

        $posts = Post::query()
            ->whereVisibleTo($actor)
            ->whereKey($ids)
            ->with('discussion')
            ->get(['id', 'discussion_id', 'number']);

        foreach ($posts as $post) {
            $discussion = $post->discussion;

            if (! $discussion) {
                continue;
            }

            $labels[$post->id] = [
                'title' => (string) $discussion->title,
                'context' => null,
                'number' => (int) $post->number,
                'route' => [
                    'name' => 'discussion.near',
                    'params' => ['id' => $slugger->toSlug($discussion), 'near' => (int) $post->number],
                ],
            ];
        }

        return $labels;
    }
}
