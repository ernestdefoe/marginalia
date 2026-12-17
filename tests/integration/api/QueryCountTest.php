<?php

declare(strict_types=1);

namespace ErnestDefoe\Marginalia\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\FlarumDevKit\AssertsQueryCount;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * A page costs the same number of queries for 1 row or 20: the post stream
 * with marks and bookmarks on every post, and the reader's own lists with a
 * label (discussion title) for every row.
 */
class QueryCountTest extends TestCase
{
    use AssertsQueryCount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-marginalia');
    }

    /** $count posts, each in its own discussion, each marked and bookmarked by the admin and a stranger. */
    private function seed(int $count, int $existing): void
    {
        $db = $this->database();

        if ($existing === 0) {
            $db->table('users')->insert(['id' => 50, 'username' => 'stranger', 'email' => 'stranger@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()]);
            $db->table('discussions')->insert(['id' => 1, 'title' => 'Stream', 'slug' => 'stream', 'created_at' => Carbon::now(), 'user_id' => 1, 'comment_count' => 0]);
        }

        for ($i = $existing + 1; $i <= $count; $i++) {
            $db->table('discussions')->insert(['id' => 100 + $i, 'title' => "Topic $i", 'slug' => "topic-$i", 'created_at' => Carbon::now(), 'user_id' => 1, 'comment_count' => 1]);
            // One post in the shared stream, one in its own discussion.
            $db->table('posts')->insert(['id' => $i, 'discussion_id' => 1, 'number' => $i, 'created_at' => Carbon::now(), 'user_id' => 1, 'type' => 'comment', 'content' => "<t><p>Post $i</p></t>"]);
            $db->table('posts')->insert(['id' => 1000 + $i, 'discussion_id' => 100 + $i, 'number' => 1, 'created_at' => Carbon::now(), 'user_id' => 1, 'type' => 'comment', 'content' => "<t><p>Lone $i</p></t>"]);
            $db->table('discussions')->where('id', 100 + $i)->update(['first_post_id' => 1000 + $i]);

            foreach ([1, 50] as $user) {
                foreach ([$i, 1000 + $i] as $post) {
                    $db->table('marginalia_highlights')->insert(['post_id' => $post, 'source' => 'post', 'source_id' => $post, 'user_id' => $user, 'is_public' => $user === 50, 'color' => 'blue', 'start' => 0, 'length' => 4, 'quoted' => 'Post', 'created_at' => Carbon::now()]);
                    $db->table('marginalia_bookmarks')->insert(['post_id' => $post, 'source' => 'post', 'source_id' => $post, 'user_id' => $user, 'created_at' => Carbon::now()]);
                }
            }
        }
    }

    #[Test]
    public function the_post_stream_does_not_query_per_post(): void
    {
        $this->assertQueryCountStable(
            seed: fn (int $count, int $existing) => $this->seed($count, $existing),
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/posts', ['authenticatedAs' => $actor])->withQueryParams(['filter' => ['discussion' => 1]]),
        );
    }

    #[Test]
    public function the_highlights_list_does_not_query_per_row(): void
    {
        $this->assertQueryCountStable(
            seed: fn (int $count, int $existing) => $this->seed($count, $existing),
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/marginalia-highlights', ['authenticatedAs' => $actor])->withQueryParams(['page' => ['limit' => 50]]),
            actors: [1],
        );
    }

    #[Test]
    public function the_bookmarks_list_does_not_query_per_row(): void
    {
        $this->assertQueryCountStable(
            seed: fn (int $count, int $existing) => $this->seed($count, $existing),
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/marginalia-bookmarks', ['authenticatedAs' => $actor])->withQueryParams(['page' => ['limit' => 50]]),
            actors: [1],
        );
    }

    #[Test]
    public function a_guest_pays_nothing_for_bookmarks(): void
    {
        $this->seed(3, 0);

        [, $queries] = $this->sendCountingQueries($this->request('GET', '/api/posts')->withQueryParams(['filter' => ['discussion' => 1]]));

        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('marginalia_bookmarks', $sql['query']);
        }
    }
}
