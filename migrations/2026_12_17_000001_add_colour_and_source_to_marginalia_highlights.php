<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

/*
 * A highlight can now sit on something other than a post (a Syllabus lesson,
 * or whatever another extension registers as a source) and carry a colour.
 *
 * Additive: every existing row is a post highlight, so `source` defaults to
 * 'post' and `source_id` is filled from `post_id`. `post_id` stays, with its
 * foreign key, so a deleted post still takes its highlights with it; it only
 * becomes nullable, for rows whose source is not a post.
 */
return [
    'up' => function (Builder $schema) {
        $schema->table('marginalia_highlights', function (Blueprint $table) {
            $table->string('source', 40)->default('post');
            $table->unsignedInteger('source_id')->nullable();
            $table->string('color', 16)->nullable();
        });

        $schema->table('marginalia_highlights', function (Blueprint $table) {
            $table->unsignedInteger('post_id')->nullable()->change();
        });

        // Through the query builder, so the forum's table prefix is applied.
        $connection = $schema->getConnection();
        $connection->table('marginalia_highlights')
            ->whereNull('source_id')
            ->update(['source_id' => $connection->raw($connection->getQueryGrammar()->wrap('post_id'))]);

        $schema->table('marginalia_highlights', function (Blueprint $table) {
            // "My highlights" lists one reader's marks, newest first, and the
            // lesson page asks for one reader's marks on one lesson. Name left
            // to Laravel, so it carries the table prefix.
            $table->index(['user_id', 'source', 'source_id']);
        });
    },

    'down' => function (Builder $schema) {
        $connection = $schema->getConnection();

        // Rows with no post cannot survive post_id becoming required again.
        $connection->table('marginalia_highlights')->whereNull('post_id')->delete();

        $schema->table('marginalia_highlights', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'source', 'source_id']);
            $table->dropColumn(['source', 'source_id', 'color']);
        });

        $schema->table('marginalia_highlights', function (Blueprint $table) {
            $table->unsignedInteger('post_id')->nullable(false)->change();
        });
    },
];
