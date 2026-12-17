<?php

namespace ErnestDefoe\Marginalia\Source;

use ErnestDefoe\Syllabus\Course;
use ErnestDefoe\Syllabus\Lesson;
use ErnestDefoe\Syllabus\Outline;
use Flarum\User\User;

/**
 * Syllabus lessons. Registered only while Syllabus is enabled (extend.php),
 * so nothing here is loaded on a forum without it.
 *
 * Lesson marks are always private: a lesson can be locked, so who may read it
 * is Syllabus's call per reader, and public heat would need that answer for
 * every reader of every mark.
 */
class LessonSource implements Source
{
    public function __construct(private Outline $outline)
    {
    }

    public function name(): string
    {
        return 'syllabus-lesson';
    }

    /**
     * The same test Syllabus applies before it serves a lesson's content: a
     * course the actor may see, and the lesson unlocked for them.
     */
    public function canMark(User $actor, int $id): bool
    {
        $lesson = Lesson::query()->find($id);
        $course = $lesson ? Course::query()->visibleTo($actor)->find($lesson->course_id) : null;

        if (! $lesson || ! $course) {
            return false;
        }

        $state = $this->outline->build($course, $actor);
        $visible = $state->lesson($lesson->id);

        return $visible !== null && $state->unlocked($visible);
    }

    public function labels(User $actor, array $ids): array
    {
        if (! $ids) {
            return [];
        }

        $lessons = Lesson::query()->whereKey($ids)->get(['id', 'course_id', 'title', 'slug']);
        $courses = Course::query()
            ->visibleTo($actor)
            ->whereKey($lessons->pluck('course_id')->unique()->all())
            ->get(['id', 'title', 'slug'])
            ->keyBy('id');

        $labels = [];

        foreach ($lessons as $lesson) {
            $course = $courses->get($lesson->course_id);

            if (! $course) {
                continue;
            }

            $labels[$lesson->id] = [
                'title' => (string) $lesson->title,
                'context' => (string) $course->title,
                'route' => [
                    'name' => 'syllabus.lesson',
                    'params' => [
                        'id' => $course->id.($course->slug ? '-'.$course->slug : ''),
                        'lesson' => $lesson->id.($lesson->slug ? '-'.$lesson->slug : ''),
                    ],
                ],
            ];
        }

        return $labels;
    }
}
