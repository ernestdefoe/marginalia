<?php

namespace ErnestDefoe\Marginalia\Tests\integration\api;

use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * Syllabus lessons as a source: only while Syllabus is enabled, only for a
 * reader the lesson is unlocked for, and always private.
 */
class LessonsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-syllabus', 'ernestdefoe-marginalia');

        $this->prepareDatabase([
            User::class => [$this->normalUser()],
        ]);
    }

    private function json(string $method, string $path, ?int $actor, ?array $body = null, array $query = []): array
    {
        $options = $actor ? ['authenticatedAs' => $actor] : [];

        if ($body !== null) {
            $options['json'] = $body;
        }

        $response = $this->send($this->request($method, $path, $options)->withQueryParams($query));
        $raw = (string) $response->getBody();

        return [$response->getStatusCode(), json_decode($raw, true), $raw];
    }

    /** A published course and lesson, made by the admin through Syllabus's own API. */
    private function lesson(): array
    {
        [$status, $course, $raw] = $this->json('POST', '/api/syllabus/courses', 1, ['data' => [
            'title' => 'Baking Bread', 'summary' => 'From starter to loaf.', 'description' => 'Learn.', 'status' => 'published',
        ]]);
        $this->assertSame(201, $status, $raw);

        [$status, $lesson, $raw] = $this->json('POST', "/api/syllabus/courses/{$course['data']['id']}/lessons", 1, ['data' => [
            'title' => 'Starters', 'type' => 'text', 'body' => 'Feed the starter twice a day.', 'status' => 'published',
        ]]);
        $this->assertSame(201, $status, $raw);

        return [(int) $course['data']['id'], (int) $lesson['data']['id']];
    }

    private function mark(int $actor, int $lessonId, array $attributes = []): ResponseInterface
    {
        return $this->send($this->request('POST', '/api/marginalia-highlights', [
            'authenticatedAs' => $actor,
            'json' => ['data' => [
                'type' => 'marginalia-highlights',
                'attributes' => $attributes + [
                    'source' => 'syllabus-lesson', 'sourceId' => $lessonId,
                    'quoted' => 'starter', 'start' => 9, 'length' => 7, 'color' => 'blue', 'note' => 'twice!',
                ],
            ]],
        ]));
    }

    #[Test]
    public function a_locked_lesson_cannot_be_marked_until_it_is_unlocked(): void
    {
        [$courseId, $lessonId] = $this->lesson();

        $this->assertSame(400, $this->mark(2, $lessonId)->getStatusCode(), 'not enrolled: the lesson is locked');

        [$status, , $raw] = $this->json('POST', "/api/syllabus/courses/$courseId/enrolment", 2);
        $this->assertSame(200, $status, $raw);

        $created = $this->mark(2, $lessonId);
        $this->assertSame(201, $created->getStatusCode(), (string) $created->getBody());

        $attrs = json_decode((string) $created->getBody(), true)['data']['attributes'];
        $this->assertSame('syllabus-lesson', $attrs['source']);
        $this->assertFalse($attrs['isPublic'], 'lesson marks are private by default');
    }

    #[Test]
    public function lesson_marks_are_never_public(): void
    {
        [, $lessonId] = $this->lesson();

        $this->assertSame(422, $this->mark(1, $lessonId, ['isPublic' => true])->getStatusCode());
    }

    #[Test]
    public function opening_a_lesson_gets_its_marks_and_bookmark_in_one_request(): void
    {
        [, $lessonId] = $this->lesson();

        $this->assertSame(201, $this->mark(1, $lessonId)->getStatusCode());

        [$status, , $raw] = $this->json('POST', '/api/marginalia-bookmarks', 1, ['data' => [
            'type' => 'marginalia-bookmarks', 'attributes' => ['source' => 'syllabus-lesson', 'sourceId' => $lessonId],
        ]]);
        $this->assertSame(201, $status, $raw);

        [$status, $body, $raw] = $this->json('GET', '/api/marginalia-highlights', 1, null, ['filter' => ['source' => 'syllabus-lesson', 'sourceId' => $lessonId]]);
        $this->assertSame(200, $status, $raw);
        $this->assertCount(1, $body['data']);
        $this->assertTrue($body['meta']['marginaliaBookmarked']);

        $label = $body['data'][0]['attributes']['sourceLabel'];
        $this->assertSame('Starters', $label['title']);
        $this->assertSame('Baking Bread', $label['context']);
        $this->assertSame('syllabus.lesson', $label['route']['name']);

        // Nobody else sees it, not even through the list.
        [, $theirs] = $this->json('GET', '/api/marginalia-highlights', 2);
        $this->assertSame([], $theirs['data']);
    }

    #[Test]
    public function deleting_a_lesson_or_its_course_takes_its_highlights_and_bookmarks(): void
    {
        [$courseId, $lessonId] = $this->lesson();
        $this->assertSame(201, $this->mark(1, $lessonId)->getStatusCode());
        [$status] = $this->json('POST', '/api/marginalia-bookmarks', 1, ['data' => [
            'type' => 'marginalia-bookmarks', 'attributes' => ['source' => 'syllabus-lesson', 'sourceId' => $lessonId],
        ]]);
        $this->assertSame(201, $status);

        [$status, , $raw] = $this->json('DELETE', "/api/syllabus/lessons/$lessonId", 1);
        $this->assertLessThan(300, $status, $raw);
        $this->assertSame(0, $this->database()->table('marginalia_highlights')->where('source', 'syllabus-lesson')->count());
        $this->assertSame(0, $this->database()->table('marginalia_bookmarks')->where('source', 'syllabus-lesson')->count());

        // And through the course: its lessons go by cascade, so the ids are
        // read while the course is being deleted.
        [$status, $lesson2, $raw] = $this->json('POST', "/api/syllabus/courses/$courseId/lessons", 1, ['data' => [
            'title' => 'Proving', 'type' => 'text', 'body' => 'Let the dough rest an hour.', 'status' => 'published',
        ]]);
        $this->assertSame(201, $status, $raw);
        $this->assertSame(201, $this->mark(1, (int) $lesson2['data']['id'], ['quoted' => 'dough', 'start' => 8])->getStatusCode());

        [$status, , $raw] = $this->json('DELETE', "/api/syllabus/courses/$courseId", 1);
        $this->assertLessThan(300, $status, $raw);
        $this->assertSame(0, $this->database()->table('marginalia_highlights')->where('source', 'syllabus-lesson')->count());
    }

    #[Test]
    public function the_forum_lists_lessons_as_a_source(): void
    {
        [, $body] = $this->json('GET', '/api', 2);

        $this->assertSame(['post', 'syllabus-lesson'], $body['data']['attributes']['marginaliaSources']);
    }
}
