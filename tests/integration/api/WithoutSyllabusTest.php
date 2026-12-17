<?php

namespace ErnestDefoe\Marginalia\Tests\integration\api;

use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/** With Syllabus off there is no lesson source to write to. */
class WithoutSyllabusTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-marginalia');
        $this->prepareDatabase([User::class => [$this->normalUser()]]);
    }

    #[Test]
    public function lessons_are_not_a_source(): void
    {
        $response = $this->send($this->request('POST', '/api/marginalia-highlights', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'marginalia-highlights', 'attributes' => [
                'source' => 'syllabus-lesson', 'sourceId' => 1, 'quoted' => 'x y', 'isPublic' => false,
            ]]],
        ]));

        $this->assertSame(422, $response->getStatusCode());

        $forum = json_decode((string) $this->send($this->request('GET', '/api', ['authenticatedAs' => 2]))->getBody(), true);
        $this->assertSame(['post'], $forum['data']['attributes']['marginaliaSources']);

        $guest = json_decode((string) $this->send($this->request('GET', '/api'))->getBody(), true);
        $this->assertArrayNotHasKey('marginaliaSources', $guest['data']['attributes']);
    }
}
