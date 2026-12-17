<?php

namespace ErnestDefoe\Marginalia\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Marginalia\Gdpr\MarginaliaData;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/** flarum/gdpr: export, anonymise and erase. */
class GdprTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-gdpr', 'ernestdefoe-marginalia');

        $this->prepareDatabase([
            User::class => [$this->normalUser(), ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1]],
            Discussion::class => [['id' => 1, 'title' => 'D', 'created_at' => Carbon::now(), 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 1]],
            Post::class => [['id' => 1, 'discussion_id' => 1, 'number' => 1, 'created_at' => Carbon::now(), 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Hello there</p></t>']],
            'marginalia_highlights' => [
                ['id' => 1, 'post_id' => 1, 'source' => 'post', 'source_id' => 1, 'user_id' => 2, 'is_public' => 1, 'color' => 'blue', 'note' => 'mine', 'start' => 0, 'length' => 5, 'quoted' => 'Hello'],
                ['id' => 2, 'post_id' => 1, 'source' => 'post', 'source_id' => 1, 'user_id' => 2, 'is_public' => 0, 'note' => 'private', 'start' => 6, 'length' => 5, 'quoted' => 'there'],
                ['id' => 3, 'post_id' => 1, 'source' => 'post', 'source_id' => 1, 'user_id' => 3, 'is_public' => 0, 'note' => 'not theirs', 'start' => 0, 'length' => 5, 'quoted' => 'Hello'],
            ],
            'marginalia_bookmarks' => [
                ['id' => 1, 'user_id' => 2, 'source' => 'post', 'source_id' => 1, 'post_id' => 1],
                ['id' => 2, 'user_id' => 3, 'source' => 'post', 'source_id' => 1, 'post_id' => 1],
            ],
        ]);
    }

    private function type(int $userId): MarginaliaData
    {
        return $this->app()->getContainer()->make(MarginaliaData::class, ['user' => User::query()->find($userId), 'erasureRequest' => null]);
    }

    #[Test]
    public function the_export_holds_the_members_rows_only(): void
    {
        $files = $this->type(2)->export();
        $data = json_decode($files[0]['marginalia/highlights.json'], true);

        $this->assertCount(2, $data['highlights']);
        $this->assertCount(1, $data['bookmarks']);
        $this->assertNotContains('not theirs', array_column($data['highlights'], 'note'));
    }

    #[Test]
    public function anonymising_keeps_public_marks_without_notes(): void
    {
        $this->type(2)->anonymize();

        $rows = $this->database()->table('marginalia_highlights')->where('user_id', 2)->get();
        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]->note);
        $this->assertNull($rows[0]->color);
        $this->assertSame(0, $this->database()->table('marginalia_bookmarks')->where('user_id', 2)->count());
        $this->assertSame(1, $this->database()->table('marginalia_highlights')->where('user_id', 3)->count());
    }

    #[Test]
    public function erasing_removes_everything_of_theirs_and_nothing_else(): void
    {
        $this->type(2)->delete();

        $this->assertSame(0, $this->database()->table('marginalia_highlights')->where('user_id', 2)->count());
        $this->assertSame(0, $this->database()->table('marginalia_bookmarks')->where('user_id', 2)->count());
        $this->assertSame(1, $this->database()->table('marginalia_bookmarks')->where('user_id', 3)->count());
    }
}
