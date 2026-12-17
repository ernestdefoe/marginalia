<?php

namespace ErnestDefoe\Marginalia\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * 1.1: colours, the reader's own list (search, filters, labels), bookmarks,
 * the export, and the public-marks setting.
 */
class ListAndBookmarksTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-marginalia');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'Bread and butter', 'created_at' => Carbon::now(), 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 2],
                ['id' => 2, 'title' => 'Private', 'created_at' => Carbon::now(), 'user_id' => 2, 'first_post_id' => 20, 'comment_count' => 1, 'is_private' => 1],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'created_at' => Carbon::now(), 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Knead the dough</p></t>'],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'created_at' => Carbon::now(), 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>کتاب خوب است</p></t>'],
                ['id' => 20, 'discussion_id' => 2, 'number' => 1, 'created_at' => Carbon::now(), 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Secret</p></t>', 'is_private' => 1],
            ],
            'marginalia_highlights' => [
                ['id' => 1, 'post_id' => 1, 'source' => 'post', 'source_id' => 1, 'user_id' => 2, 'is_public' => 0, 'color' => 'green', 'note' => 'Remember the SALT', 'start' => 0, 'length' => 5, 'quoted' => 'Knead', 'created_at' => Carbon::now()->subDay()],
                ['id' => 2, 'post_id' => 2, 'source' => 'post', 'source_id' => 2, 'user_id' => 2, 'is_public' => 0, 'color' => 'yellow', 'note' => null, 'start' => 0, 'length' => 4, 'quoted' => 'کتاب', 'created_at' => Carbon::now()],
                ['id' => 3, 'post_id' => 1, 'source' => 'post', 'source_id' => 1, 'user_id' => 3, 'is_public' => 1, 'color' => 'pink', 'note' => 'theirs', 'start' => 0, 'length' => 5, 'quoted' => 'Knead', 'created_at' => Carbon::now()],
                // On a post its author can no longer read: never listed.
                ['id' => 4, 'post_id' => 20, 'source' => 'post', 'source_id' => 20, 'user_id' => 2, 'is_public' => 0, 'note' => null, 'start' => 0, 'length' => 6, 'quoted' => 'Secret', 'created_at' => Carbon::now()],
            ],
            'marginalia_bookmarks' => [
                ['id' => 1, 'user_id' => 3, 'source' => 'post', 'source_id' => 1, 'post_id' => 1, 'created_at' => Carbon::now()],
            ],
        ]);
    }

    private function get(?int $actor, string $path, array $query = []): ResponseInterface
    {
        return $this->send($this->request('GET', $path, $actor ? ['authenticatedAs' => $actor] : [])->withQueryParams($query));
    }

    private function body(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true) ?? [];
    }

    private function ids(ResponseInterface $response): array
    {
        $ids = array_map(fn ($r) => (int) $r['id'], $this->body($response)['data'] ?? []);
        sort($ids);

        return $ids;
    }

    #[Test]
    public function the_list_is_only_ever_the_readers_own(): void
    {
        $this->assertSame([1, 2], $this->ids($this->get(2, '/api/marginalia-highlights')));
        $this->assertSame([3], $this->ids($this->get(3, '/api/marginalia-highlights')));
        $this->assertSame(401, $this->get(null, '/api/marginalia-highlights')->getStatusCode());
    }

    #[Test]
    public function the_list_carries_where_each_mark_is(): void
    {
        $data = $this->body($this->get(2, '/api/marginalia-highlights', ['filter' => ['color' => 'green']]))['data'];

        $this->assertCount(1, $data);
        $label = $data[0]['attributes']['sourceLabel'];
        $this->assertSame('Bread and butter', $label['title']);
        $this->assertSame('discussion.near', $label['route']['name']);
        $this->assertSame(1, $label['route']['params']['near']);
        $this->assertSame('green', $data[0]['attributes']['color']);
    }

    #[Test]
    public function search_is_case_insensitive_and_reads_notes_and_any_script(): void
    {
        $this->assertSame([1], $this->ids($this->get(2, '/api/marginalia-highlights', ['filter' => ['q' => 'salt']])));
        $this->assertSame([1], $this->ids($this->get(2, '/api/marginalia-highlights', ['filter' => ['q' => 'KNEAD']])));
        $this->assertSame([2], $this->ids($this->get(2, '/api/marginalia-highlights', ['filter' => ['q' => 'کتاب']])));
        $this->assertSame([], $this->ids($this->get(2, '/api/marginalia-highlights', ['filter' => ['q' => 'theirs']])));
        $this->assertSame([1], $this->ids($this->get(2, '/api/marginalia-highlights', ['filter' => ['kind' => 'notes']])));
    }

    #[Test]
    public function colour_is_its_owners_alone(): void
    {
        $data = $this->body($this->get(2, '/api/posts', ['filter' => ['discussion' => 1]]));
        $marks = array_values(array_filter($data['included'] ?? [], fn ($r) => $r['type'] === 'marginalia-highlights'));
        $byId = array_column($marks, 'attributes', 'id');

        $this->assertSame('green', $byId['1']['color']);
        $this->assertArrayNotHasKey('color', $byId['3'], 'another reader\'s colour must not be sent');
        $this->assertArrayNotHasKey('note', $byId['3']);
    }

    #[Test]
    public function a_new_mark_takes_a_colour_and_rejects_an_unknown_one(): void
    {
        $make = fn (array $attrs) => $this->send($this->request('POST', '/api/marginalia-highlights', [
            'authenticatedAs' => 2,
            'json' => ['data' => [
                'type' => 'marginalia-highlights',
                'attributes' => $attrs + ['quoted' => 'dough', 'start' => 10, 'length' => 5, 'isPublic' => false],
                'relationships' => ['post' => ['data' => ['type' => 'posts', 'id' => '1']]],
            ]],
        ]));

        $ok = $make(['color' => 'blue']);
        $this->assertSame(201, $ok->getStatusCode(), (string) $ok->getBody());
        $this->assertSame('blue', $this->body($ok)['data']['attributes']['color']);
        $this->assertSame('post', $this->body($ok)['data']['attributes']['source']);
        $this->assertSame(1, $this->body($ok)['data']['attributes']['sourceId']);
        $this->assertNotNull($this->body($ok)['data']['attributes']['createdAt'], 'a new mark is dated');

        $this->assertSame(422, $make(['color' => 'chartreuse'])->getStatusCode());
    }

    #[Test]
    public function public_marks_can_be_turned_off(): void
    {
        $this->setting('ernestdefoe-marginalia.public_marks', '0');

        $send = fn (array $attrs) => $this->send($this->request('POST', '/api/marginalia-highlights', [
            'authenticatedAs' => 2,
            'json' => ['data' => [
                'type' => 'marginalia-highlights',
                'attributes' => $attrs + ['quoted' => 'dough', 'start' => 10, 'length' => 5],
                'relationships' => ['post' => ['data' => ['type' => 'posts', 'id' => '1']]],
            ]],
        ]));

        $this->assertSame(422, $send(['isPublic' => true])->getStatusCode());

        // A client that does not say gets a private mark, not an error.
        $quiet = $send([]);
        $this->assertSame(201, $quiet->getStatusCode(), (string) $quiet->getBody());
        $this->assertFalse($this->body($quiet)['data']['attributes']['isPublic']);
    }

    #[Test]
    public function bookmarks_are_private_and_ride_with_the_post_for_members_only(): void
    {
        $created = $this->send($this->request('POST', '/api/marginalia-bookmarks', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'marginalia-bookmarks', 'attributes' => ['source' => 'post', 'sourceId' => 2]]],
        ]));
        $this->assertSame(201, $created->getStatusCode(), (string) $created->getBody());

        // Twice is not an error, and not a second row.
        $again = $this->send($this->request('POST', '/api/marginalia-bookmarks', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'marginalia-bookmarks', 'attributes' => ['source' => 'post', 'sourceId' => 2]]],
        ]));
        $this->assertSame($this->body($created)['data']['id'], $this->body($again)['data']['id']);

        $this->assertSame([(int) $this->body($created)['data']['id']], $this->ids($this->get(2, '/api/marginalia-bookmarks')));
        $this->assertSame([1], $this->ids($this->get(3, '/api/marginalia-bookmarks')));

        // On the post: user 3 sees their own bookmark of post 1, user 2 none.
        $rel = function (?int $actor, string $post) {
            $data = $this->body($this->get($actor, '/api/posts', ['filter' => ['discussion' => 1]]))['data'];
            $row = array_values(array_filter($data, fn ($r) => $r['id'] === $post))[0];

            return $row['relationships']['marginaliaBookmarks']['data'] ?? null;
        };

        $this->assertCount(1, $rel(3, '1'));
        $this->assertSame([], $rel(2, '1'));
        $this->assertNull($rel(null, '1'), 'guests are sent no bookmark relationship at all');

        // Somebody else's bookmark cannot be deleted, or even found.
        $this->assertSame(404, $this->send($this->request('DELETE', '/api/marginalia-bookmarks/1', ['authenticatedAs' => 2]))->getStatusCode());
        $this->assertSame(204, $this->send($this->request('DELETE', '/api/marginalia-bookmarks/1', ['authenticatedAs' => 3]))->getStatusCode());
    }

    #[Test]
    public function a_post_the_reader_cannot_see_cannot_be_bookmarked(): void
    {
        $response = $this->send($this->request('POST', '/api/marginalia-bookmarks', [
            'authenticatedAs' => 3,
            'json' => ['data' => ['type' => 'marginalia-bookmarks', 'attributes' => ['source' => 'post', 'sourceId' => 20]]],
        ]));

        $this->assertSame(400, $response->getStatusCode());
    }

    #[Test]
    public function the_export_is_the_readers_own_in_markdown_and_json(): void
    {
        $md = $this->get(2, '/api/marginalia/export', ['format' => 'markdown']);
        $this->assertSame(200, $md->getStatusCode(), (string) $md->getBody());
        $text = (string) $md->getBody();
        $this->assertStringContainsString('## Bread and butter', $text);
        $this->assertStringContainsString('> Knead', $text);
        $this->assertStringContainsString('Remember the SALT', $text);
        $this->assertStringNotContainsString('theirs', $text);
        $this->assertStringContainsString('attachment', $md->getHeaderLine('Content-Disposition'));

        $json = json_decode((string) $this->get(2, '/api/marginalia/export', ['format' => 'json'])->getBody(), true);
        $this->assertCount(3, $json['highlights'], 'the export keeps marks on posts the reader can no longer open, without saying where');
        $this->assertSame('کتاب', collect($json['highlights'])->firstWhere('source_id', 2)['quote']);
        $this->assertNull(collect($json['highlights'])->firstWhere('source_id', 20)['where']);

        $this->assertSame(401, $this->get(null, '/api/marginalia/export')->getStatusCode());
    }
}
