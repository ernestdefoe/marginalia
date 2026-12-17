<?php

namespace ErnestDefoe\Marginalia\Access;

use ErnestDefoe\Marginalia\Model\Bookmark;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

class BookmarkPolicy extends AbstractPolicy
{
    /** A bookmark is its owner's to remove, and nobody else's. */
    public function delete(User $actor, Bookmark $bookmark): ?string
    {
        return $actor->id === $bookmark->user_id ? $this->allow() : $this->deny();
    }
}
