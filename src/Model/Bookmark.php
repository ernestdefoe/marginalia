<?php

namespace ErnestDefoe\Marginalia\Model;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;
use Flarum\Post\Post;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One reader keeping one post or lesson. Its owner's alone: no one else, not
 * even an admin, can list or read somebody's bookmarks.
 *
 * @property int $id
 * @property int $user_id
 * @property string $source
 * @property int $source_id
 * @property int|null $post_id
 * @property Carbon|null $created_at
 */
class Bookmark extends AbstractModel
{
    use HasSourceLabel;

    protected $table = 'marginalia_bookmarks';

    public $timestamps = false;

    protected $casts = [
        'source_id' => 'int',
        'post_id' => 'int',
        'created_at' => 'datetime',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
