<?php

namespace ErnestDefoe\Marginalia\Listener;

use ErnestDefoe\Marginalia\Model\Bookmark;
use ErnestDefoe\Marginalia\Model\Highlight;
use ErnestDefoe\Syllabus\Course;
use ErnestDefoe\Syllabus\Lesson;

/**
 * A deleted lesson takes its highlights and bookmarks with it, the way a
 * deleted post does through its foreign key. Lessons are not a table
 * Marginalia owns, so this is the listener a foreign key would have been.
 *
 * Registered only while Syllabus is enabled (extend.php). A course is
 * listened for on `deleting`: its lessons go by cascade with it, so their ids
 * have to be read before they are gone.
 */
class ForgetLessons
{
    public function lesson(Lesson $lesson): void
    {
        $this->forget([$lesson->id]);
    }

    public function course(Course $course): void
    {
        $this->forget(Lesson::query()->where('course_id', $course->id)->pluck('id')->all());
    }

    /** @param list<int> $ids */
    private function forget(array $ids): void
    {
        if (! $ids) {
            return;
        }

        foreach ([Highlight::class, Bookmark::class] as $model) {
            $model::query()->where('source', 'syllabus-lesson')->whereIn('source_id', $ids)->delete();
        }
    }
}
